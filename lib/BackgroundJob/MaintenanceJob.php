<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\EquipmentService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Maintenance préventive : crée les tâches des échéances qui entrent dans leur fenêtre de préparation.
 */
class MaintenanceJob extends TimedJob {
	public function __construct(ITimeFactory $time, private EquipmentService $equipments) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->equipments->runMaintenance();
	}
}
