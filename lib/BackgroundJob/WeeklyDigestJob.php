<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\DigestService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Récapitulatif hebdomadaire personnel : vérifié toutes les heures, envoyé une fois le jour choisi par chacun.
 */
class WeeklyDigestJob extends TimedJob {
	public function __construct(ITimeFactory $time, private DigestService $digest) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->digest->runScheduled();
	}
}
