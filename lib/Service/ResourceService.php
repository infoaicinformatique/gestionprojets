<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Resource;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Ressources (personnes, matériel, prestataires externes) et plan de charge.
 */
class ResourceService {
	public const TYPES = ['user', 'material', 'external'];

	public function __construct(
		private ResourceMapper $resourceMapper,
		private AssignmentMapper $assignmentMapper,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private SettingsService $settings,
		private ITimeFactory $time,
	) {
	}

	public function serialize(Resource $r): array {
		$data = $r->jsonSerialize();
		if ($r->getType() === 'user' && $r->getUserId()) {
			$data['displayName'] = $this->principals->getUserDisplayName($r->getUserId());
		} else {
			$data['displayName'] = $r->getName();
		}
		return $data;
	}

	/**
	 * @return array[]
	 */
	public function list(): array {
		return array_map(fn (Resource $r) => $this->serialize($r), $this->resourceMapper->findAll());
	}

	public function canManage(string $userId): bool {
		return $this->settings->canCreateProjects($userId);
	}

	public function get(int $id): Resource {
		try {
			return $this->resourceMapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Ressource introuvable');
		}
	}

	/**
	 * Ressource associée à un utilisateur Nextcloud (créée à la volée).
	 */
	public function ensureUserResource(string $userId, string $createdBy): Resource {
		$existing = $this->resourceMapper->findByUser($userId);
		if ($existing !== null) {
			return $existing;
		}
		if (!$this->principals->userExists($userId)) {
			throw new ValidationException('Utilisateur inconnu');
		}
		$r = new Resource();
		$r->setType('user');
		$r->setUserId($userId);
		$r->setName($this->principals->getUserDisplayName($userId));
		$r->setCapacity((float)$this->settings->get('hours_per_day'));
		$r->setActive(true);
		$r->setCreatedBy($createdBy);
		$r->setCreatedAt($this->time->getTime());
		return $this->resourceMapper->insert($r);
	}

	public function create(string $userId, array $input): Resource {
		if (!$this->canManage($userId)) {
			throw new ForbiddenException('Vous n\'êtes pas autorisé à gérer les ressources');
		}
		$type = (string)($input['type'] ?? 'material');
		if (!in_array($type, self::TYPES, true)) {
			throw new ValidationException('Type de ressource invalide');
		}
		if ($type === 'user') {
			$r = $this->ensureUserResource((string)($input['userId'] ?? ''), $userId);
			return $this->update((int)$r->getId(), $userId, $input);
		}
		$r = new Resource();
		$r->setType($type);
		$r->setActive(true);
		$r->setCapacity((float)$this->settings->get('hours_per_day'));
		$r->setCreatedBy($userId);
		$r->setCreatedAt($this->time->getTime());
		$this->apply($r, $input);
		if (!$r->getName()) {
			throw new ValidationException('Le nom de la ressource est obligatoire');
		}
		return $this->resourceMapper->insert($r);
	}

	public function update(int $id, string $userId, array $input): Resource {
		if (!$this->canManage($userId)) {
			throw new ForbiddenException('Vous n\'êtes pas autorisé à gérer les ressources');
		}
		$r = $this->get($id);
		$this->apply($r, $input);
		return $this->resourceMapper->update($r);
	}

	private function apply(Resource $r, array $input): void {
		if (isset($input['name']) && trim((string)$input['name']) !== '') {
			$r->setName(mb_substr(trim((string)$input['name']), 0, 255));
		}
		if (array_key_exists('description', $input)) {
			$r->setDescription($input['description'] !== null ? (string)$input['description'] : null);
		}
		if (isset($input['capacity'])) {
			$r->setCapacity(max(0.0, min(24.0, (float)$input['capacity'])));
		}
		if (array_key_exists('costRate', $input)) {
			$r->setCostRate($input['costRate'] === null || $input['costRate'] === '' ? null : max(0.0, (float)$input['costRate']));
		}
		if (array_key_exists('unit', $input)) {
			$r->setUnit($input['unit'] !== null ? mb_substr((string)$input['unit'], 0, 32) : null);
		}
		if (isset($input['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$input['color'])) {
			$r->setColor((string)$input['color']);
		}
		if (array_key_exists('active', $input)) {
			$r->setActive((bool)$input['active']);
		}
	}

	public function delete(int $id, string $userId): void {
		if (!$this->canManage($userId)) {
			throw new ForbiddenException('Vous n\'êtes pas autorisé à gérer les ressources');
		}
		$r = $this->get($id);
		$this->assignmentMapper->deleteBy('resource_id', (int)$r->getId());
		$this->resourceMapper->delete($r);
	}

	/**
	 * Plan de charge journalier des ressources sur une période.
	 *
	 * La charge d'une affectation est :
	 *  - si la tâche a une estimation : estimation × (part de l'affectation) répartie sur les jours ouvrés ;
	 *  - sinon : capacité journalière × pourcentage d'affectation.
	 */
	public function workload(string $userId, string $from, string $to, ?int $projectId = null): array {
		if (!SchedulingService::isValidDate($from) || !SchedulingService::isValidDate($to) || $to < $from) {
			throw new ValidationException('Période invalide');
		}
		$fromDay = SchedulingService::toDay($from);
		$toDay = SchedulingService::toDay($to);
		if ($toDay - $fromDay > 400) {
			throw new ValidationException('Période trop longue (400 jours maximum)');
		}
		$workingDays = array_map('intval', (array)$this->settings->get('working_days'));
		$accessible = array_flip($this->permissions->accessibleProjectIds($userId));
		if ($projectId !== null && !isset($accessible[$projectId])) {
			throw new NotFoundException('Projet introuvable');
		}

		$resources = array_filter($this->resourceMapper->findAll(), static fn (Resource $r) => $r->getActive() !== false);
		$resById = [];
		foreach ($resources as $r) {
			$resById[(int)$r->getId()] = $r;
		}
		$resourceIds = array_keys($resById);
		$assignments = $this->assignmentMapper->findByIn('resource_id', array_values($resourceIds));
		$tasks = [];
		foreach ($this->taskMapper->findByIds(array_map(static fn ($a) => (int)$a->getTaskId(), $assignments)) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$byTask = [];
		foreach ($assignments as $a) {
			$byTask[(int)$a->getTaskId()][] = $a;
		}
		$projectNames = [];
		foreach ($this->projectMapper->findByIds(array_keys($accessible)) as $p) {
			$projectNames[(int)$p->getId()] = ['name' => $p->getName(), 'color' => $p->getColor()];
		}

		$out = [];
		foreach ($resources as $r) {
			$out[(int)$r->getId()] = $this->serialize($r) + ['days' => [], 'tasks' => [], 'totalHours' => 0.0, 'capacityHours' => 0.0];
		}
		foreach ($assignments as $a) {
			$task = $tasks[(int)$a->getTaskId()] ?? null;
			$rid = (int)$a->getResourceId();
			if ($task === null || !isset($out[$rid]) || !$task->getStartDate() || !$task->getEndDate()) {
				continue;
			}
			if (in_array($task->getStatus(), ['done', 'cancelled'], true) || $task->getType() === 'milestone') {
				continue;
			}
			if ($projectId !== null && (int)$task->getProjectId() !== $projectId) {
				continue;
			}
			$ts = SchedulingService::toDay($task->getStartDate());
			$te = SchedulingService::toDay($task->getEndDate());
			if ($te < $fromDay || $ts > $toDay) {
				continue;
			}
			$alloc = max(0, (int)$a->getAllocation()) / 100;
			$capacity = (float)($resById[$rid]->getCapacity() ?? 7.0);
			$perDay = $capacity * $alloc;
			if ($task->getEstimatedHours()) {
				$nbDays = max(1, SchedulingService::workingDaysBetween($task->getStartDate(), $task->getEndDate(), $workingDays));
				$totalAlloc = 0;
				foreach ($byTask[(int)$task->getId()] as $other) {
					$totalAlloc += max(0, (int)$other->getAllocation());
				}
				$share = $totalAlloc > 0 ? max(0, (int)$a->getAllocation()) / $totalAlloc : 1;
				$remaining = (float)$task->getEstimatedHours() * (1 - (int)$task->getProgress() / 100);
				$perDay = $remaining * $share / $nbDays;
			}
			$hoursInRange = 0.0;
			for ($d = max($ts, $fromDay); $d <= min($te, $toDay); $d++) {
				if (!in_array(($d + 4) % 7, $workingDays, true)) {
					continue;
				}
				$date = SchedulingService::fromDay($d);
				$out[$rid]['days'][$date] = round(($out[$rid]['days'][$date] ?? 0) + $perDay, 2);
				$hoursInRange += $perDay;
			}
			$out[$rid]['totalHours'] += $hoursInRange;
			$visible = isset($accessible[(int)$task->getProjectId()]);
			$out[$rid]['tasks'][] = [
				'taskId' => $visible ? (int)$task->getId() : null,
				'projectId' => $visible ? (int)$task->getProjectId() : null,
				'title' => $visible ? $task->getTitle() : 'Tâche d\'un autre projet',
				'projectName' => $visible ? ($projectNames[(int)$task->getProjectId()]['name'] ?? '') : '',
				'color' => $visible ? ($projectNames[(int)$task->getProjectId()]['color'] ?? null) : '#999999',
				'startDate' => $task->getStartDate(),
				'endDate' => $task->getEndDate(),
				'allocation' => (int)$a->getAllocation(),
				'hours' => round($hoursInRange, 2),
			];
		}
		$workingCount = SchedulingService::workingDaysBetween($from, $to, $workingDays);
		// Absences (hors astreintes) : capacité nulle ces jours-là
		$absentDays = [];
		$byUser = [];
		foreach ($out as $rid => $row) {
			if (!empty($row['userId'])) {
				$byUser[(string)$row['userId']] = $rid;
			}
		}
		try {
			$absences = \OCP\Server::get(\OCA\GestionProjets\Db\AbsenceMapper::class)->findOverlapping($from, $to, array_keys($byUser));
		} catch (\Throwable) {
			$absences = [];
		}
		foreach ($absences as $abs) {
			if (in_array($abs->getKind(), AbsenceService::INFORMATIVE, true) || !isset($byUser[(string)$abs->getUserId()])) {
				continue;
			}
			$rid = $byUser[(string)$abs->getUserId()];
			for ($d = max(SchedulingService::toDay((string)$abs->getStartDate()), $fromDay); $d <= min(SchedulingService::toDay((string)$abs->getEndDate()), $toDay); $d++) {
				if (in_array(($d + 4) % 7, $workingDays, true)) {
					$absentDays[$rid][SchedulingService::fromDay($d)] = (string)$abs->getKind();
				}
			}
		}
		foreach ($out as $rid => &$row) {
			$row['absent'] = (object)($absentDays[$rid] ?? []);
			$absentCount = count($absentDays[$rid] ?? []);
			$row['capacityHours'] = round((float)$row['capacity'] * max(0, $workingCount - $absentCount), 2);
			$row['totalHours'] = round($row['totalHours'], 2);
			$row['utilization'] = $row['capacityHours'] > 0 ? (int)round($row['totalHours'] / $row['capacityHours'] * 100) : 0;
			$row['overloadedDays'] = count(array_filter($row['days'], static fn ($h, $date) => $h > (float)$row['capacity'] + 0.01
				|| ($h > 0.01 && isset($absentDays[$rid][$date])), ARRAY_FILTER_USE_BOTH));
		}
		unset($row);
		return [
			'from' => $from,
			'to' => $to,
			'workingDays' => $workingDays,
			'resources' => array_values($out),
		];
	}
}
