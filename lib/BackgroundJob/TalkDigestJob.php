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
 * Point du matin dans la conversation Talk, le salon Element, le canal Mattermost et le salon Rocket.Chat de chaque projet (jours ouvrés, à partir de 8 h) :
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
		private \OCA\GestionProjets\Service\MatrixService $matrix,
		private \OCA\GestionProjets\Service\MattermostService $mattermost,
		private \OCA\GestionProjets\Service\RocketChatService $rocketchat,
		private IAppConfig $appConfig,
	) {
		parent::__construct($time);
		$this->setInterval(1800);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		$toTalk = $this->settings->get('talk_digest') && $this->settings->get('talk_bot') && $this->talk->isAvailable();
		$toMatrix = $this->settings->get('matrix_digest') && $this->settings->get('matrix_enabled') && $this->matrix->isConfigured();
		$toMattermost = $this->settings->get('mattermost_digest') && $this->mattermost->isConfigured();
		$toRocket = $this->settings->get('rocketchat_digest') && $this->rocketchat->isConfigured();
		if (!$toTalk && !$toMatrix && !$toMattermost && !$toRocket) {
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
			$talk = $toTalk && $project->getTalkToken();
			$matrix = $toMatrix && $project->getMatrixRoomId();
			$mattermost = $toMattermost && $project->getMattermostChannelId();
			$rocket = $toRocket && $project->getRocketchatRoomId();
			if ((!$talk && !$matrix && !$mattermost && !$rocket) || $project->getArchived() || in_array($project->getStatus(), ['completed', 'cancelled', 'on_hold'], true)) {
				continue;
			}
			$tasks = $this->taskMapper->findByProject((int)$project->getId());
			if ($talk && ($text = $this->digest->build($project, $tasks, $today)) !== null) {
				$this->talk->send((string)$project->getTalkToken(), $text);
			}
			if ($matrix && ($text = $this->digest->build($project, $tasks, $today, false)) !== null) {
				$this->matrix->postMessage($project, $text);
			}
			if ($mattermost && ($text = $this->digest->build($project, $tasks, $today, false)) !== null) {
				$this->mattermost->postMessage($project, $text . "\n_Commandes : `/projet aide`_");
			}
			if ($rocket && ($text = $this->digest->build($project, $tasks, $today, false)) !== null) {
				$this->rocketchat->postMessage($project, $text);
			}
		}
	}
}
