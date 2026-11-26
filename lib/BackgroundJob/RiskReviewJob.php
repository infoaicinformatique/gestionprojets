<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\RiskService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Rappel quotidien au responsable de chaque risque ouvert dont la date de revue est atteinte.
 */
class RiskReviewJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private RiskService $risks,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
	}

	protected function run($argument): void {
		$this->risks->remindReviews();
	}
}
