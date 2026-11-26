<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Baseline;
use OCA\GestionProjets\Db\BaselineMapper;
use OCA\GestionProjets\Db\BaselineTask;
use OCA\GestionProjets\Db\BaselineTaskMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Plannings de référence (baselines) : les dates des tâches sont figées à un moment donné (lancement, avenant…),
 * puis comparées au planning courant. Les écarts sont exprimés en jours calendaires (positif = retard).
 */
class BaselineService {
	public function __construct(
		private BaselineMapper $baselines,
		private BaselineTaskMapper $baselineTasks,
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private EventService $events,
		private PrincipalService $principals,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @return array{baselines: list<array>, referenceId: ?int}
	 */
	public function list(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$rows = $this->baselines->findBy('project_id', $projectId, 'created_at', 'DESC');
		$counts = [];
		foreach ($rows as $b) {
			$counts[(int)$b->getId()] = count($this->baselineTasks->findBy('baseline_id', (int)$b->getId()));
		}
		return [
			'baselines' => array_map(fn (Baseline $b) => $b->jsonSerialize() + [
				'createdByName' => $this->principals->getUserDisplayName((string)$b->getCreatedBy()),
				'tasks' => $counts[(int)$b->getId()] ?? 0,
			], $rows),
			'referenceId' => $project->getBaselineId(),
		];
	}

	/**
	 * Fige les dates de toutes les tâches du projet ; le nouveau planning devient la référence.
	 */
	public function create(int $projectId, string $userId, string $name): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$name = trim($name) !== '' ? mb_substr(trim($name), 0, 255) : 'Référence du ' . date('d/m/Y', $this->time->getTime());
		$tasks = array_filter($this->taskMapper->findByProject($projectId), static fn (Task $t) => $t->getStartDate() || $t->getEndDate());
		if ($tasks === []) {
			throw new ValidationException('Aucune tâche datée à figer dans le planning de référence');
		}
		$baseline = new Baseline();
		$baseline->setProjectId($projectId);
		$baseline->setName($name);
		$baseline->setCreatedBy($userId);
		$baseline->setCreatedAt($this->time->getTime());
		$baseline = $this->baselines->insert($baseline);
		foreach ($tasks as $t) {
			$row = new BaselineTask();
			$row->setBaselineId((int)$baseline->getId());
			$row->setTaskId((int)$t->getId());
			$row->setTitle(mb_substr((string)$t->getTitle(), 0, 255));
			$row->setType($t->getType());
			$row->setStartDate($t->getStartDate());
			$row->setEndDate($t->getEndDate());
			$row->setEstimatedHours($t->getEstimatedHours());
			$this->baselineTasks->insert($row);
		}
		$project->setBaselineId((int)$baseline->getId());
		$this->projectMapper->update($project);
		$this->events->log($project, null, $userId, 'baseline_created', ['name' => $name, 'tasks' => count($tasks)]);
		return $this->list($projectId, $userId);
	}

	public function setReference(int $projectId, string $userId, ?int $baselineId): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		if ($baselineId !== null) {
			$this->find($projectId, $baselineId);
		}
		$project->setBaselineId($baselineId);
		$this->projectMapper->update($project);
		return $this->list($projectId, $userId);
	}

	public function delete(int $projectId, string $userId, int $baselineId): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$baseline = $this->find($projectId, $baselineId);
		$this->baselineTasks->deleteBy('baseline_id', $baselineId);
		$this->baselines->delete($baseline);
		if ((int)$project->getBaselineId() === $baselineId) {
			$project->setBaselineId(null);
			$this->projectMapper->update($project);
		}
		return $this->list($projectId, $userId);
	}

	private function find(int $projectId, int $baselineId): Baseline {
		try {
			$b = $this->baselines->find($baselineId);
		} catch (\Throwable) {
			throw new NotFoundException('Planning de référence introuvable');
		}
		if ((int)$b->getProjectId() !== $projectId) {
			throw new NotFoundException('Planning de référence introuvable');
		}
		return $b;
	}

	/**
	 * Écarts du planning courant par rapport à la référence du projet (null : aucune référence).
	 */
	public function variance(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$id = $project->getBaselineId();
		if (!$id) {
			return ['baseline' => null];
		}
		try {
			$baseline = $this->find($projectId, (int)$id);
		} catch (NotFoundException) {
			return ['baseline' => null];
		}
		$base = [];
		foreach ($this->baselineTasks->findBy('baseline_id', (int)$id) as $r) {
			$base[(int)$r->getTaskId()] = ['title' => (string)$r->getTitle(), 'type' => (string)$r->getType(),
				'start' => $r->getStartDate(), 'end' => $r->getEndDate()];
		}
		$current = [];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$current[(int)$t->getId()] = ['title' => (string)$t->getTitle(), 'type' => (string)$t->getType(),
				'start' => $t->getStartDate(), 'end' => $t->getEndDate(), 'status' => (string)$t->getStatus()];
		}
		return ['baseline' => $baseline->jsonSerialize()] + self::compare($base, $current);
	}

	/** Jours calendaires de a à b (positif si b est après a), null si une date manque. */
	public static function days(?string $a, ?string $b): ?int {
		if (!$a || !$b) {
			return null;
		}
		return (int)round((strtotime(substr($b, 0, 10) . ' 12:00') - strtotime(substr($a, 0, 10) . ' 12:00')) / 86400);
	}

	/**
	 * Compare le planning courant à la référence.
	 *
	 * @param array<int, array{title: string, type: string, start: ?string, end: ?string}> $base
	 * @param array<int, array{title: string, type: string, start: ?string, end: ?string, status: string}> $current
	 * @return array{tasks: array<int, array>, removed: list<array>, milestones: list<array>, summary: array}
	 */
	public static function compare(array $base, array $current): array {
		$tasks = [];
		$late = $lateMilestones = $added = 0;
		$maxSlip = 0;
		foreach ($current as $id => $t) {
			if ($t['status'] === 'cancelled') {
				continue;
			}
			$b = $base[$id] ?? null;
			if ($b === null) {
				$tasks[$id] = ['state' => 'new', 'baselineStart' => null, 'baselineEnd' => null, 'startDelta' => null, 'endDelta' => null];
				$added++;
				continue;
			}
			$endDelta = self::days($b['end'] ?? $b['start'], $t['end'] ?? $t['start']);
			$startDelta = self::days($b['start'] ?? $b['end'], $t['start'] ?? $t['end']);
			$state = $endDelta === null ? 'no_dates' : ($endDelta > 0 ? 'late' : ($endDelta < 0 ? 'early' : 'on_time'));
			if ($state === 'late') {
				$late++;
				$maxSlip = max($maxSlip, $endDelta);
				if ($t['type'] === 'milestone') {
					$lateMilestones++;
				}
			}
			$tasks[$id] = ['state' => $state, 'baselineStart' => $b['start'], 'baselineEnd' => $b['end'],
				'startDelta' => $startDelta, 'endDelta' => $endDelta];
		}
		$removed = [];
		foreach ($base as $id => $b) {
			if (!isset($current[$id])) {
				$removed[] = ['taskId' => $id, 'title' => $b['title'], 'baselineStart' => $b['start'], 'baselineEnd' => $b['end']];
			}
		}
		$endOf = static function (array $list): ?string {
			$ends = array_filter(array_map(static fn ($t) => $t['end'] ?? $t['start'], $list));
			return $ends === [] ? null : max($ends);
		};
		$activeCurrent = array_filter($current, static fn ($t) => $t['status'] !== 'cancelled');
		$baseEnd = $endOf($base);
		$currentEnd = $endOf($activeCurrent);
		$milestones = [];
		foreach ($tasks as $id => $v) {
			if (($current[$id]['type'] ?? '') === 'milestone' && $v['state'] !== 'new') {
				$milestones[] = ['taskId' => $id, 'title' => $current[$id]['title'], 'baselineEnd' => $v['baselineEnd'],
					'end' => $current[$id]['end'] ?? $current[$id]['start'], 'endDelta' => $v['endDelta']];
			}
		}
		usort($milestones, static fn ($a, $b) => strcmp((string)$a['baselineEnd'], (string)$b['baselineEnd']));
		return [
			'tasks' => $tasks,
			'removed' => $removed,
			'milestones' => $milestones,
			'summary' => [
				'late' => $late,
				'lateMilestones' => $lateMilestones,
				'added' => $added,
				'removed' => count($removed),
				'maxSlip' => $maxSlip,
				'baselineEnd' => $baseEnd,
				'currentEnd' => $currentEnd,
				'endSlip' => self::days($baseEnd, $currentEnd),
			],
		];
	}
}
