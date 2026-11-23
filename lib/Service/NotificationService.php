<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Envoi des notifications Nextcloud (cloche, push mobile, e-mail selon les préférences).
 */
class NotificationService {
	public function __construct(
		private INotificationManager $notificationManager,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param string[] $userIds
	 */
	public function notify(array $userIds, string $subject, Project $project, ?Task $task, string $actor, array $extra = []): void {
		foreach (array_unique($userIds) as $uid) {
			if ($uid === $actor && $subject !== 'task_due' && $subject !== 'task_overdue') {
				continue;
			}
			try {
				$n = $this->notificationManager->createNotification();
				$n->setApp(Application::APP_ID)
					->setUser($uid)
					->setDateTime($this->time->getDateTime())
					->setObject($task !== null ? 'task' : 'project', (string)($task?->getId() ?? $project->getId()))
					->setSubject($subject, array_merge([
						'actor' => $actor,
						'projectId' => (int)$project->getId(),
						'projectName' => (string)$project->getName(),
						'taskId' => $task?->getId(),
						'taskTitle' => $task?->getTitle(),
						'endDate' => $task?->getEndDate(),
					], $extra));
				$this->notificationManager->notify($n);
			} catch (\Throwable $e) {
				$this->logger->warning('Notification impossible : ' . $e->getMessage(), ['exception' => $e]);
			}
		}
	}

	public function dismissForTask(int $taskId): void {
		try {
			$n = $this->notificationManager->createNotification();
			$n->setApp(Application::APP_ID)->setObject('task', (string)$taskId);
			$this->notificationManager->markProcessed($n);
		} catch (\Throwable $e) {
			$this->logger->debug($e->getMessage(), ['exception' => $e]);
		}
	}
}
