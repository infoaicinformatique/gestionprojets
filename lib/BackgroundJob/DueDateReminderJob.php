<?php

declare(strict_types=1);

namespace OCA\GestionProjets\BackgroundJob;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\MatrixService;
use OCA\GestionProjets\Service\NotificationService;
use OCA\GestionProjets\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Rappels d'échéance : notifie les personnes affectées aux tâches qui arrivent à échéance
 * (selon le délai configuré) ou qui sont en retard. Un seul rappel par tâche.
 */
class DueDateReminderJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private AssignmentMapper $assignmentMapper,
		private ResourceMapper $resourceMapper,
		private NotificationService $notifications,
		private SettingsService $settings,
		private MatrixService $matrix,
		private \OCA\GestionProjets\Service\TalkService $talk,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$today = $this->time->getDateTime()->format('Y-m-d');
		$days = (int)$this->settings->get('reminder_days');
		$until = (new \DateTimeImmutable($today))->modify('+' . max(0, $days) . ' days')->format('Y-m-d');
		$projects = [];
		foreach ($this->taskMapper->findDueForReminder($until) as $task) {
			$pid = (int)$task->getProjectId();
			if (!isset($projects[$pid])) {
				try {
					$projects[$pid] = $this->projectMapper->find($pid);
				} catch (\Throwable) {
					$projects[$pid] = false;
				}
			}
			$project = $projects[$pid];
			if ($project === false || $project->getArchived() || in_array($project->getStatus(), ['completed', 'cancelled'], true)) {
				continue;
			}
			$resIds = array_map(static fn ($a) => (int)$a->getResourceId(), $this->assignmentMapper->findBy('task_id', (int)$task->getId()));
			$users = [];
			foreach ($this->resourceMapper->findByIn('id', $resIds) as $r) {
				if ($r->getUserId()) {
					$users[] = (string)$r->getUserId();
				}
			}
			$subject = $task->getEndDate() < $today ? 'task_overdue' : 'task_due';
			if ($users !== []) {
				$this->notifications->notify($users, $subject, $project, $task, '');
			}
			$this->matrix->publish($project, $task, '', $subject, []);
			$this->talk->publish($project, $task, '', $subject, []);
			$task->setRemindedAt($this->time->getTime());
			$this->taskMapper->update($task);
		}
	}
}
