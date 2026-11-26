<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\ChatAccount;
use OCA\GestionProjets\Db\ChatAccountMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;

/**
 * Correspondance explicite entre un compte Nextcloud et ses comptes de messagerie. Prioritaire sur le
 * rapprochement automatique (modèle d'identifiant Matrix, même nom d'utilisateur ou même e-mail).
 */
class ChatAccountService {
	public const SERVICES = ['matrix', 'mattermost', 'rocketchat'];

	/** @var array<string, ?string> */
	private array $cache = [];

	public function __construct(
		private ChatAccountMapper $mapper,
		private IUserManager $userManager,
		private ITimeFactory $time,
	) {
	}

	/**
	 * Identifiant normalisé, ou exception si le format ne convient pas à la messagerie.
	 */
	public static function normalize(string $service, string $value): string {
		$value = trim($value);
		if ($service === 'matrix') {
			if (!preg_match('/^@[a-z0-9._=\/+-]+:[a-z0-9.-]+(:\d+)?$/i', $value)) {
				throw new ValidationException('Identifiant Matrix attendu sous la forme @nom:serveur.fr');
			}
			return $value;
		}
		$value = ltrim($value, '@');
		if (!preg_match('/^[\w.-]{1,64}$/u', $value)) {
			throw new ValidationException('Nom d\'utilisateur attendu (lettres, chiffres, point, tiret, sans espace)');
		}
		return $service === 'mattermost' ? strtolower($value) : $value;
	}

	/** Compte de l'utilisateur dans la messagerie, s'il a été renseigné. */
	public function externalFor(string $uid, string $service): ?string {
		$key = $service . '|u|' . $uid;
		if (!array_key_exists($key, $this->cache)) {
			$this->cache[$key] = $this->mapper->findOne('user_id', $uid, $service)?->getExternalId();
		}
		return $this->cache[$key];
	}

	/** Utilisateur Nextcloud relié à ce compte de messagerie, s'il y en a un. */
	public function userFor(string $service, string $externalId): ?string {
		$key = $service . '|e|' . $externalId;
		if (!array_key_exists($key, $this->cache)) {
			$value = $service === 'mattermost' ? strtolower($externalId) : $externalId;
			$this->cache[$key] = $this->mapper->findOne('external_id', $value, $service)?->getUserId();
		}
		return $this->cache[$key];
	}

	/** @return array<string, string> messagerie → identifiant */
	public function forUser(string $uid): array {
		$out = [];
		foreach ($this->mapper->findBy('user_id', $uid) as $a) {
			$out[(string)$a->getService()] = (string)$a->getExternalId();
		}
		return $out;
	}

	/**
	 * Enregistre (ou efface, valeur vide) les comptes d'un utilisateur.
	 *
	 * @param array<string, ?string> $values
	 */
	public function setForUser(string $uid, array $values, string $actor): array {
		if ($this->userManager->get($uid) === null) {
			throw new ValidationException('Utilisateur inconnu : ' . $uid);
		}
		foreach ($values as $service => $value) {
			if (!in_array($service, self::SERVICES, true)) {
				continue;
			}
			$existing = $this->mapper->findOne('user_id', $uid, $service);
			if ($value === null || trim($value) === '') {
				if ($existing !== null) {
					$this->mapper->delete($existing);
				}
				continue;
			}
			$normalized = self::normalize($service, $value);
			$other = $this->mapper->findOne('external_id', $normalized, $service);
			if ($other !== null && $other->getUserId() !== $uid) {
				throw new ValidationException('Ce compte ' . $service . ' est déjà relié à un autre utilisateur (' . $other->getUserId() . ')');
			}
			$account = $existing ?? new ChatAccount();
			$account->setUserId($uid);
			$account->setService($service);
			$account->setExternalId($normalized);
			$account->setSetBy($actor);
			$account->setUpdatedAt($this->time->getTime());
			$existing ? $this->mapper->update($account) : $this->mapper->insert($account);
		}
		$this->cache = [];
		return $this->forUser($uid);
	}

	/** @return list<array{userId: string, displayName: string, accounts: array<string, string>}> */
	public function all(): array {
		$byUser = [];
		foreach ($this->mapper->findAllOrdered() as $a) {
			$byUser[(string)$a->getUserId()][(string)$a->getService()] = (string)$a->getExternalId();
		}
		$out = [];
		foreach ($byUser as $uid => $accounts) {
			$out[] = ['userId' => (string)$uid, 'displayName' => $this->userManager->getDisplayName((string)$uid) ?? (string)$uid, 'accounts' => $accounts];
		}
		return $out;
	}
}
