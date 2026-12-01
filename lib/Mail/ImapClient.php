<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Mail;

use OCA\GestionProjets\Exception\ExternalServiceException;

/**
 * Client IMAP minimal (sans extension PHP) : connexion, boîte de réception, messages non lus, lecture, marquage.
 */
class ImapClient {
	/** @var resource|null */
	private $socket = null;
	private int $tag = 0;

	public function __construct(
		private string $host,
		private int $port,
		private string $security = 'ssl', // ssl | starttls | none
		private int $timeout = 20,
	) {
	}

	public function connect(string $user, string $password): void {
		$scheme = $this->security === 'ssl' ? 'ssl://' : 'tcp://';
		$ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $this->host]]);
		$errno = 0;
		$errstr = '';
		$socket = @stream_socket_client($scheme . $this->host . ':' . $this->port, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
		if ($socket === false) {
			throw new ExternalServiceException('Connexion IMAP impossible à ' . $this->host . ':' . $this->port . ' : ' . $errstr);
		}
		stream_set_timeout($socket, $this->timeout);
		$this->socket = $socket;
		$greeting = $this->readLine();
		if (!str_starts_with($greeting, '* OK') && !str_starts_with($greeting, '* PREAUTH')) {
			throw new ExternalServiceException('Serveur IMAP inattendu : ' . trim($greeting));
		}
		if ($this->security === 'starttls') {
			$this->command('STARTTLS');
			if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
				throw new ExternalServiceException('STARTTLS refusé par le serveur IMAP');
			}
		}
		$this->command('LOGIN ' . self::quote($user) . ' ' . self::quote($password), 'Identifiants IMAP refusés');
	}

	public function select(string $mailbox = 'INBOX'): void {
		$this->command('SELECT ' . self::quote($mailbox), 'Boîte « ' . $mailbox . ' » introuvable');
	}

	/** @return int[] UID des messages non lus */
	public function unseen(): array {
		$uids = [];
		foreach ($this->command('UID SEARCH UNSEEN') as $line) {
			if (preg_match('/^\* SEARCH ?(.*)$/i', trim($line), $m)) {
				foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $uid) {
					if (ctype_digit($uid)) {
						$uids[] = (int)$uid;
					}
				}
			}
		}
		sort($uids);
		return $uids;
	}

	/** Message brut (sans le marquer lu). */
	public function fetch(int $uid): string {
		$raw = '';
		foreach ($this->command('UID FETCH ' . $uid . ' BODY.PEEK[]', null, true) as $chunk) {
			if (is_array($chunk)) {
				$raw = $chunk[0];
			}
		}
		return $raw;
	}

	public function markSeen(int $uid): void {
		$this->command('UID STORE ' . $uid . ' +FLAGS (\\Seen)');
	}

	public function logout(): void {
		if ($this->socket !== null) {
			try {
				$this->command('LOGOUT');
			} catch (\Throwable) {
			}
			$socket = $this->socket;
			$this->socket = null;
			fclose($socket);
		}
	}

	public static function quote(string $s): string {
		return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
	}

	/**
	 * Envoie une commande et lit la réponse jusqu'à la ligne étiquetée. Les littéraux {n} sont lus tels quels
	 * et rendus sous forme de tableau [contenu] quand $literals est vrai.
	 *
	 * @return list<string|array{0: string}>
	 */
	private function command(string $cmd, ?string $error = null, bool $literals = false): array {
		if ($this->socket === null) {
			throw new ExternalServiceException('Non connecté au serveur IMAP');
		}
		$tag = 'G' . (++$this->tag);
		fwrite($this->socket, $tag . ' ' . $cmd . "\r\n");
		$out = [];
		while (true) {
			$line = $this->readLine();
			if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
				$data = $this->readBytes((int)$m[1]);
				$out[] = $literals ? [$data] : $line . $data;
				continue;
			}
			if (str_starts_with($line, $tag . ' ')) {
				if (!preg_match('/^' . $tag . ' OK/i', $line)) {
					throw new ExternalServiceException(($error ?? 'Erreur IMAP') . ' : ' . trim(substr($line, strlen($tag) + 1)));
				}
				return $out;
			}
			$out[] = $line;
		}
	}

	private function readLine(): string {
		$line = fgets($this->socket);
		if ($line === false) {
			throw new ExternalServiceException('Connexion IMAP interrompue');
		}
		return $line;
	}

	private function readBytes(int $n): string {
		$data = '';
		while (strlen($data) < $n) {
			$chunk = fread($this->socket, min(65536, $n - strlen($data)));
			if ($chunk === false || $chunk === '') {
				throw new ExternalServiceException('Connexion IMAP interrompue');
			}
			$data .= $chunk;
		}
		return $data;
	}
}
