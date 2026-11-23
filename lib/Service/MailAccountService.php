<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCP\Mail\Provider\Address;
use OCP\Mail\Provider\IManager;
use OCP\Mail\Provider\IMessageSend;
use OCP\Mail\Provider\IService;
use Psr\Log\LoggerInterface;

/**
 * Envoi depuis les comptes de l'application Mail de l'utilisateur (API « Mail Provider » de Nextcloud 30+) :
 * le message part de sa propre adresse, par son serveur de messagerie, et une copie est rangée dans ses
 * éléments envoyés.
 */
class MailAccountService {
	public function __construct(
		private IManager $manager,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('mail_account_reports') && $this->manager->has();
	}

	/**
	 * Comptes Mail de l'utilisateur capables d'envoyer.
	 *
	 * @return list<array{id: string, label: string, address: string, name: string}>
	 */
	public function accounts(string $userId): array {
		if (!$this->isAvailable()) {
			return [];
		}
		$out = [];
		try {
			foreach ($this->manager->services($userId) as $providerServices) {
				foreach ($providerServices as $service) {
					if (!$service instanceof IMessageSend) {
						continue;
					}
					$address = $service->getPrimaryAddress();
					$out[] = [
						'id' => (string)$service->id(),
						'label' => (string)$service->getLabel(),
						'address' => (string)$address->getAddress(),
						'name' => (string)$address->getLabel(),
					];
				}
			}
		} catch (\Throwable $e) {
			$this->logger->info('Comptes Mail indisponibles : ' . $e->getMessage());
		}
		return $out;
	}

	/**
	 * Envoie un message depuis le compte Mail indiqué (destinataires en copie cachée).
	 *
	 * @param string[] $bcc
	 */
	public function send(string $userId, string $accountId, string $subject, string $html, string $plain, array $bcc): void {
		if (!$this->isAvailable()) {
			throw new \OCA\GestionProjets\Exception\ValidationException('L\'envoi depuis l\'application Mail n\'est pas disponible');
		}
		$service = $this->manager->findServiceById($userId, $accountId);
		if (!$service instanceof IService || !$service instanceof IMessageSend) {
			throw new \OCA\GestionProjets\Exception\ValidationException('Compte Mail introuvable');
		}
		$from = $service->getPrimaryAddress();
		$message = $service->initiateMessage();
		$message->setFrom(new Address((string)$from->getAddress(), (string)$from->getLabel()));
		$message->setTo(new Address((string)$from->getAddress(), (string)$from->getLabel()));
		$message->setBcc(...array_map(static fn (string $e) => new Address($e), $bcc));
		$message->setSubject($subject);
		$message->setBodyHtml($html);
		$message->setBodyPlain($plain);
		$service->sendMessage($message);
	}
}
