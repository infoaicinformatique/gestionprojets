<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\TimesheetService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Feuilles de temps : relance le lundi matin des semaines précédentes non soumises.
 */
class TimesheetJob extends TimedJob {
	public function __construct(ITimeFactory $time, private TimesheetService $timesheets) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->timesheets->sendReminders();
	}
}
