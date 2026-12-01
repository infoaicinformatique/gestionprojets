<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Assignment;
use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\AttachmentMapper;
use OCA\GestionProjets\Db\ChecklistItem;
use OCA\GestionProjets\Db\ChecklistItemMapper;
use OCA\GestionProjets\Db\Dependency;
use OCA\GestionProjets\Db\DependencyMapper;
use OCA\GestionProjets\Db\LabelMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskLabel;
use OCA\GestionProjets\Db\TaskLabelMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Db\TimeEntryMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Comments\ICommentsManager;
use OCP\IDBConnection;

class TaskService {
	public const TYPES = ['task', 'milestone', 'phase'];
	public const STATUSES = ['todo', 'in_progress', 'review', 'blocked', 'done', 'cancelled'];

	public function __construct(
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private AssignmentMapper $assignmentMapper,
		private DependencyMapper $dependencyMapper,
		private LabelMapper $labelMapper,
		private TaskLabelMapper $taskLabelMapper,
		private ChecklistItemMapper $checklistMapper,
		private AttachmentMapper $attachmentMapper,
		private TimeEntryMapper $timeEntryMapper,
		private ResourceMapper $resourceMapper,
		private ResourceService $resources,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private SchedulingService $scheduling,
		private EventService $events,
		private NotificationService $notifications,
		private ICommentsManager $commentsManager,
		private \OCA\GestionProjets\Db\MemberMapper $memberMapper,
		private ITimeFactory $time,
		private IDBConnection $db,
	) {
	}

	/**
	 * Récupère une tâche et vérifie le rôle de l'utilisateur sur son projet.
	 *
	 * @return array{0: Task, 1: Project}
	 */
	public function requireTask(int $taskId, string $userId, string $minRole = PermissionService::ROLE_VIEWER): array {
		try {
			$task = $this->taskMapper->find($taskId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Tâche introuvable');
		}
		$project = $this->permissions->requireRole((int)$task->getProjectId(), $userId, $minRole);
		return [$task, $project];
	}

	/**
	 * Toutes les données de planification d'un projet.
	 */
	public function listForProject(int $projectId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		$tasks = $this->taskMapper->findByProject($projectId);
		$deps = $this->dependencyMapper->findBy('project_id', $projectId);
		$serialized = $this->serializeMany($tasks, $projectId);

		$dates = [];
		foreach ($tasks as $t) {
			if ($t->getStatus() !== 'cancelled') {
				$dates[(int)$t->getId()] = ['start' => $t->getStartDate(), 'end' => $t->getEndDate()];
			}
		}
		$cp = $this->scheduling->criticalPath($dates, array_map([$this, 'depToArray'], $deps));
		return [
			'tasks' => $serialized,
			'dependencies' => array_map(static fn (Dependency $d) => $d->jsonSerialize(), $deps),
			'critical' => $cp['critical'],
			'float' => (object)$cp['float'],
		];
	}

	private function depToArray(Dependency $d): array {
		return [
			'predecessorId' => (int)$d->getPredecessorId(),
			'successorId' => (int)$d->getSuccessorId(),
			'type' => (string)$d->getType(),
			'lagDays' => (int)$d->getLagDays(),
		];
	}

	/**
	 * @param Task[] $tasks
	 * @return array[]
	 */
	public function serializeMany(array $tasks, ?int $projectId = null): array {
		if ($tasks === []) {
			return [];
		}
		$ids = array_map(static fn (Task $t) => (int)$t->getId(), $tasks);
		$assignments = [];
		foreach ($this->assignmentMapper->findByIn('task_id', $ids) as $a) {
			$assignments[(int)$a->getTaskId()][] = $a;
		}
		$resources = [];
		$resIds = [];
		foreach ($assignments as $list) {
			foreach ($list as $a) {
				$resIds[] = (int)$a->getResourceId();
			}
		}
		foreach ($this->resourceMapper->findByIn('id', $resIds) as $r) {
			$resources[(int)$r->getId()] = $this->resources->serialize($r);
		}
		$labels = [];
		foreach ($this->taskLabelMapper->findByIn('task_id', $ids) as $tl) {
			$labels[(int)$tl->getTaskId()][] = (int)$tl->getLabelId();
		}
		$checklist = [];
		foreach ($this->checklistMapper->findByIn('task_id', $ids) as $c) {
			$tid = (int)$c->getTaskId();
			$checklist[$tid] ??= ['total' => 0, 'done' => 0];
			$checklist[$tid]['total']++;
			if ($c->getDone()) {
				$checklist[$tid]['done']++;
			}
		}
		$attachments = [];
		foreach ($this->attachmentMapper->findByIn('task_id', $ids) as $att) {
			$attachments[(int)$att->getTaskId()] = ($attachments[(int)$att->getTaskId()] ?? 0) + 1;
		}
		$spent = [];
		$projectIds = $projectId !== null ? [$projectId] : array_unique(array_map(static fn (Task $t) => (int)$t->getProjectId(), $tasks));
		foreach ($projectIds as $pid) {
			$spent += $this->timeEntryMapper->sumByTask((int)$pid);
		}
		$comments = $this->countComments($ids);

		$out = [];
		foreach ($tasks as $t) {
			$id = (int)$t->getId();
			$data = $t->jsonSerialize();
			$data['assignees'] = array_map(static fn (Assignment $a) => [
				'id' => (int)$a->getId(),
				'resourceId' => (int)$a->getResourceId(),
				'allocation' => (int)$a->getAllocation(),
				'resource' => $resources[(int)$a->getResourceId()] ?? null,
			], $assignments[$id] ?? []);
			$data['labels'] = $labels[$id] ?? [];
			$data['checklist'] = $checklist[$id] ?? ['total' => 0, 'done' => 0];
			$data['attachmentCount'] = $attachments[$id] ?? 0;
			$data['commentCount'] = $comments[$id] ?? 0;
			$data['spentHours'] = round($spent[$id] ?? 0.0, 2);
			$data['createdByDisplayName'] = $this->principals->getUserDisplayName($t->getCreatedBy());
			$out[] = $data;
		}
		return $out;
	}

	/**
	 * Nombre de commentaires par tâche (requête groupée sur la table des commentaires Nextcloud).
	 *
	 * @param int[] $ids
	 * @return array<int, int>
	 */
	private function countComments(array $ids): array {
		$out = [];
		try {
			foreach (array_chunk($ids, 1000) as $chunk) {
				$qb = $this->db->getQueryBuilder();
				$qb->select('object_id')
					->selectAlias($qb->func()->count('id'), 'cnt')
					->from('comments')
					->where($qb->expr()->eq('object_type', $qb->createNamedParameter(Application::COMMENT_OBJECT_TYPE)))
					->andWhere($qb->expr()->in('object_id', $qb->createNamedParameter(array_map('strval', $chunk), \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
					->andWhere($qb->expr()->eq('verb', $qb->createNamedParameter('comment')))
					->groupBy('object_id');
				$res = $qb->executeQuery();
				while ($row = $res->fetch()) {
					$out[(int)$row['object_id']] = (int)$row['cnt'];
				}
				$res->closeCursor();
			}
		} catch (\Throwable) {
		}
		return $out;
	}

	public function getDetail(int $taskId, string $userId): array {
		[$task] = $this->requireTask($taskId, $userId);
		$data = $this->serializeMany([$task])[0];
		$data['checklistItems'] = array_map(static fn (ChecklistItem $c) => $c->jsonSerialize(),
			$this->checklistMapper->findBy('task_id', $taskId, 'sort_order'));
		$data['predecessors'] = [];
		$data['successors'] = [];
		foreach ($this->dependencyMapper->findBy('project_id', (int)$task->getProjectId()) as $d) {
			if ((int)$d->getSuccessorId() === $taskId) {
				$data['predecessors'][] = $d->jsonSerialize();
			} elseif ((int)$d->getPredecessorId() === $taskId) {
				$data['successors'][] = $d->jsonSerialize();
			}
		}
		return $data;
	}

	public function create(int $projectId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$task = new Task();
		$task->setProjectId($projectId);
		$task->setType('task');
		$task->setStatus('todo');
		$task->setPriority(1);
		$task->setProgress(0);
		$task->setCreatedBy($userId);
		$now = $this->time->getTime();
		$task->setCreatedAt($now);
		$task->setUpdatedAt($now);
		$task->setSortOrder($this->taskMapper->maxSortOrder($projectId) + 10);
		if (!isset($input['title']) || trim((string)$input['title']) === '') {
			throw new ValidationException('Le titre de la tâche est obligatoire');
		}
		$this->applyInput($task, $input, $projectId);
		$task = $this->taskMapper->insert($task);

		if (isset($input['labels']) && is_array($input['labels'])) {
			$this->setLabels($task, $input['labels']);
		}
		if (isset($input['assignees']) && is_array($input['assignees'])) {
			$this->setAssignments($task, $project, $input['assignees'], $userId, false);
		}
		$this->rollup($projectId);
		$this->events->log($project, $task, $userId, 'task_created', ['type' => $task->getType()]);
		// Règles d'automatisation
		$rules = \OCP\Server::get(RuleService::class);
		$fresh = $this->taskMapper->find((int)$task->getId());
		$rules->onTaskEvent('task_created', $project, $fresh);
		if (!empty($input['labels']) && is_array($input['labels'])) {
			$rules->onTaskEvent('label_added', $project, $this->taskMapper->find((int)$task->getId()), ['labels' => array_map('intval', $input['labels'])]);
		}
		if (!empty($input['assignees']) && is_array($input['assignees'])) {
			$rules->onTaskEvent('assigned', $project, $this->taskMapper->find((int)$task->getId()));
		}
		return $this->getDetail((int)$task->getId(), $userId);
	}

	/**
	 * @return array{task: array, shifted: array<int, array{start:string,end:string}>}
	 */
	public function update(int $taskId, string $userId, array $input): array {
		[$task, $project] = $this->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
		$before = $task->jsonSerialize();
		ApprovalService::guard($task, $userId, $input);
		$changes = $this->applyInput($task, $input, (int)$project->getId());
		$shifted = [];

		if ($changes !== []) {
			$task->setUpdatedAt($this->time->getTime());
			$task = $this->taskMapper->update($task);
		}
		$addedLabels = [];
		if (array_key_exists('labels', $input) && is_array($input['labels'])) {
			$previous = $this->labelsOf([(int)$task->getId()])[(int)$task->getId()] ?? [];
			$this->setLabels($task, $input['labels']);
			$addedLabels = array_values(array_diff($this->labelsOf([(int)$task->getId()])[(int)$task->getId()] ?? [], $previous));
			$changes[] = 'labels';
		}
		$newlyAssigned = false;
		if (array_key_exists('assignees', $input) && is_array($input['assignees'])) {
			$newlyAssigned = $this->setAssignments($task, $project, $input['assignees'], $userId, true);
		}
		if (array_intersect($changes, ['startDate', 'endDate']) !== [] && ($input['autoSchedule'] ?? true)) {
			$shifted = $this->propagate((int)$project->getId(), [(int)$task->getId()]);
		}
		if (array_intersect($changes, ['startDate', 'endDate']) !== []) {
			// Tâches d'autres projets qui attendent celles-ci
			try {
				\OCP\Server::get(CrossDependencyService::class)->tasksMoved(array_merge([(int)$task->getId()], array_keys($shifted)), $userId);
			} catch (\Throwable $e) {
				\OCP\Server::get(\Psr\Log\LoggerInterface::class)->warning('Dépendances entre projets : ' . $e->getMessage());
			}
		}
		if (array_intersect($changes, ['startDate', 'endDate', 'progress', 'status', 'parentId']) !== []) {
			$this->rollup((int)$project->getId());
		}
		if ($task->getDeckCardId()) {
			\OCP\Server::get(DeckPushService::class)->push($project, $task, $changes);
		}
		if ($task->getTableRowId()) {
			\OCP\Server::get(TablesSyncService::class)->push($project, $task, $changes);
		}

		if (in_array('status', $changes, true)) {
			$this->events->log($project, $task, $userId, 'task_status', ['from' => $before['status'], 'to' => $task->getStatus()]);
			\OCP\Server::get(ApprovalService::class)->statusChanged($project, $task, (string)$before['status'], $userId);
			\OCP\Server::get(NoteSyncService::class)->taskStatusChanged($task, (string)$before['status']);
			\OCP\Server::get(RequestFollowupService::class)->statusChanged($project, $task, (string)$before['status'], $userId);
			if ($task->getStatus() === 'done') {
				$this->notifications->dismissForTask((int)$task->getId());
				// Tâche récurrente : l'occurrence suivante est créée à la clôture
				\OCP\Server::get(RecurrenceService::class)->completed($task, $userId);
				// Maintenance préventive : échéance suivante du plan
				\OCP\Server::get(EquipmentService::class)->taskCompleted($task);
			}
			$changes = array_diff($changes, ['status', 'progress', 'completedAt']);
		}
		if (array_intersect($changes, ['startDate', 'endDate']) !== []) {
			$this->events->log($project, $task, $userId, 'task_rescheduled', [
				'fromStart' => $before['startDate'], 'fromEnd' => $before['endDate'],
				'toStart' => $task->getStartDate(), 'toEnd' => $task->getEndDate(),
				'shifted' => count($shifted),
			]);
			$changes = array_diff($changes, ['startDate', 'endDate']);
		}
		$changes = array_values(array_diff($changes, ['sortOrder']));
		if ($changes !== []) {
			$this->events->log($project, $task, $userId, 'task_updated', ['fields' => $changes], !($changes === ['progress']));
		}
		if (in_array('priority', $changes, true) && $task->getSlaContractId()) {
			\OCP\Server::get(ContractService::class)->priorityChanged($this->taskMapper->find((int)$task->getId()));
		}
		// Règles d'automatisation
		$rules = \OCP\Server::get(RuleService::class);
		if ($task->getStatus() !== $before['status']) {
			$rules->onTaskEvent('status_changed', $project, $this->taskMapper->find((int)$task->getId()), ['status' => (string)$task->getStatus()]);
		}
		if ($addedLabels !== []) {
			$rules->onTaskEvent('label_added', $project, $this->taskMapper->find((int)$task->getId()), ['labels' => $addedLabels]);
		}
		if ($newlyAssigned) {
			$rules->onTaskEvent('assigned', $project, $this->taskMapper->find((int)$task->getId()));
		}
		return ['task' => $this->getDetail((int)$task->getId(), $userId), 'shifted' => $shifted];
	}

	/**
	 * @return string[] champs modifiés
	 */
	private function applyInput(Task $task, array $input, int $projectId): array {
		$changes = [];
		$set = function (string $field, $value) use ($task, &$changes): void {
			if ($task->{'get' . ucfirst($field)}() !== $value) {
				$task->{'set' . ucfirst($field)}($value);
				$changes[] = $field;
			}
		};
		if (array_key_exists('title', $input)) {
			$title = trim((string)$input['title']);
			if ($title === '') {
				throw new ValidationException('Le titre de la tâche est obligatoire');
			}
			$set('title', mb_substr($title, 0, 255));
		}
		if (array_key_exists('description', $input)) {
			$set('description', $input['description'] === null ? null : (string)$input['description']);
		}
		if (array_key_exists('type', $input)) {
			if (!in_array($input['type'], self::TYPES, true)) {
				throw new ValidationException('Type de tâche invalide');
			}
			$set('type', $input['type']);
		}
		if (array_key_exists('status', $input)) {
			if (!in_array($input['status'], self::STATUSES, true)) {
				throw new ValidationException('Statut invalide');
			}
			$set('status', $input['status']);
			if ($input['status'] === 'done') {
				if (!$task->getCompletedAt()) {
					$task->setCompletedAt($this->time->getTime());
				}
				$set('progress', 100);
			} else {
				$task->setCompletedAt(null);
				if ($input['status'] === 'todo' && !array_key_exists('progress', $input) && (int)$task->getProgress() === 100) {
					$set('progress', 0);
				}
			}
		}
		if (array_key_exists('priority', $input)) {
			$set('priority', max(0, min(3, (int)$input['priority'])));
		}
		if (array_key_exists('progress', $input) && ($input['status'] ?? null) !== 'done') {
			$progress = max(0, min(100, (int)$input['progress']));
			$set('progress', $progress);
			if ($progress === 100 && $task->getStatus() !== 'done' && !array_key_exists('status', $input)) {
				$set('status', 'done');
				$task->setCompletedAt($this->time->getTime());
			} elseif ($progress > 0 && $progress < 100 && $task->getStatus() === 'todo' && !array_key_exists('status', $input)) {
				$set('status', 'in_progress');
			}
		}
		foreach (['startDate', 'endDate'] as $field) {
			if (array_key_exists($field, $input)) {
				$v = $input[$field] ?: null;
				if ($v !== null && !SchedulingService::isValidDate($v)) {
					throw new ValidationException('Date invalide');
				}
				$set($field, $v);
			}
		}
		if ($task->getType() === 'milestone') {
			$d = $task->getEndDate() ?: $task->getStartDate();
			if ($d !== null) {
				if ($task->getStartDate() !== $d) {
					$task->setStartDate($d);
					$changes[] = 'startDate';
				}
				if ($task->getEndDate() !== $d) {
					$task->setEndDate($d);
					$changes[] = 'endDate';
				}
			}
		}
		if ($task->getStartDate() && $task->getEndDate() && $task->getEndDate() < $task->getStartDate()) {
			throw new ValidationException('La date de fin doit être postérieure à la date de début');
		}
		if (array_key_exists('estimatedHours', $input)) {
			$v = $input['estimatedHours'] === null || $input['estimatedHours'] === '' ? null : max(0.0, (float)$input['estimatedHours']);
			$set('estimatedHours', $v);
		}
		if (array_key_exists('budget', $input)) {
			$v = $input['budget'] === null || $input['budget'] === '' ? null : max(0.0, round((float)$input['budget'], 2));
			$set('budget', $v);
		}
		if (array_key_exists('clientApproval', $input)) {
			$set('clientApproval', (bool)$input['clientApproval']);
		}
		if (array_key_exists('requesterEmail', $input)) {
			$email = trim((string)$input['requesterEmail']);
			$set('requesterEmail', $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 255) : null);
		}
		if (array_key_exists('requesterName', $input)) {
			$set('requesterName', trim((string)$input['requesterName']) !== '' ? mb_substr(trim((string)$input['requesterName']), 0, 255) : null);
		}
		if (array_key_exists('approver', $input)) {
			$approver = $input['approver'] ? (string)$input['approver'] : null;
			if ($approver !== null && $this->permissions->getRole($this->projectMapper->find($projectId), $approver) === null) {
				throw new ValidationException('Le validateur doit faire partie de l\'équipe du projet');
			}
			if ($approver !== $task->getApprover()) {
				$set('approver', $approver);
				$task->setApprovalStatus(null);
				$task->setApprovalComment(null);
			}
		}
		if (array_key_exists('recurrence', $input)) {
			$r = $input['recurrence'] ?: null;
			if ($r !== null && !in_array($r, RecurrenceService::FREQUENCIES, true)) {
				throw new ValidationException('Répétition invalide');
			}
			$set('recurrence', $r);
			if ($r === null) {
				$set('recurrenceInterval', null);
				$set('recurrenceEnd', null);
			} elseif (!array_key_exists('recurrenceInterval', $input) && !$task->getRecurrenceInterval()) {
				$set('recurrenceInterval', 1);
			}
		}
		if (array_key_exists('recurrenceInterval', $input) && $task->getRecurrence()) {
			$set('recurrenceInterval', max(1, min(365, (int)$input['recurrenceInterval'])));
		}
		if (array_key_exists('recurrenceEnd', $input) && $task->getRecurrence()) {
			$d = $input['recurrenceEnd'] ? substr((string)$input['recurrenceEnd'], 0, 10) : null;
			if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
				throw new ValidationException('Date de fin de répétition invalide');
			}
			$set('recurrenceEnd', $d);
		}
		if (array_key_exists('color', $input)) {
			$v = $input['color'] && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$input['color']) ? (string)$input['color'] : null;
			$set('color', $v);
		}
		if (array_key_exists('sortOrder', $input)) {
			$set('sortOrder', (int)$input['sortOrder']);
		}
		if (array_key_exists('equipmentId', $input)) {
			$eid = $input['equipmentId'] ? (int)$input['equipmentId'] : null;
			if ($eid !== null) {
				try {
					\OCP\Server::get(\OCA\GestionProjets\Db\EquipmentMapper::class)->find($eid);
				} catch (DoesNotExistException) {
					throw new ValidationException('Équipement introuvable');
				}
			}
			$set('equipmentId', $eid);
		}
		if (array_key_exists('parentId', $input)) {
			$parentId = $input['parentId'] ? (int)$input['parentId'] : null;
			if ($parentId !== null) {
				$this->assertValidParent($task, $parentId, $projectId);
			}
			$set('parentId', $parentId);
		}
		return array_values(array_unique($changes));
	}

	private function assertValidParent(Task $task, int $parentId, int $projectId): void {
		try {
			$parent = $this->taskMapper->find($parentId);
		} catch (DoesNotExistException) {
			throw new ValidationException('Tâche parente introuvable');
		}
		if ((int)$parent->getProjectId() !== $projectId) {
			throw new ValidationException('La tâche parente doit appartenir au même projet');
		}
		if ($task->getId() === null) {
			return;
		}
		// Empêche les boucles dans la hiérarchie
		$cursor = $parent;
		$guard = 0;
		while ($cursor !== null && $guard++ < 100) {
			if ((int)$cursor->getId() === (int)$task->getId()) {
				throw new ValidationException('Une tâche ne peut pas être sa propre sous-tâche');
			}
			$cursor = $cursor->getParentId() ? $this->taskMapper->find((int)$cursor->getParentId()) : null;
		}
	}

	/**
	 * Recalcule les dates et l'avancement des tâches parentes à partir de leurs enfants.
	 */
	public function rollup(int $projectId): void {
		$tasks = [];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$children = [];
		foreach ($tasks as $t) {
			if ($t->getParentId() && isset($tasks[(int)$t->getParentId()])) {
				$children[(int)$t->getParentId()][] = (int)$t->getId();
			}
		}
		$computed = [];
		$compute = function (int $id, int $depth = 0) use (&$compute, &$computed, $tasks, $children): array {
			if (isset($computed[$id]) || $depth > 50) {
				return $computed[$id] ?? ['start' => null, 'end' => null, 'progress' => 0, 'weight' => 1, 'statuses' => []];
			}
			$t = $tasks[$id];
			if (!isset($children[$id])) {
				$w = 1.0;
				if ($t->getStartDate() && $t->getEndDate()) {
					$w = (float)max(1, SchedulingService::toDay($t->getEndDate()) - SchedulingService::toDay($t->getStartDate()) + 1);
				}
				if ($t->getEstimatedHours()) {
					$w = max(0.1, (float)$t->getEstimatedHours());
				}
				$p = $t->getStatus() === 'done' ? 100 : (int)$t->getProgress();
				if ($t->getStatus() === 'cancelled') {
					$w = 0.0;
				}
				return $computed[$id] = ['start' => $t->getStartDate(), 'end' => $t->getEndDate(), 'progress' => $p, 'weight' => $w,
					'statuses' => [(string)$t->getStatus()]];
			}
			$start = null;
			$end = null;
			$sum = 0.0;
			$weights = 0.0;
			$statuses = [];
			foreach ($children[$id] as $cid) {
				$c = $compute($cid, $depth + 1);
				$statuses = array_merge($statuses, $c['statuses']);
				if ($c['start'] !== null && ($start === null || $c['start'] < $start)) {
					$start = $c['start'];
				}
				if ($c['end'] !== null && ($end === null || $c['end'] > $end)) {
					$end = $c['end'];
				}
				$sum += $c['progress'] * $c['weight'];
				$weights += $c['weight'];
			}
			return $computed[$id] = [
				'start' => $start ?? $t->getStartDate(),
				'end' => $end ?? $t->getEndDate(),
				'progress' => $weights > 0 ? (int)round($sum / $weights) : (int)$t->getProgress(),
				'weight' => max(1.0, $weights),
				'statuses' => $statuses,
			];
		};
		foreach (array_keys($children) as $pid) {
			$c = $compute($pid);
			$t = $tasks[$pid];
			$dirty = false;
			if ($c['start'] !== $t->getStartDate()) {
				$t->setStartDate($c['start']);
				$dirty = true;
			}
			if ($c['end'] !== $t->getEndDate()) {
				$t->setEndDate($c['end']);
				$dirty = true;
			}
			if ($c['progress'] !== (int)$t->getProgress()) {
				$t->setProgress($c['progress']);
				$dirty = true;
			}
			$status = self::rollupStatus($c['statuses']);
			if ($status !== null && $status !== $t->getStatus()) {
				$t->setStatus($status);
				$t->setCompletedAt($status === 'done' ? $this->time->getTime() : null);
				$dirty = true;
			}
			if ($dirty) {
				$this->taskMapper->update($t);
			}
		}
	}

	/**
	 * Statut d'une tâche parente déduit des statuts de ses sous-tâches « feuilles ».
	 *
	 * @param string[] $statuses
	 */
	public static function rollupStatus(array $statuses): ?string {
		$active = array_values(array_filter($statuses, static fn ($s) => $s !== 'cancelled'));
		if ($active === []) {
			return $statuses === [] ? null : 'cancelled';
		}
		$counts = array_count_values($active);
		if (($counts['done'] ?? 0) === count($active)) {
			return 'done';
		}
		if (($counts['todo'] ?? 0) === count($active)) {
			return 'todo';
		}
		if (($counts['blocked'] ?? 0) > 0 && ($counts['in_progress'] ?? 0) === 0 && ($counts['review'] ?? 0) === 0) {
			return 'blocked';
		}
		if (($counts['review'] ?? 0) > 0 && ($counts['in_progress'] ?? 0) === 0 && ($counts['todo'] ?? 0) === 0) {
			return 'review';
		}
		return 'in_progress';
	}

	/**
	 * Applique la propagation des dépendances à partir des tâches modifiées.
	 *
	 * @param int[] $changedIds
	 * @return array<int, array{start:string,end:string}>
	 */
	public function propagate(int $projectId, array $changedIds): array {
		$tasks = [];
		$entities = [];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$tasks[(int)$t->getId()] = ['start' => $t->getStartDate(), 'end' => $t->getEndDate()];
			$entities[(int)$t->getId()] = $t;
		}
		$deps = array_map([$this, 'depToArray'], $this->dependencyMapper->findBy('project_id', $projectId));
		$shifted = $this->scheduling->propagate($tasks, $deps, $changedIds);
		foreach ($shifted as $id => $dates) {
			$t = $entities[$id];
			$t->setStartDate($dates['start']);
			$t->setEndDate($dates['end']);
			$t->setUpdatedAt($this->time->getTime());
			$this->taskMapper->update($t);
		}
		return $shifted;
	}

	public function delete(int $taskId, string $userId): void {
		[$task, $project] = $this->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
		$all = $this->taskMapper->findByProject((int)$project->getId());
		$toDelete = [(int)$task->getId()];
		$changed = true;
		while ($changed) {
			$changed = false;
			foreach ($all as $t) {
				if ($t->getParentId() && in_array((int)$t->getParentId(), $toDelete, true) && !in_array((int)$t->getId(), $toDelete, true)) {
					$toDelete[] = (int)$t->getId();
					$changed = true;
				}
			}
		}
		$this->db->beginTransaction();
		try {
			$this->assignmentMapper->deleteByIn('task_id', $toDelete);
			$this->taskLabelMapper->deleteByIn('task_id', $toDelete);
			$this->checklistMapper->deleteByIn('task_id', $toDelete);
			$this->attachmentMapper->deleteByIn('task_id', $toDelete);
			$this->timeEntryMapper->deleteByIn('task_id', $toDelete);
			$this->dependencyMapper->deleteByIn('predecessor_id', $toDelete);
			$this->dependencyMapper->deleteByIn('successor_id', $toDelete);
			$this->taskMapper->deleteByIn('id', $toDelete);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		foreach ($toDelete as $id) {
			try {
				$this->commentsManager->deleteCommentsAtObject(Application::COMMENT_OBJECT_TYPE, (string)$id);
			} catch (\Throwable) {
			}
			$this->notifications->dismissForTask($id);
		}
		$this->rollup((int)$project->getId());
		$this->events->log($project, null, $userId, 'task_deleted', ['taskTitle' => $task->getTitle(), 'count' => count($toDelete)]);
	}

	/**
	 * Réordonne / déplace des tâches (glisser-déposer Kanban, liste).
	 *
	 * @param array<array{id:int, sortOrder?:int, status?:string, parentId?:?int}> $items
	 */
	public function reorder(int $projectId, string $userId, array $items): void {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$tasks = [];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$rollup = false;
		foreach ($items as $item) {
			$id = (int)($item['id'] ?? 0);
			if (!isset($tasks[$id])) {
				continue;
			}
			$t = $tasks[$id];
			$oldStatus = $t->getStatus();
			$changes = $this->applyInput($t, array_intersect_key($item, array_flip(['sortOrder', 'status', 'parentId'])), $projectId);
			if ($changes !== []) {
				$t->setUpdatedAt($this->time->getTime());
				$this->taskMapper->update($t);
				if (in_array('status', $changes, true)) {
					$this->events->log($project, $t, $userId, 'task_status', ['from' => $oldStatus, 'to' => $t->getStatus()]);
					if ($t->getStatus() === 'done') {
						\OCP\Server::get(RecurrenceService::class)->completed($t, $userId);
						\OCP\Server::get(EquipmentService::class)->taskCompleted($t);
					}
					\OCP\Server::get(RuleService::class)->onTaskEvent('status_changed', $project, $t, ['status' => (string)$t->getStatus()]);
					$rollup = true;
				}
				$rollup = $rollup || in_array('parentId', $changes, true);
			}
		}
		if ($rollup) {
			$this->rollup($projectId);
		}
	}

	/**
	 * Tâches affectées à l'utilisateur dans tous ses projets.
	 */
	public function mine(string $userId, bool $includeDone = false): array {
		$resource = $this->resourceMapper->findByUser($userId);
		if ($resource === null) {
			return [];
		}
		$accessible = array_flip($this->permissions->accessibleProjectIds($userId));
		$taskIds = array_map(static fn ($a) => (int)$a->getTaskId(), $this->assignmentMapper->findBy('resource_id', (int)$resource->getId()));
		$tasks = array_filter($this->taskMapper->findByIds($taskIds), static fn (Task $t) =>
			isset($accessible[(int)$t->getProjectId()]) && ($includeDone || !in_array($t->getStatus(), ['done', 'cancelled'], true)));
		usort($tasks, static fn (Task $a, Task $b) => [$a->getEndDate() ?? '9999', -(int)$a->getPriority()] <=> [$b->getEndDate() ?? '9999', -(int)$b->getPriority()]);
		$projects = [];
		foreach ($this->projectMapper->findByIds(array_map(static fn (Task $t) => (int)$t->getProjectId(), $tasks)) as $p) {
			$projects[(int)$p->getId()] = $p;
		}
		$out = [];
		foreach ($this->serializeMany(array_values($tasks)) as $data) {
			$p = $projects[$data['projectId']] ?? null;
			$data['projectName'] = $p?->getName();
			$data['projectColor'] = $p?->getColor();
			$out[] = $data;
		}
		return $out;
	}

	/**
	 * @param int[] $labelIds
	 */
	private function setLabels(Task $task, array $labelIds): void {
		$valid = [];
		foreach ($this->labelMapper->findBy('project_id', (int)$task->getProjectId()) as $l) {
			$valid[(int)$l->getId()] = true;
		}
		$this->taskLabelMapper->deleteBy('task_id', (int)$task->getId());
		foreach (array_unique(array_map('intval', $labelIds)) as $lid) {
			if (!isset($valid[$lid])) {
				continue;
			}
			$tl = new TaskLabel();
			$tl->setTaskId((int)$task->getId());
			$tl->setLabelId($lid);
			$this->taskLabelMapper->insert($tl);
		}
	}

	/**
	 * Définit les affectations de ressources d'une tâche.
	 *
	 * Chaque élément : {resourceId?: int, userId?: string, allocation?: int}
	 */
	/** @return bool au moins une nouvelle personne ou ressource affectée */
	private function setAssignments(Task $task, Project $project, array $items, string $actor, bool $log): bool {
		$existing = [];
		foreach ($this->assignmentMapper->findBy('task_id', (int)$task->getId()) as $a) {
			$existing[(int)$a->getResourceId()] = $a;
		}
		$wanted = [];
		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			if (!empty($item['userId'])) {
				$rid = (int)$this->resources->ensureUserResource((string)$item['userId'], $actor)->getId();
			} else {
				$rid = (int)($item['resourceId'] ?? 0);
				$this->resources->get($rid);
			}
			$wanted[$rid] = max(0, min(200, (int)($item['allocation'] ?? 100)));
		}
		$newUsers = [];
		$added = false;
		foreach ($wanted as $rid => $alloc) {
			if (isset($existing[$rid])) {
				if ((int)$existing[$rid]->getAllocation() !== $alloc) {
					$existing[$rid]->setAllocation($alloc);
					$this->assignmentMapper->update($existing[$rid]);
				}
				continue;
			}
			$added = true;
			$a = new Assignment();
			$a->setTaskId((int)$task->getId());
			$a->setResourceId($rid);
			$a->setAllocation($alloc);
			$this->assignmentMapper->insert($a);
			$res = $this->resources->get($rid);
			if ($res->getUserId()) {
				$newUsers[] = (string)$res->getUserId();
			}
			if ($log) {
				$this->events->log($project, $task, $actor, 'task_assigned', [
					'resourceName' => $this->resources->serialize($res)['displayName'],
				]);
			}
		}
		foreach ($existing as $rid => $a) {
			if (!isset($wanted[$rid])) {
				$this->assignmentMapper->delete($a);
			}
		}
		if ($newUsers !== []) {
			$this->notifications->notify($newUsers, 'task_assigned', $project, $task, $actor);
		}
		return $added;
	}

	/**
	 * Crée une tâche à partir d'une réponse à un formulaire (canal autorisé par le gestionnaire du projet,
	 * sans contrôle du rôle de la personne qui a répondu).
	 */
	public function createFromSubmission(Project $project, string $submitter, array $input, string $formTitle, ?int $submissionId = null): Task {
		$projectId = (int)$project->getId();
		$known = $submitter !== '' && $this->principals->userExists($submitter);
		$author = $known ? $submitter : (string)$project->getOwnerId();
		$task = new Task();
		$task->setProjectId($projectId);
		$task->setType('task');
		$task->setStatus('todo');
		$task->setPriority(1);
		$task->setProgress(0);
		$task->setCreatedBy($author);
		// Auteur de la demande, prévenu de son traitement : son compte, sinon l'adresse indiquée dans le formulaire
		$task->setRequester($known ? $submitter : (!empty($input['requesterEmail']) ? 'mailto:' . $input['requesterEmail'] : null));
		$task->setFormSubmissionId($submissionId);
		$now = $this->time->getTime();
		$task->setCreatedAt($now);
		$task->setUpdatedAt($now);
		$task->setSortOrder($this->taskMapper->maxSortOrder($projectId) + 10);
		if (!empty($input['endDate'])) {
			$input['startDate'] = $this->time->getDateTime()->format('Y-m-d') <= $input['endDate']
				? $this->time->getDateTime()->format('Y-m-d')
				: $input['endDate'];
		}
		$this->applyInput($task, array_intersect_key($input, array_flip(['title', 'description', 'priority', 'startDate', 'endDate'])), $projectId);
		$task = $this->taskMapper->insert($task);
		$this->events->log($project, $task, $author, 'form_submission', ['formTitle' => $formTitle]);
		$managers = [];
		foreach ($this->memberMapper->findByProject($projectId) as $m) {
			if ($m->getRole() === PermissionService::ROLE_MANAGER) {
				$managers[] = $m;
			}
		}
		$this->notifications->notify($this->principals->expandMembers($managers), 'form_submission', $project, $task, $author,
			['formTitle' => $formTitle]);
		return $task;
	}

	// --- Import et liaison Deck ---------------------------------------------

	/**
	 * Import en masse de tâches (ex. depuis un tableau Deck).
	 *
	 * Chaque élément : {key, title, description?, status?, priority?, startDate?, endDate?, parentKey?,
	 *                   labels?: [{name, color}], assignees?: string[] (uid), deckCardId?, type?}
	 *
	 * @return array{created: int, ids: object}
	 */
	public function import(int $projectId, string $userId, array $items, string $source = 'deck'): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		if (count($items) > 2000) {
			throw new ValidationException('Trop de tâches à importer (2000 maximum)');
		}
		$labels = [];
		foreach ($this->labelMapper->findBy('project_id', $projectId) as $l) {
			$labels[mb_strtolower((string)$l->getName())] = (int)$l->getId();
		}
		$keyToId = [];
		$created = 0;
		$order = $this->taskMapper->maxSortOrder($projectId);
		$this->db->beginTransaction();
		try {
			// Deux passes : les parents doivent exister avant leurs enfants
			$pending = array_values(array_filter($items, 'is_array'));
			for ($pass = 0; $pass < 20 && $pending !== []; $pass++) {
				$next = [];
				foreach ($pending as $item) {
					$parentKey = $item['parentKey'] ?? null;
					if ($parentKey !== null && $parentKey !== '' && !isset($keyToId[(string)$parentKey])
						&& $this->keyExists($items, (string)$parentKey)) {
						$next[] = $item;
						continue;
					}
					$task = new Task();
					$task->setProjectId($projectId);
					$task->setType('task');
					$task->setStatus('todo');
					$task->setPriority(1);
					$task->setProgress(0);
					$task->setCreatedBy($userId);
					$now = $this->time->getTime();
					$task->setCreatedAt($now);
					$task->setUpdatedAt($now);
					$task->setSortOrder($order += 10);
					$input = array_intersect_key($item, array_flip(['title', 'description', 'status', 'priority', 'startDate', 'endDate', 'type', 'estimatedHours']));
					if (($input['title'] ?? '') === '' || !is_string($input['title'])) {
						continue;
					}
					if (isset($input['startDate'], $input['endDate']) && $input['endDate'] < $input['startDate']) {
						$input['startDate'] = $input['endDate'];
					}
					$this->applyInput($task, $input, $projectId);
					if ($parentKey !== null && isset($keyToId[(string)$parentKey])) {
						$task->setParentId($keyToId[(string)$parentKey]);
					}
					if (!empty($item['deckCardId'])) {
						$task->setDeckCardId((int)$item['deckCardId']);
					}
					$task = $this->taskMapper->insert($task);
					$created++;
					if (isset($item['key'])) {
						$keyToId[(string)$item['key']] = (int)$task->getId();
					}
					$labelIds = [];
					foreach ((array)($item['labels'] ?? []) as $label) {
						$name = trim((string)(is_array($label) ? ($label['name'] ?? '') : $label));
						if ($name === '') {
							continue;
						}
						$k = mb_strtolower($name);
						if (!isset($labels[$k])) {
							$l = new \OCA\GestionProjets\Db\Label();
							$l->setProjectId($projectId);
							$l->setName(mb_substr($name, 0, 100));
							$color = is_array($label) ? (string)($label['color'] ?? '') : '';
							$color = ltrim($color, '#');
							$l->setColor(preg_match('/^[0-9a-fA-F]{6}$/', $color) ? '#' . $color : '#888888');
							$labels[$k] = (int)$this->labelMapper->insert($l)->getId();
						}
						$labelIds[] = $labels[$k];
					}
					if ($labelIds !== []) {
						$this->setLabels($task, $labelIds);
					}
					$assignees = [];
					foreach ((array)($item['assignees'] ?? []) as $uid) {
						if (is_string($uid) && $this->principals->userExists($uid)) {
							$assignees[] = ['userId' => $uid, 'allocation' => 100];
						}
					}
					if ($assignees !== []) {
						$this->setAssignments($task, $project, $assignees, $userId, false);
					}
				}
				$pending = $next;
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		$this->rollup($projectId);
		$this->events->log($project, null, $userId, 'tasks_imported', ['count' => $created, 'source' => $source]);
		return ['created' => $created, 'ids' => (object)$keyToId];
	}

	/** Opérations possibles d'une modification groupée */
	public const BULK_ACTIONS = ['status', 'priority', 'assign', 'unassign', 'setAssignees', 'addLabels', 'removeLabels', 'shift', 'move', 'delete'];

	/**
	 * Modification groupée de plusieurs tâches d'un projet. Chaque tâche passe par update() / delete() : droits,
	 * validation, historique, notifications et synchronisations sont les mêmes qu'une modification unitaire.
	 * Une tâche refusée (validation en attente, parent invalide…) n'empêche pas les autres.
	 *
	 * @param int[] $taskIds
	 * @return array{updated: int, errors: list<array{id: int, title: string, error: string}>}
	 */
	public function bulk(int $projectId, string $userId, array $taskIds, string $action, array $value = []): array {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		if (!in_array($action, self::BULK_ACTIONS, true)) {
			throw new ValidationException('Action groupée inconnue');
		}
		$tasks = [];
		$parents = [];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$tasks[(int)$t->getId()] = $t;
			if ($t->getParentId()) {
				$parents[(int)$t->getParentId()] = true;
			}
		}
		$ids = array_values(array_unique(array_filter(array_map('intval', $taskIds), fn ($id) => isset($tasks[$id]))));
		if ($ids === []) {
			throw new ValidationException('Aucune tâche sélectionnée');
		}
		if ($action === 'move') {
			$target = isset($value['parentId']) && $value['parentId'] ? (int)$value['parentId'] : null;
			if ($target !== null && (!isset($tasks[$target]) || $tasks[$target]->getType() === 'milestone')) {
				throw new ValidationException('Tâche parente invalide');
			}
		}
		$people = [];
		if (in_array($action, ['assign', 'unassign', 'setAssignees'], true)) {
			foreach ((array)($value['assignees'] ?? []) as $item) {
				if (!is_array($item)) {
					continue;
				}
				$rid = !empty($item['userId'])
					? (int)$this->resources->ensureUserResource((string)$item['userId'], $userId)->getId()
					: (int)($item['resourceId'] ?? 0);
				if ($rid > 0) {
					$people[$rid] = max(0, min(200, (int)($item['allocation'] ?? 100)));
				}
			}
		}
		$labelIds = array_values(array_unique(array_map('intval', (array)($value['labels'] ?? []))));
		$labels = in_array($action, ['addLabels', 'removeLabels'], true) ? $this->labelsOf($ids) : [];

		$updated = 0;
		$errors = [];
		$deleted = [];
		foreach ($ids as $id) {
			if (isset($deleted[$id])) {
				continue;
			}
			$task = $tasks[$id];
			try {
				if ($action === 'delete') {
					$before = array_keys($this->descendantsOf($tasks, $id));
					$this->delete($id, $userId);
					foreach ($before as $d) {
						$deleted[$d] = true;
					}
					$updated++;
					continue;
				}
				$input = match ($action) {
					'status' => ['status' => (string)($value['status'] ?? '')],
					'priority' => ['priority' => (int)($value['priority'] ?? 1)],
					'assign', 'unassign', 'setAssignees' => ['assignees' => $this->bulkAssignees($id, $action, $people)],
					'addLabels' => ['labels' => array_values(array_unique(array_merge($labels[$id] ?? [], $labelIds)))],
					'removeLabels' => ['labels' => array_values(array_diff($labels[$id] ?? [], $labelIds))],
					'shift' => $this->bulkShift($task, (int)($value['days'] ?? 0), isset($parents[$id])),
					'move' => ['parentId' => $value['parentId'] ?? null],
				};
				if ($action === 'status' && isset($parents[$id])) {
					continue; // statut des phases calculé à partir des sous-tâches
				}
				if ($action === 'move' && ((int)($value['parentId'] ?? 0) === $id || isset($this->descendantsOf($tasks, $id)[(int)($value['parentId'] ?? 0)]))) {
					throw new ValidationException('Une tâche ne peut pas être déplacée sous elle-même');
				}
				if ($input === []) {
					continue;
				}
				$this->update($id, $userId, $input);
				$updated++;
			} catch (\Throwable $e) {
				$errors[] = ['id' => $id, 'title' => (string)$task->getTitle(), 'error' => $e->getMessage()];
			}
		}
		return ['updated' => $updated, 'errors' => $errors];
	}

	/**
	 * La tâche et tous ses descendants.
	 *
	 * @param array<int, Task> $tasks
	 * @return array<int, true>
	 */
	private function descendantsOf(array $tasks, int $id): array {
		$ids = [$id => true];
		$changed = true;
		while ($changed) {
			$changed = false;
			foreach ($tasks as $t) {
				$tid = (int)$t->getId();
				if ($t->getParentId() && isset($ids[(int)$t->getParentId()]) && !isset($ids[$tid])) {
					$ids[$tid] = true;
					$changed = true;
				}
			}
		}
		return $ids;
	}

	/**
	 * @param array<int, int> $people ressource → allocation
	 * @return list<array{resourceId: int, allocation: int}>
	 */
	private function bulkAssignees(int $taskId, string $action, array $people): array {
		$current = [];
		foreach ($this->assignmentMapper->findBy('task_id', $taskId) as $a) {
			$current[(int)$a->getResourceId()] = (int)$a->getAllocation();
		}
		$result = match ($action) {
			'assign' => $current + $people,
			'unassign' => array_diff_key($current, $people),
			default => $people,
		};
		$list = [];
		foreach ($result as $rid => $alloc) {
			$list[] = ['resourceId' => (int)$rid, 'allocation' => (int)$alloc];
		}
		return $list;
	}

	/** Décalage des dates d'une tâche (les phases suivent leurs sous-tâches et ne sont pas décalées directement) */
	private function bulkShift(Task $task, int $days, bool $isParent): array {
		if ($days === 0 || $isParent) {
			return [];
		}
		$input = [];
		foreach (['startDate' => $task->getStartDate(), 'endDate' => $task->getEndDate()] as $field => $date) {
			if ($date) {
				$input[$field] = (new \DateTimeImmutable(substr((string)$date, 0, 10)))->modify(($days > 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
			}
		}
		return $input;
	}

	/**
	 * Étiquettes de plusieurs tâches.
	 *
	 * @param int[] $taskIds
	 * @return array<int, list<int>> tâche → identifiants d'étiquettes
	 */
	public function labelsOf(array $taskIds): array {
		$labels = [];
		foreach ($taskIds === [] ? [] : $this->taskLabelMapper->findByIn('task_id', $taskIds) as $tl) {
			$labels[(int)$tl->getTaskId()][] = (int)$tl->getLabelId();
		}
		return $labels;
	}

	private function keyExists(array $items, string $key): bool {
		foreach ($items as $i) {
			if (is_array($i) && isset($i['key']) && (string)$i['key'] === $key) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Enregistre la correspondance tâche → ligne de la table de suivi (application Tables).
	 *
	 * @param array<int|string, int|null> $rows taskId => rowId
	 */
	public function setTableRows(int $projectId, string $userId, array $rows): void {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$key = (string)$t->getId();
			if (array_key_exists($key, $rows)) {
				$t->setTableRowId($rows[$key] ? (int)$rows[$key] : null);
				$this->taskMapper->update($t);
			}
		}
	}

	/**
	 * Enregistre la correspondance tâche → carte Deck.
	 *
	 * @param array<int|string, int|null> $cards taskId => cardId
	 */
	public function setDeckCards(int $projectId, string $userId, array $cards): void {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$key = (string)$t->getId();
			if (array_key_exists($key, $cards)) {
				$t->setDeckCardId($cards[$key] ? (int)$cards[$key] : null);
				$this->taskMapper->update($t);
			}
		}
	}

	// --- Dépendances --------------------------------------------------------

	public function addDependency(int $projectId, string $userId, int $predecessorId, int $successorId, string $type, int $lag): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		if (!in_array($type, SchedulingService::TYPES, true)) {
			throw new ValidationException('Type de dépendance invalide');
		}
		$ids = [];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			$ids[(int)$t->getId()] = $t;
		}
		if (!isset($ids[$predecessorId], $ids[$successorId])) {
			throw new ValidationException('Les deux tâches doivent appartenir au projet');
		}
		$deps = $this->dependencyMapper->findBy('project_id', $projectId);
		foreach ($deps as $d) {
			if ((int)$d->getPredecessorId() === $predecessorId && (int)$d->getSuccessorId() === $successorId) {
				throw new ValidationException('Cette dépendance existe déjà');
			}
		}
		if ($this->scheduling->wouldCreateCycle(array_map([$this, 'depToArray'], $deps), $predecessorId, $successorId)) {
			throw new ValidationException('Cette dépendance créerait une boucle');
		}
		$dep = new Dependency();
		$dep->setProjectId($projectId);
		$dep->setPredecessorId($predecessorId);
		$dep->setSuccessorId($successorId);
		$dep->setType($type);
		$dep->setLagDays(max(-365, min(365, $lag)));
		$dep = $this->dependencyMapper->insert($dep);
		$shifted = $this->propagate($projectId, [$predecessorId]);
		if ($shifted !== []) {
			$this->rollup($projectId);
		}
		$this->events->log($project, $ids[$successorId], $userId, 'dependency_added', [
			'predecessorTitle' => $ids[$predecessorId]->getTitle(), 'type' => $type,
		], false);
		return ['dependency' => $dep->jsonSerialize(), 'shifted' => $shifted];
	}

	public function updateDependency(int $depId, string $userId, array $input): array {
		$dep = $this->getDependency($depId);
		$projectId = (int)$dep->getProjectId();
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		if (isset($input['type']) && in_array($input['type'], SchedulingService::TYPES, true)) {
			$dep->setType($input['type']);
		}
		if (isset($input['lagDays'])) {
			$dep->setLagDays(max(-365, min(365, (int)$input['lagDays'])));
		}
		$dep = $this->dependencyMapper->update($dep);
		$shifted = $this->propagate($projectId, [(int)$dep->getPredecessorId()]);
		if ($shifted !== []) {
			$this->rollup($projectId);
		}
		return ['dependency' => $dep->jsonSerialize(), 'shifted' => $shifted];
	}

	public function deleteDependency(int $depId, string $userId): void {
		$dep = $this->getDependency($depId);
		$this->permissions->requireRole((int)$dep->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		$this->dependencyMapper->delete($dep);
	}

	private function getDependency(int $id): Dependency {
		try {
			return $this->dependencyMapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Dépendance introuvable');
		}
	}

	// --- Checklist ----------------------------------------------------------

	public function addChecklistItem(int $taskId, string $userId, string $title): ChecklistItem {
		$this->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
		$title = trim($title);
		if ($title === '') {
			throw new ValidationException('Intitulé obligatoire');
		}
		$items = $this->checklistMapper->findBy('task_id', $taskId);
		$item = new ChecklistItem();
		$item->setTaskId($taskId);
		$item->setTitle(mb_substr($title, 0, 500));
		$item->setDone(false);
		$item->setSortOrder(count($items) * 10 + 10);
		return $this->checklistMapper->insert($item);
	}

	public function updateChecklistItem(int $itemId, string $userId, array $input): ChecklistItem {
		$item = $this->getChecklistItem($itemId);
		[$task, $project] = $this->requireTask((int)$item->getTaskId(), $userId, PermissionService::ROLE_MEMBER);
		if (isset($input['title']) && trim((string)$input['title']) !== '') {
			$item->setTitle(mb_substr(trim((string)$input['title']), 0, 500));
		}
		if (array_key_exists('done', $input)) {
			$wasDone = (bool)$item->getDone();
			$item->setDone((bool)$input['done']);
			if (!$wasDone && $item->getDone()) {
				$this->events->log($project, $task, $userId, 'checklist_done', ['item' => $item->getTitle()], false);
			}
		}
		if (isset($input['sortOrder'])) {
			$item->setSortOrder((int)$input['sortOrder']);
		}
		return $this->checklistMapper->update($item);
	}

	public function deleteChecklistItem(int $itemId, string $userId): void {
		$item = $this->getChecklistItem($itemId);
		$this->requireTask((int)$item->getTaskId(), $userId, PermissionService::ROLE_MEMBER);
		$this->checklistMapper->delete($item);
	}

	private function getChecklistItem(int $id): ChecklistItem {
		try {
			return $this->checklistMapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Élément introuvable');
		}
	}
}
