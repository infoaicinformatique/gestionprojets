<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\AbsenceService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Import des absences depuis l'agenda choisi par chacun (toutes les 6 heures).
 */
class AbsenceImportJob extends TimedJob {
	public function __construct(ITimeFactory $time, private AbsenceService $absences) {
		parent::__construct($time);
		$this->setInterval(6 * 3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->absences->importAll();
	}
}
