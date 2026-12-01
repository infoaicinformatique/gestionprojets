<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Mail;

/**
 * Lecture d'un e-mail (RFC 5322 / MIME) : en-têtes décodés, texte du message et pièces jointes.
 */
class MimeMessage {
	/** @var array<string, string[]> en-têtes (noms en minuscules) */
	public array $headers = [];
	public string $text = '';
	public string $html = '';
	/** @var list<array{name: string, mime: string, content: string}> */
	public array $attachments = [];

	public static function parse(string $raw): self {
		$msg = new self();
		[$headers, $body] = self::split($raw);
		$msg->headers = $headers;
		$msg->walk($headers, $body, 0);
		return $msg;
	}

	public function header(string $name): string {
		$v = $this->headers[strtolower($name)][0] ?? '';
		return self::decodeHeader($v);
	}

	public function subject(): string {
		return trim($this->header('subject'));
	}

	public function messageId(): string {
		return trim($this->header('message-id'), " <>\t");
	}

	/** @return array{email: string, name: string} */
	public function from(): array {
		return self::address($this->header('reply-to') ?: $this->header('from'));
	}

	/** @return string[] adresses des destinataires (To, Cc, Delivered-To, X-Original-To) */
	public function recipients(): array {
		$out = [];
		foreach (['to', 'cc', 'delivered-to', 'x-original-to', 'envelope-to'] as $h) {
			foreach ($this->headers[$h] ?? [] as $v) {
				if (preg_match_all('/[A-Za-z0-9._%+\-=]+@[A-Za-z0-9.\-]+/', self::decodeHeader($v), $m)) {
					foreach ($m[0] as $a) {
						$out[] = strtolower($a);
					}
				}
			}
		}
		return array_values(array_unique($out));
	}

	/** Réponse automatique (absence, accusé de réception, liste de diffusion) : à ignorer. */
	public function isAutomatic(): bool {
		$auto = strtolower($this->header('auto-submitted'));
		if ($auto !== '' && $auto !== 'no') {
			return true;
		}
		$prec = strtolower($this->header('precedence'));
		return in_array($prec, ['bulk', 'junk', 'list', 'auto_reply'], true) || $this->header('x-autoreply') !== '' || $this->header('x-autorespond') !== '';
	}

	/** Texte du message : partie texte, à défaut le HTML sans balises. */
	public function body(): string {
		$text = $this->text !== '' ? $this->text : self::htmlToText($this->html);
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		return trim((string)preg_replace("/\n{3,}/", "\n\n", $text));
	}

	/** Texte sans la citation du message précédent (réponses). */
	public function replyText(): string {
		$lines = explode("\n", $this->body());
		$out = [];
		foreach ($lines as $line) {
			$t = trim($line);
			if (preg_match('/^(Le .+ a écrit ?:|On .+ wrote:|-----\s*Original Message|-----\s*Message d\'origine|De ?: .+|From: .+)$/iu', $t)) {
				break;
			}
			if (str_starts_with($t, '>')) {
				continue;
			}
			$out[] = rtrim($line);
		}
		return trim(implode("\n", $out));
	}

	/**
	 * @param array<string, string[]> $headers
	 */
	private function walk(array $headers, string $body, int $depth): void {
		if ($depth > 10) {
			return;
		}
		[$type, $params] = self::contentType($headers['content-type'][0] ?? 'text/plain');
		$disposition = strtolower(trim(explode(';', $headers['content-disposition'][0] ?? '')[0]));
		if (str_starts_with($type, 'multipart/') && !empty($params['boundary'])) {
			$parts = explode('--' . $params['boundary'], $body);
			array_shift($parts);
			foreach ($parts as $part) {
				if (str_starts_with($part, '--')) {
					break;
				}
				[$h, $b] = self::split(ltrim($part, "\r\n"));
				$this->walk($h, $b, $depth + 1);
			}
			return;
		}
		$content = self::decodeBody($body, strtolower(trim($headers['content-transfer-encoding'][0] ?? '')));
		$name = self::filename($headers['content-disposition'][0] ?? '') ?: ($params['name'] ?? '');
		if ($name !== '') {
			$name = self::decodeHeader($name);
		}
		if ($type === 'message/rfc822' && $name === '') {
			$name = 'message.eml';
		}
		if ($disposition === 'attachment' || ($name !== '' && !in_array($type, ['text/plain', 'text/html'], true)) || ($disposition === 'inline' && $name !== '' && !str_starts_with($type, 'text/'))) {
			$this->attachments[] = ['name' => $name !== '' ? $name : 'piece-jointe', 'mime' => $type, 'content' => $content];
			return;
		}
		$charset = $params['charset'] ?? 'UTF-8';
		if ($type === 'text/plain' && $this->text === '') {
			$this->text = self::toUtf8($content, $charset);
		} elseif ($type === 'text/html' && $this->html === '') {
			$this->html = self::toUtf8($content, $charset);
		} elseif ($name !== '') {
			$this->attachments[] = ['name' => $name, 'mime' => $type, 'content' => $content];
		}
	}

	/**
	 * @return array{0: array<string, string[]>, 1: string}
	 */
	private static function split(string $raw): array {
		$pos = strpos($raw, "\r\n\r\n");
		$sep = 4;
		$alt = strpos($raw, "\n\n");
		if ($pos === false || ($alt !== false && $alt < $pos)) {
			$pos = $alt;
			$sep = 2;
		}
		if ($pos === false) {
			return [[], $raw];
		}
		$head = substr($raw, 0, $pos);
		$body = substr($raw, $pos + $sep);
		$head = (string)preg_replace('/\r?\n[ \t]+/', ' ', $head); // en-têtes repliés
		$headers = [];
		foreach (preg_split('/\r?\n/', $head) ?: [] as $line) {
			$i = strpos($line, ':');
			if ($i === false) {
				continue;
			}
			$headers[strtolower(trim(substr($line, 0, $i)))][] = trim(substr($line, $i + 1));
		}
		return [$headers, $body];
	}

	/** @return array{0: string, 1: array<string, string>} */
	private static function contentType(string $value): array {
		$parts = explode(';', $value, 2);
		return [strtolower(trim($parts[0])) ?: 'text/plain', self::params($parts[1] ?? '')];
	}

	/** @return array<string, string> */
	private static function params(string $s): array {
		$out = [];
		$star = [];
		if (preg_match_all('/([A-Za-z0-9\-_*]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;]*)/', $s, $m, PREG_SET_ORDER)) {
			foreach ($m as [, $k, $v]) {
				$k = strtolower($k);
				$v = trim($v);
				if (str_starts_with($v, '"')) {
					$v = stripcslashes(substr($v, 1, -1));
				}
				if (preg_match('/^(.+?)\*(\d+)?\*?$/', $k, $km)) {
					// RFC 2231 : nom*=utf-8''... ou nom*0*=...
					$star[$km[1]][(int)($km[2] ?? 0)] = $v;
					continue;
				}
				$out[$k] = $v;
			}
		}
		foreach ($star as $k => $chunks) {
			ksort($chunks);
			$v = implode('', $chunks);
			if (preg_match("/^([A-Za-z0-9\-_]+)'[^']*'(.*)$/", $v, $vm)) {
				$v = self::toUtf8(rawurldecode($vm[2]), $vm[1]);
			} else {
				$v = rawurldecode($v);
			}
			$out[$k] = $v;
		}
		return $out;
	}

	private static function filename(string $disposition): string {
		$p = self::params(explode(';', $disposition, 2)[1] ?? '');
		return $p['filename'] ?? '';
	}

	private static function decodeBody(string $body, string $encoding): string {
		return match ($encoding) {
			'base64' => (string)base64_decode((string)preg_replace('/\s+/', '', $body)),
			'quoted-printable' => quoted_printable_decode($body),
			default => $body,
		};
	}

	public static function toUtf8(string $s, string $charset): string {
		$charset = strtoupper(trim($charset, " \"'"));
		if ($charset === '' || $charset === 'UTF-8' || $charset === 'US-ASCII') {
			return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
		}
		try {
			$out = @mb_convert_encoding($s, 'UTF-8', $charset === 'WINDOWS-1252' ? 'CP1252' : $charset);
			return is_string($out) ? $out : $s;
		} catch (\Throwable) {
			$out = @iconv($charset, 'UTF-8//IGNORE', $s);
			return $out !== false ? $out : $s;
		}
	}

	/** En-tête encodé RFC 2047 (=?utf-8?B?...?=) */
	public static function decodeHeader(string $v): string {
		if (!str_contains($v, '=?')) {
			return $v;
		}
		$v = (string)preg_replace('/\?=\s+=\?/', '?==?', $v);
		return (string)preg_replace_callback('/=\?([^?]+)\?([BbQq])\?([^?]*)\?=/', static function ($m) {
			$data = strtoupper($m[2]) === 'B' ? (string)base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));
			return self::toUtf8($data, $m[1]);
		}, $v);
	}

	/** @return array{email: string, name: string} */
	public static function address(string $v): array {
		if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>/', $v, $m)) {
			return ['email' => strtolower(trim($m[2])), 'name' => trim($m[1])];
		}
		if (preg_match('/[A-Za-z0-9._%+\-=]+@[A-Za-z0-9.\-]+/', $v, $m)) {
			return ['email' => strtolower($m[0]), 'name' => ''];
		}
		return ['email' => '', 'name' => ''];
	}

	public static function htmlToText(string $html): string {
		$html = (string)preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html);
		$html = (string)preg_replace('#<br\s*/?>|</p>|</div>|</li>|</tr>|</h[1-6]>#i', "\n", $html);
		return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}
}
