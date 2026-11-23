<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\SettingsService;
use OCA\GestionProjets\Service\TalkDigestService;
use OCA\GestionProjets\Service\TalkService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;

/**
 * Point du matin dans la conversation Talk de chaque projet (jours ouvrés, à partir de 8 h) :
 * tâches en retard et échéances du jour et du lendemain. Rien n'est publié s'il n'y a rien à signaler.
 */
class TalkDigestJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private SettingsService $settings,
		private TalkService $talk,
		private TalkDigestService $digest,
		private IAppConfig $appConfig,
	) {
		parent::__construct($time);
		$this->setInterval(1800);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		if (!$this->settings->get('talk_digest') || !$this->settings->get('talk_bot') || !$this->talk->isAvailable()) {
			return;
		}
		$now = $this->time->getDateTime('now', new \DateTimeZone(date_default_timezone_get()));
		$today = $now->format('Y-m-d');
		$hour = min(23, (int)$this->settings->get('talk_digest_hour'));
		if ((int)$now->format('G') < $hour
			|| !in_array((int)$now->format('N'), array_map('intval', (array)$this->settings->get('working_days')), true)
			|| $this->appConfig->getValueString(Application::APP_ID, 'talk_digest_last') === $today) {
			return;
		}
		$this->appConfig->setValueString(Application::APP_ID, 'talk_digest_last', $today);
		foreach ($this->projectMapper->findAll() as $project) {
			if (!$project->getTalkToken() || $project->getArchived() || in_array($project->getStatus(), ['completed', 'cancelled', 'on_hold'], true)) {
				continue;
			}
			$text = $this->digest->build($project, $this->taskMapper->findByProject((int)$project->getId()), $today);
			if ($text !== null) {
				$this->talk->send((string)$project->getTalkToken(), $text);
			}
		}
	}
}
