<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\ContractService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Contrats de maintenance : alertes avant et au dépassement des délais (contrôle toutes les 5 minutes).
 */
class SlaJob extends TimedJob {
	public function __construct(ITimeFactory $time, private ContractService $contracts) {
		parent::__construct($time);
		$this->setInterval(300);
	}

	protected function run($argument): void {
		$this->contracts->runWarnings();
	}
}
