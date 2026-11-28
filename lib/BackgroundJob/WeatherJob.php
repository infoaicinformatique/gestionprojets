<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Service\WeatherService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Météo des projets : rappel aux responsables la veille, synthèse aux destinataires le jour choisi.
 */
class WeatherJob extends TimedJob {
	public function __construct(ITimeFactory $time, private WeatherService $weather) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->weather->runScheduled();
	}
}
