<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Event;
use OCA\GestionProjets\Db\EventMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCP\Activity\IManager as IActivityManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Journal des événements (timeline du projet) et publication dans le flux d'activité Nextcloud.
 */
class EventService {
	/** Actions publiées dans le type d'activité « tâches » */
	private const TASK_ACTIONS = [
		'task_created', 'task_updated', 'task_status', 'task_deleted', 'task_assigned',
		'comment_added', 'form_submission', 'attachment_added', 'attachment_removed', 'time_logged', 'checklist_done', 'report_signed',
	];

	public function __construct(
		private EventMapper $eventMapper,
		private MemberMapper $memberMapper,
		private PrincipalService $principals,
		private IActivityManager $activityManager,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private MatrixService $matrix,
		private TalkService $talk,
		private MattermostService $mattermost,
		private RocketChatService $rocketchat,
	) {
	}

	/**
	 * Enregistre un événement dans la timeline et le publie dans l'activité.
	 */
	public function log(Project $project, ?Task $task, string $userId, string $action, array $details = [], bool $publish = true): Event {
		$event = new Event();
		$event->setProjectId((int)$project->getId());
		$event->setTaskId($task?->getId());
		$event->setUserId($userId);
		$event->setAction($action);
		if ($task !== null && !isset($details['taskTitle'])) {
			$details['taskTitle'] = $task->getTitle();
		}
		$event->setDetails(json_encode($details, JSON_UNESCAPED_UNICODE));
		$event->setCreatedAt($this->time->getTime());
		$event = $this->eventMapper->insert($event);

		if ($publish) {
			$this->publishActivity($project, $task, $userId, $action, $details);
		}
		// Publication dans le salon Element / Matrix du projet (selon les événements configurés)
		$this->matrix->publish($project, $task, $userId, $action, $details);
		$this->talk->publish($project, $task, $userId, $action, $details);
		$this->mattermost->publish($project, $task, $userId, $action, $details);
		$this->rocketchat->publish($project, $task, $userId, $action, $details);
		return $event;
	}

	public function serialize(Event $e): array {
		$data = $e->jsonSerialize();
		$data['details'] = json_decode((string)$e->getDetails(), true) ?: [];
		$data['userDisplayName'] = $this->principals->getUserDisplayName($e->getUserId());
		return $data;
	}

	/**
	 * @return array[]
	 */
	public function list(int $projectId, ?int $taskId, ?int $before, int $limit): array {
		return array_map(fn (Event $e) => $this->serialize($e),
			$this->eventMapper->findForProject($projectId, $taskId, $before, $limit));
	}

	private function publishActivity(Project $project, ?Task $task, string $userId, string $action, array $details): void {
		try {
			$recipients = $this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId()));
			$recipients[] = (string)$project->getOwnerId();
			$recipients = array_unique($recipients);
			$type = in_array($action, self::TASK_ACTIONS, true) ? 'gestionprojets_task' : 'gestionprojets_project';
			$link = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
			if ($task !== null) {
				$link = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', [
					'id' => $project->getId(), 'taskId' => $task->getId(),
				]);
			}
			$params = array_merge($details, [
				'projectId' => (int)$project->getId(),
				'projectName' => (string)$project->getName(),
				'taskId' => $task?->getId(),
				'taskTitle' => $task?->getTitle(),
			]);
			foreach ($recipients as $recipient) {
				$activity = $this->activityManager->generateEvent();
				$activity->setApp(Application::APP_ID)
					->setType($type)
					->setAuthor($userId)
					->setAffectedUser($recipient)
					->setTimestamp($this->time->getTime())
					->setSubject($action, $params)
					->setLink($link);
				if ($task !== null) {
					$activity->setObject(Application::COMMENT_OBJECT_TYPE, (int)$task->getId(), (string)$task->getTitle());
				} else {
					$activity->setObject('gestionprojets_project', (int)$project->getId(), (string)$project->getName());
				}
				$this->activityManager->publish($activity);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Impossible de publier l\'activité : ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
