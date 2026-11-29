<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\CrossDependency;
use OCA\GestionProjets\Db\CrossDependencyMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Dépendances entre tâches de projets différents (fin → début, avec décalage) : quand la tâche du projet A est
 * repoussée, celle du projet B qui l'attend est décalée d'autant (ainsi que ses propres successeurs dans B), et les
 * responsables de B sont prévenus. Une dépendance ne ramène jamais une tâche plus tôt.
 */
class CrossDependencyService {
	/** Garde-fou contre les chaînes trop longues */
	private const MAX_DEPTH = 20;

	public function __construct(
		private CrossDependencyMapper $mapper,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private MemberMapper $members,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private SettingsService $settings,
		private EventService $events,
		private NotificationService $notifications,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	private function tasks(): TaskService {
		return \OCP\Server::get(TaskService::class);
	}

	/** Dépendances d'une tâche avec les autres projets (ce qu'elle attend, ce qu'elle bloque) */
	public function forTask(int $taskId, string $userId): array {
		[$task] = $this->tasks()->requireTask($taskId, $userId);
		$accessible = array_flip($this->permissions->accessibleProjectIds($userId));
		$serialize = function (CrossDependency $d, int $otherId) use ($accessible): ?array {
			try {
				$other = $this->taskMapper->find($otherId);
			} catch (DoesNotExistException) {
				return null;
			}
			$visible = isset($accessible[(int)$other->getProjectId()]);
			$project = $visible ? $this->projectMapper->find((int)$other->getProjectId()) : null;
			return [
				'id' => (int)$d->getId(),
				'lag' => (int)$d->getLag(),
				'taskId' => $visible ? (int)$other->getId() : null,
				'title' => $visible ? $other->getTitle() : 'Tâche d\'un projet auquel vous n\'avez pas accès',
				'projectId' => $visible ? (int)$other->getProjectId() : null,
				'projectName' => $project?->getName(),
				'projectColor' => $project?->getColor(),
				'startDate' => $other->getStartDate(),
				'endDate' => $other->getEndDate(),
				'status' => $other->getStatus(),
			];
		};
		$id = (int)$task->getId();
		return [
			'predecessors' => array_values(array_filter(array_map(fn ($d) => $serialize($d, (int)$d->getPredecessorId()), $this->mapper->findBy('successor_id', $id)))),
			'successors' => array_values(array_filter(array_map(fn ($d) => $serialize($d, (int)$d->getSuccessorId()), $this->mapper->findBy('predecessor_id', $id)))),
		];
	}

	/** Tâches des autres projets accessibles, pour choisir celle qu'on attend */
	public function search(int $taskId, string $userId, string $term): array {
		[$task] = $this->tasks()->requireTask($taskId, $userId);
		$ids = array_values(array_diff($this->permissions->accessibleProjectIds($userId), [(int)$task->getProjectId()]));
		if ($ids === [] || mb_strlen(trim($term)) < 2) {
			return [];
		}
		$projects = [];
		foreach ($this->projectMapper->findByIds($ids) as $p) {
			$projects[(int)$p->getId()] = $p;
		}
		$out = [];
		foreach ($this->taskMapper->search($ids, trim($term), 20) as $t) {
			$p = $projects[(int)$t->getProjectId()] ?? null;
			if ($p === null || $p->getArchived()) {
				continue;
			}
			$out[] = ['id' => (int)$t->getId(), 'title' => $t->getTitle(), 'projectName' => $p->getName(), 'projectColor' => $p->getColor(),
				'startDate' => $t->getStartDate(), 'endDate' => $t->getEndDate(), 'status' => $t->getStatus()];
		}
		return $out;
	}

	/**
	 * La tâche $successorId attend la fin de $predecessorId (autre projet), avec $lag jours de décalage.
	 */
	public function add(int $successorId, int $predecessorId, int $lag, string $userId): array {
		[$succ] = $this->tasks()->requireTask($successorId, $userId, PermissionService::ROLE_MEMBER);
		[$pred] = $this->tasks()->requireTask($predecessorId, $userId);
		if ((int)$succ->getProjectId() === (int)$pred->getProjectId()) {
			throw new ValidationException('Les deux tâches sont dans le même projet : utilisez une dépendance du planning');
		}
		$lag = max(-365, min(365, $lag));
		foreach ($this->mapper->findBy('successor_id', $successorId) as $d) {
			if ((int)$d->getPredecessorId() === $predecessorId) {
				throw new ValidationException('Cette dépendance existe déjà');
			}
		}
		if ($this->reaches($successorId, $predecessorId)) {
			throw new ValidationException('Cette dépendance créerait une boucle entre les projets');
		}
		$d = new CrossDependency();
		$d->setPredecessorId($predecessorId);
		$d->setSuccessorId($successorId);
		$d->setLag($lag);
		$d->setCreatedBy($userId);
		$d->setCreatedAt($this->time->getTime());
		$this->mapper->insert($d);
		$moved = $this->tasksMoved([$predecessorId], $userId);
		return $this->forTask($successorId, $userId) + ['shifted' => $moved];
	}

	public function delete(int $id, string $userId): void {
		try {
			$d = $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Dépendance introuvable');
		}
		// Le projet qui attend (successeur) décide ; le responsable du projet amont aussi
		$allowed = false;
		foreach ([[(int)$d->getSuccessorId(), PermissionService::ROLE_MEMBER], [(int)$d->getPredecessorId(), PermissionService::ROLE_MANAGER]] as [$tid, $role]) {
			try {
				$this->tasks()->requireTask($tid, $userId, $role);
				$allowed = true;
				break;
			} catch (\Throwable) {
				// essai suivant
			}
		}
		if (!$allowed) {
			throw new \OCA\GestionProjets\Exception\ForbiddenException('Vous ne pouvez pas retirer cette dépendance');
		}
		$this->mapper->delete($d);
	}

	/** Le successeur mène-t-il déjà (par d'autres dépendances inter-projets) au prédécesseur ? */
	private function reaches(int $from, int $to, int $depth = 0): bool {
		if ($from === $to) {
			return true;
		}
		if ($depth > self::MAX_DEPTH) {
			return false;
		}
		foreach ($this->mapper->findBy('predecessor_id', $from) as $d) {
			if ($this->reaches((int)$d->getSuccessorId(), $to, $depth + 1)) {
				return true;
			}
		}
		return false;
	}

	/** Premier jour ouvré à partir d'une date (incluse) */
	private function nextWorkingDay(int $day): int {
		$working = array_map('intval', (array)$this->settings->get('working_days')) ?: [1, 2, 3, 4, 5];
		for ($i = 0; $i < 7; $i++) {
			if (in_array(($day + $i + 4) % 7, $working, true)) {
				return $day + $i;
			}
		}
		return $day;
	}

	/**
	 * Des tâches ont bougé : les tâches des autres projets qui les attendent sont repoussées si nécessaire.
	 *
	 * @param int[] $taskIds
	 * @return array<int, array{start: string, end: string, projectId: int}> tâches décalées (tous projets)
	 */
	public function tasksMoved(array $taskIds, string $actor, int $depth = 0, array &$seen = []): array {
		if ($depth > self::MAX_DEPTH || $taskIds === []) {
			return [];
		}
		$moved = [];
		foreach ($this->mapper->findByIn('predecessor_id', array_values(array_unique($taskIds))) as $d) {
			$key = (int)$d->getId();
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			try {
				$pred = $this->taskMapper->find((int)$d->getPredecessorId());
				$succ = $this->taskMapper->find((int)$d->getSuccessorId());
			} catch (DoesNotExistException) {
				$this->mapper->delete($d);
				continue;
			}
			if (!$pred->getEndDate() || !$succ->getStartDate() || in_array($succ->getStatus(), ['done', 'cancelled'], true)) {
				continue;
			}
			$earliest = $this->nextWorkingDay(SchedulingService::toDay((string)$pred->getEndDate()) + 1 + (int)$d->getLag());
			$start = SchedulingService::toDay((string)$succ->getStartDate());
			if ($start >= $earliest) {
				continue;
			}
			$delta = $earliest - $start;
			$fromStart = (string)$succ->getStartDate();
			$fromEnd = (string)$succ->getEndDate();
			$succ->setStartDate(SchedulingService::fromDay($start + $delta));
			if ($succ->getEndDate()) {
				$succ->setEndDate(SchedulingService::fromDay(SchedulingService::toDay((string)$succ->getEndDate()) + $delta));
			}
			$succ->setUpdatedAt($this->time->getTime());
			$this->taskMapper->update($succ);
			$projectId = (int)$succ->getProjectId();
			$moved[(int)$succ->getId()] = ['start' => (string)$succ->getStartDate(), 'end' => (string)$succ->getEndDate(), 'projectId' => $projectId];
			// Successeurs dans le projet B
			$cascade = $this->tasks()->propagate($projectId, [(int)$succ->getId()]);
			foreach ($cascade as $id => $dates) {
				$moved[(int)$id] = $dates + ['projectId' => $projectId];
			}
			$this->tasks()->rollup($projectId);
			$this->announce($succ, $pred, $actor, $fromStart, $fromEnd, $delta, count($cascade));
			// Et au-delà : dépendances inter-projets des tâches décalées
			$moved += $this->tasksMoved(array_keys($moved), $actor, $depth + 1, $seen);
		}
		return $moved;
	}

	private function announce(Task $succ, Task $pred, string $actor, string $fromStart, string $fromEnd, int $delta, int $cascade): void {
		try {
			$project = $this->projectMapper->find((int)$succ->getProjectId());
			$predProject = $this->projectMapper->find((int)$pred->getProjectId());
			$details = [
				'fromStart' => $fromStart, 'fromEnd' => $fromEnd, 'toStart' => $succ->getStartDate(), 'toEnd' => $succ->getEndDate(),
				'shifted' => $cascade, 'byProject' => $predProject->getName(), 'byTask' => $pred->getTitle(), 'days' => $delta,
			];
			$this->events->log($project, $succ, $actor, 'task_rescheduled', $details, false);
			$managers = $this->principals->expandMembers(array_filter($this->members->findByProject((int)$project->getId()),
				static fn ($m) => $m->getRole() === PermissionService::ROLE_MANAGER));
			$managers[] = (string)$project->getOwnerId();
			$this->notifications->notify(array_values(array_unique(array_filter($managers))), 'xdep_shifted', $project, $succ, $actor, [
				'days' => $delta, 'byProject' => (string)$predProject->getName(), 'byTask' => (string)$pred->getTitle(),
			]);
		} catch (\Throwable $e) {
			$this->logger->warning('Dépendance entre projets : annonce impossible : ' . $e->getMessage());
		}
	}
}
