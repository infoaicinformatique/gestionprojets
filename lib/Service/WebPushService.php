<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\PushSubscription;
use OCA\GestionProjets\Db\PushSubscriptionMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Notifications push de la web-app (iPhone, Android, ordinateur) selon le standard Web Push, sans service tiers ni
 * bibliothèque : chiffrement du message (RFC 8291, « aes128gcm » de la RFC 8188) et identification du serveur
 * auprès du service de push du navigateur (VAPID, RFC 8292) avec OpenSSL.
 *
 * Les clés VAPID sont créées au premier usage et gardées dans la configuration de l'application.
 */
class WebPushService {
	/** Taille d'enregistrement annoncée (un seul enregistrement) */
	private const RECORD_SIZE = 4096;
	/** Préfixe DER d'une clé publique P-256 non compressée (SubjectPublicKeyInfo) */
	private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	public function __construct(
		private PushSubscriptionMapper $mapper,
		private IAppConfig $appConfig,
		private IClientService $clientService,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private IConfig $config,
	) {
	}

	public static function isSupported(): bool {
		return function_exists('openssl_pkey_derive') && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
	}

	/** Clé publique VAPID (base64url, 65 octets) à donner au navigateur pour s'abonner */
	public function publicKey(): string {
		return $this->vapid()['public'];
	}

	/** @return list<array{id: int, userAgent: ?string, createdAt: int}> */
	public function subscriptions(string $userId): array {
		return array_map(static fn (PushSubscription $s) => [
			'id' => (int)$s->getId(),
			'userAgent' => $s->getUserAgent(),
			'createdAt' => (int)$s->getCreatedAt(),
			'endpointHost' => parse_url((string)$s->getEndpoint(), PHP_URL_HOST),
		], $this->mapper->findBy('user_id', $userId));
	}

	public function subscribe(string $userId, array $subscription, string $userAgent): array {
		$endpoint = (string)($subscription['endpoint'] ?? '');
		$p256dh = self::b64urlDecode((string)($subscription['keys']['p256dh'] ?? ''));
		$auth = self::b64urlDecode((string)($subscription['keys']['auth'] ?? ''));
		// HTTPS obligatoire ; HTTP local seulement si l'administrateur autorise les serveurs locaux (tests)
		$localHttp = preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?/#', $endpoint) === 1
			&& $this->config->getSystemValueBool('allow_local_remote_servers', false);
		if ((!$localHttp && !preg_match('#^https://[^\s/]+/#', $endpoint)) || strlen($endpoint) > 1000 || strlen($p256dh) !== 65 || $p256dh[0] !== "\x04" || strlen($auth) < 16) {
			throw new ValidationException('Abonnement push invalide');
		}
		$s = $this->mapper->findByEndpoint($endpoint) ?? new PushSubscription();
		$s->setUserId($userId);
		$s->setEndpoint($endpoint);
		$s->setP256dh(self::b64url($p256dh));
		$s->setAuth(self::b64url($auth));
		$s->setUserAgent(mb_substr($userAgent, 0, 255));
		$s->setCreatedAt($this->time->getTime());
		$s = $s->getId() === null ? $this->mapper->insert($s) : $this->mapper->update($s);
		return ['id' => (int)$s->getId()];
	}

	public function unsubscribe(string $userId, string $endpoint): void {
		$s = $this->mapper->findByEndpoint($endpoint);
		if ($s !== null && $s->getUserId() === $userId) {
			$this->mapper->delete($s);
		}
	}

	/**
	 * Envoie une notification à tous les appareils abonnés de l'utilisateur.
	 *
	 * @param array{title: string, body?: string, url?: string, tag?: string} $message
	 * @return int appareils joints
	 */
	public function sendToUser(string $userId, array $message): int {
		if (!self::isSupported()) {
			return 0;
		}
		$subs = $this->mapper->findBy('user_id', $userId);
		if ($subs === []) {
			return 0;
		}
		$payload = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$sent = 0;
		foreach ($subs as $s) {
			try {
				$status = $this->send($s, (string)$payload);
				if ($status === 404 || $status === 410) {
					$this->mapper->delete($s); // abonnement expiré ou retiré par l'utilisateur
				} elseif ($status >= 200 && $status < 300) {
					$sent++;
				} else {
					$this->logger->info('Web Push : réponse ' . $status . ' de ' . parse_url((string)$s->getEndpoint(), PHP_URL_HOST));
				}
			} catch (\Throwable $e) {
				$this->logger->info('Web Push impossible : ' . $e->getMessage());
			}
		}
		return $sent;
	}

	/** @return int code HTTP du service de push */
	private function send(PushSubscription $s, string $payload): int {
		$body = self::encrypt($payload, self::b64urlDecode((string)$s->getP256dh()), self::b64urlDecode((string)$s->getAuth()));
		$endpoint = (string)$s->getEndpoint();
		$parts = parse_url($endpoint);
		$audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
		$vapid = $this->vapid();
		$jwt = self::vapidJwt($audience, $this->subject(), $vapid['private'], $this->time->getTime() + 12 * 3600);
		$client = $this->clientService->newClient();
		try {
			$response = $client->post($endpoint, [
				'body' => $body,
				'timeout' => 5,
				'headers' => [
					'Content-Type' => 'application/octet-stream',
					'Content-Encoding' => 'aes128gcm',
					'TTL' => '86400',
					'Urgency' => 'normal',
					'Authorization' => 'vapid t=' . $jwt . ', k=' . $vapid['public'],
				],
			]);
			return $response->getStatusCode();
		} catch (\Throwable $e) {
			try {
				return $client->getResponseFromThrowable($e)->getStatusCode();
			} catch (\Throwable) {
				throw $e;
			}
		}
	}

	/** Identité du serveur pour les services de push : son adresse */
	private function subject(): string {
		$url = $this->urlGenerator->getAbsoluteURL('/');
		return str_starts_with($url, 'https://') ? rtrim($url, '/') : 'mailto:noreply@example.com';
	}

	/** @return array{private: string, public: string} clé privée PEM, clé publique base64url */
	private function vapid(): array {
		$private = $this->appConfig->getValueString(Application::APP_ID, 'vapid_private', '');
		$public = $this->appConfig->getValueString(Application::APP_ID, 'vapid_public', '');
		if ($private === '' || $public === '') {
			[$private, $publicRaw] = self::newKeyPair();
			$public = self::b64url($publicRaw);
			$this->appConfig->setValueString(Application::APP_ID, 'vapid_private', $private, false, true);
			$this->appConfig->setValueString(Application::APP_ID, 'vapid_public', $public);
		}
		return ['private' => $private, 'public' => $public];
	}

	// ---------------------------------------------------------------- cryptographie (statique, testable)

	/**
	 * Nouvelle paire de clés P-256.
	 *
	 * @return array{0: string, 1: string} clé privée PEM, clé publique brute (65 octets)
	 */
	public static function newKeyPair(): array {
		$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
		if ($key === false) {
			throw new \RuntimeException('Création de clé EC impossible');
		}
		openssl_pkey_export($key, $pem);
		return [(string)$pem, self::rawPublicKey($key)];
	}

	/** Clé publique brute (0x04 || x || y) d'une clé EC OpenSSL */
	public static function rawPublicKey(\OpenSSLAsymmetricKey $key): string {
		$d = openssl_pkey_get_details($key);
		return "\x04" . str_pad((string)$d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad((string)$d['ec']['y'], 32, "\0", STR_PAD_LEFT);
	}

	/** Clé publique OpenSSL à partir de sa forme brute (65 octets) */
	public static function publicKeyFromRaw(string $raw): \OpenSSLAsymmetricKey {
		$der = hex2bin(self::P256_SPKI_PREFIX) . $raw;
		$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
		$key = openssl_pkey_get_public($pem);
		if ($key === false) {
			throw new ValidationException('Clé publique de l\'appareil invalide');
		}
		return $key;
	}

	/**
	 * Chiffre un message pour un abonné (RFC 8291) ; renvoie le corps « aes128gcm » complet.
	 *
	 * @param string $uaPublic clé publique de l'appareil (65 octets)
	 * @param string $authSecret secret d'authentification de l'appareil (16 octets)
	 * @param string|null $asPrivatePem clé éphémère du serveur (tests) ; sinon une nouvelle
	 * @param string|null $salt sel (tests) ; sinon 16 octets aléatoires
	 */
	public static function encrypt(string $plaintext, string $uaPublic, string $authSecret, ?string $asPrivatePem = null, ?string $salt = null): string {
		$asKey = $asPrivatePem !== null ? openssl_pkey_get_private($asPrivatePem) : openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
		if ($asKey === false) {
			throw new \RuntimeException('Clé éphémère indisponible');
		}
		$asPublic = self::rawPublicKey($asKey);
		$ecdh = openssl_pkey_derive(self::publicKeyFromRaw($uaPublic), $asKey, 32);
		if ($ecdh === false) {
			throw new \RuntimeException('Échange de clés ECDH impossible');
		}
		$salt ??= random_bytes(16);
		// RFC 8291 §3.3-3.4 : clé d'entrée combinant le secret ECDH et le secret d'authentification
		$prkKey = hash_hmac('sha256', $ecdh, $authSecret, true);
		$ikm = hash_hmac('sha256', "WebPush: info\0" . $uaPublic . $asPublic . "\x01", $prkKey, true);
		// RFC 8188 §2.2-2.3 : clé de contenu et nonce
		$prk = hash_hmac('sha256', $ikm, $salt, true);
		$cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
		$nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
		// Un seul enregistrement : délimiteur 0x02 (dernier enregistrement)
		$tag = '';
		$cipher = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
		if ($cipher === false) {
			throw new \RuntimeException('Chiffrement AES-GCM impossible');
		}
		return $salt . pack('N', self::RECORD_SIZE) . chr(strlen($asPublic)) . $asPublic . $cipher . $tag;
	}

	/** Jeton VAPID (JWT ES256) */
	public static function vapidJwt(string $audience, string $subject, string $privatePem, int $expires): string {
		$header = self::b64url((string)json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
		$claims = self::b64url((string)json_encode(['aud' => $audience, 'exp' => $expires, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
		$data = $header . '.' . $claims;
		if (!openssl_sign($data, $der, $privatePem, OPENSSL_ALGO_SHA256)) {
			throw new \RuntimeException('Signature VAPID impossible');
		}
		return $data . '.' . self::b64url(self::derToRaw((string)$der));
	}

	/** Signature ECDSA DER → r || s (2 × 32 octets), forme attendue par JWT */
	public static function derToRaw(string $der): string {
		$pos = 2; // SEQUENCE
		if (ord($der[1]) & 0x80) {
			$pos += ord($der[1]) & 0x7f;
		}
		$out = '';
		for ($i = 0; $i < 2; $i++) {
			$len = ord($der[$pos + 1]);
			$int = substr($der, $pos + 2, $len);
			$out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
			$pos += 2 + $len;
		}
		return $out;
	}

	public static function b64url(string $bin): string {
		return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
	}

	public static function b64urlDecode(string $s): string {
		return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
	}
}
