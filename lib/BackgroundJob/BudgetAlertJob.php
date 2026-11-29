<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\FinanceService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Suivi financier : alertes de consommation du budget et de dépassement prévu (contrôle toutes les 6 heures).
 */
class BudgetAlertJob extends TimedJob {
	public function __construct(ITimeFactory $time, private FinanceService $finance) {
		parent::__construct($time);
		$this->setInterval(6 * 3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->finance->checkAll();
	}
}
