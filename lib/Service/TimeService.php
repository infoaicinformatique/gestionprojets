<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\TimeEntry;
use OCA\GestionProjets\Db\TimeEntryMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Suivi du temps passé (feuilles de temps).
 */
class TimeService {
	public function __construct(
		private TimeEntryMapper $mapper,
		private TaskService $tasks,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private EventService $events,
		private ITimeFactory $time,
	) {
	}

	public function serialize(TimeEntry $e): array {
		$data = $e->jsonSerialize();
		$data['userDisplayName'] = $this->principals->getUserDisplayName($e->getUserId());
		return $data;
	}

	public function listForProject(int $projectId, string $userId, ?string $from, ?string $to): array {
		$this->permissions->requireRole($projectId, $userId);
		$from = SchedulingService::isValidDate($from) ? $from : null;
		$to = SchedulingService::isValidDate($to) ? $to : null;
		return array_map(fn (TimeEntry $e) => $this->serialize($e), $this->mapper->findForProject($projectId, $from, $to));
	}

	public function listForTask(int $taskId, string $userId): array {
		$this->tasks->requireTask($taskId, $userId);
		return array_map(fn (TimeEntry $e) => $this->serialize($e), $this->mapper->findBy('task_id', $taskId, 'date', 'DESC'));
	}

	public function create(int $taskId, string $userId, array $input): array {
		[$task, $project] = $this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
		$e = new TimeEntry();
		$e->setProjectId((int)$project->getId());
		$e->setTaskId((int)$task->getId());
		$e->setUserId($userId);
		$e->setCreatedAt($this->time->getTime());
		$e->setBillable(true);
		$this->apply($e, $input + ['date' => $this->time->getDateTime()->format('Y-m-d')]);
		$this->timesheets()->assertEditable($userId, (string)$e->getDate());
		$e = $this->mapper->insert($e);
		$this->events->log($project, $task, $userId, 'time_logged', ['hours' => $e->getHours(), 'date' => $e->getDate()], false);
		return $this->serialize($e);
	}

	public function update(int $id, string $userId, array $input): array {
		$e = $this->getEditable($id, $userId);
		$this->timesheets()->assertEditable((string)$e->getUserId(), (string)$e->getDate());
		$this->apply($e, $input);
		$this->timesheets()->assertEditable((string)$e->getUserId(), (string)$e->getDate());
		return $this->serialize($this->mapper->update($e));
	}

	public function delete(int $id, string $userId): void {
		$e = $this->getEditable($id, $userId);
		$this->timesheets()->assertEditable((string)$e->getUserId(), (string)$e->getDate());
		$this->mapper->delete($e);
	}

	private function timesheets(): TimesheetService {
		return \OCP\Server::get(TimesheetService::class);
	}

	private function getEditable(int $id, string $userId): TimeEntry {
		try {
			$e = $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Saisie introuvable');
		}
		$project = $this->permissions->requireRole((int)$e->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if ($e->getUserId() !== $userId && !$this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER)) {
			throw new ForbiddenException('Vous ne pouvez modifier que vos propres saisies');
		}
		return $e;
	}

	private function apply(TimeEntry $e, array $input): void {
		if (array_key_exists('date', $input)) {
			if (!SchedulingService::isValidDate((string)$input['date'])) {
				throw new ValidationException('Date invalide');
			}
			$e->setDate((string)$input['date']);
		}
		if (array_key_exists('hours', $input)) {
			$h = round((float)$input['hours'], 2);
			if ($h <= 0 || $h > 24) {
				throw new ValidationException('La durée doit être comprise entre 0 et 24 heures');
			}
			$e->setHours($h);
		}
		if (array_key_exists('comment', $input)) {
			$e->setComment($input['comment'] !== null ? mb_substr((string)$input['comment'], 0, 1000) : null);
		}
		if (array_key_exists('billable', $input)) {
			$e->setBillable((bool)$input['billable']);
		}
		if ($e->getHours() === null) {
			throw new ValidationException('Durée obligatoire');
		}
	}
}
