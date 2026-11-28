<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\RuleService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Règles d'automatisation à déclenchement dans le temps (retard de N jours, échéance dans N jours).
 */
class RuleJob extends TimedJob {
	public function __construct(ITimeFactory $time, private RuleService $rules) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->rules->runTimed();
	}
}
