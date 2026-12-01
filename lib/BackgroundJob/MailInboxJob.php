<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\MailInboxService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * E-mail → tâche : relève de la boîte aux lettres des demandes (toutes les 5 minutes).
 */
class MailInboxJob extends TimedJob {
	public function __construct(ITimeFactory $time, private MailInboxService $inbox, private LoggerInterface $logger) {
		parent::__construct($time);
		$this->setInterval(300);
	}

	protected function run($argument): void {
		try {
			$this->inbox->run();
		} catch (\Throwable $e) {
			$this->logger->warning('E-mail → tâche : relève impossible : ' . $e->getMessage());
		}
	}
}
