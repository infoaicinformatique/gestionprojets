<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\WebPushService as W;
use PHPUnit\Framework\TestCase;

class WebPushTest extends TestCase {
	/** Clé privée P-256 brute → PEM (ECPrivateKey) */
	private static function pem(string $d, string $pub): string {
		$der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
		return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
	}

	/** Exemple de l'annexe A de la RFC 8291 */
	public function testRfc8291Vector(): void {
		$asPub = W::b64urlDecode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
		$asPriv = self::pem(W::b64urlDecode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'), $asPub);
		$uaPub = W::b64urlDecode('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4');
		$auth = W::b64urlDecode('BTBZMqHH6r4Tts7J_aSIgg');
		$salt = W::b64urlDecode('DGv6ra1nlYgDCS1FRnbzlw');
		$body = W::encrypt('When I grow up, I want to be a watermelon', $uaPub, $auth, $asPriv, $salt);
		$this->assertSame(
			'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
			W::b64url($body)
		);
	}

	public function testVapidJwtIsVerifiable(): void {
		[$pem, $pub] = W::newKeyPair();
		$this->assertSame(65, strlen($pub));
		$jwt = W::vapidJwt('https://web.push.apple.com', 'https://cloud.example.org', $pem, 2000000000);
		[$h, $c, $s] = explode('.', $jwt);
		$this->assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(W::b64urlDecode($h), true));
		$this->assertSame('https://web.push.apple.com', json_decode(W::b64urlDecode($c), true)['aud']);
		$raw = W::b64urlDecode($s);
		$this->assertSame(64, strlen($raw));
		// r || s → DER pour vérifier avec OpenSSL
		$int = static function (string $x): string {
			$x = ltrim($x, "\0");
			if ($x === '' || ord($x[0]) & 0x80) {
				$x = "\0" . $x;
			}
			return "\x02" . chr(strlen($x)) . $x;
		};
		$seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
		$der = "\x30" . chr(strlen($seq)) . $seq;
		$this->assertSame(1, openssl_verify($h . '.' . $c, $der, W::publicKeyFromRaw($pub), OPENSSL_ALGO_SHA256));
	}
}
