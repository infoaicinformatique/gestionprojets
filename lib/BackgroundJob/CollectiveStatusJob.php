<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\CollectiveStatusService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Met à jour la page « Suivi du projet » des collectifs de projet (toutes les 15 minutes, si le projet a changé).
 */
class CollectiveStatusJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private ProjectMapper $projectMapper,
		private CollectiveStatusService $status,
	) {
		parent::__construct($time);
		$this->setInterval(900);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		if (!$this->status->isEnabled()) {
			return;
		}
		foreach ($this->projectMapper->findAll() as $project) {
			if ($project->getCollectiveId()) {
				$this->status->update($project);
			}
		}
	}
}
