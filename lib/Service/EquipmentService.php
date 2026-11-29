<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Equipment;
use OCA\GestionProjets\Db\EquipmentMapper;
use OCA\GestionProjets\Db\MaintPlan;
use OCA\GestionProjets\Db\MaintPlanMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;

/**
 * Registre des équipements d'un projet (CTA, pompes, clapets, caméras…), avec QR code, historique des interventions
 * (tâches reliées à l'équipement) et plans de maintenance préventive : la tâche de chaque échéance est créée
 * automatiquement quelques jours avant (MaintenanceJob) ; quand elle est terminée, l'échéance suivante est calculée.
 */
class EquipmentService {
	public const UNITS = ['day', 'week', 'month', 'year'];
	private const OPEN = ['todo', 'in_progress', 'review', 'blocked'];

	public function __construct(
		private EquipmentMapper $mapper,
		private MaintPlanMapper $planMapper,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private TaskService $tasks,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private EventService $events,
		private ISecureRandom $random,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/** Équipements d'un projet, avec prochaine maintenance et interventions en cours */
	public function list(int $projectId, string $userId, bool $archived = false): array {
		$this->permissions->requireRole($projectId, $userId);
		$items = array_filter($this->mapper->findBy('project_id', $projectId, 'name'), static fn (Equipment $e) => $archived || !$e->getArchived());
		$ids = array_map(static fn (Equipment $e) => (int)$e->getId(), $items);
		$plans = [];
		foreach ($ids === [] ? [] : $this->planMapper->findByIn('equipment_id', $ids) as $p) {
			$plans[(int)$p->getEquipmentId()][] = $p;
		}
		$open = [];
		$last = [];
		foreach ($ids === [] ? [] : $this->taskMapper->findByIn('equipment_id', $ids) as $t) {
			$eid = (int)$t->getEquipmentId();
			if (in_array($t->getStatus(), self::OPEN, true)) {
				$open[$eid] = ($open[$eid] ?? 0) + 1;
			}
			if ($t->getStatus() === 'done') {
				$last[$eid] = max($last[$eid] ?? 0, (int)$t->getCompletedAt());
			}
		}
		$today = $this->today();
		return array_values(array_map(function (Equipment $e) use ($plans, $open, $last, $today) {
			$data = $this->serialize($e);
			$active = array_filter($plans[(int)$e->getId()] ?? [], static fn (MaintPlan $p) => (bool)$p->getActive());
			$next = null;
			foreach ($active as $p) {
				if ($next === null || $p->getNextDate() < $next['date']) {
					$next = ['date' => $p->getNextDate(), 'title' => $p->getTitle(), 'regulatory' => (bool)$p->getRegulatory()];
				}
			}
			$data['nextMaintenance'] = $next;
			$data['maintenanceOverdue'] = $next !== null && $next['date'] < $today;
			$data['planCount'] = count($active);
			$data['openInterventions'] = $open[(int)$e->getId()] ?? 0;
			$data['lastIntervention'] = $last[(int)$e->getId()] ?? null;
			return $data;
		}, $items));
	}

	/** Fiche complète : plans de maintenance et historique des interventions */
	public function get(int $equipmentId, string $userId): array {
		[$e, $project] = $this->require($equipmentId, $userId);
		return $this->detail($e, $project, $userId);
	}

	/** Fiche ouverte depuis le QR code de l'étiquette */
	public function byToken(string $token, string $userId): array {
		$e = $this->mapper->findByToken($token);
		if ($e === null) {
			throw new NotFoundException('Équipement introuvable');
		}
		$project = $this->permissions->requireRole((int)$e->getProjectId(), $userId);
		return $this->detail($e, $project, $userId);
	}

	public function create(int $projectId, string $userId, array $input): array {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$e = new Equipment();
		$e->setProjectId($projectId);
		$e->setQrToken($this->random->generate(24, ISecureRandom::CHAR_ALPHANUMERIC));
		$e->setArchived(false);
		$e->setCreatedBy($userId);
		$e->setCreatedAt($this->time->getTime());
		$e->setUpdatedAt($this->time->getTime());
		$this->apply($e, $input);
		if (!$e->getName()) {
			throw new ValidationException('Le nom de l\'équipement est obligatoire');
		}
		$e = $this->mapper->insert($e);
		$project = $this->projectMapper->find($projectId);
		$this->events->log($project, null, $userId, 'equipment_added', ['name' => $e->getName()], false);
		return $this->serialize($e);
	}

	public function update(int $equipmentId, string $userId, array $input): array {
		[$e] = $this->require($equipmentId, $userId, PermissionService::ROLE_MEMBER);
		$this->apply($e, $input);
		if (array_key_exists('archived', $input)) {
			$e->setArchived((bool)$input['archived']);
		}
		$e->setUpdatedAt($this->time->getTime());
		return $this->serialize($this->mapper->update($e));
	}

	public function delete(int $equipmentId, string $userId): void {
		[$e] = $this->require($equipmentId, $userId, PermissionService::ROLE_MANAGER);
		foreach ($this->taskMapper->findBy('equipment_id', $equipmentId) as $t) {
			$t->setEquipmentId(null);
			$t->setMaintPlanId(null);
			$this->taskMapper->update($t);
		}
		$this->planMapper->deleteBy('equipment_id', $equipmentId);
		$this->mapper->delete($e);
	}

	public function savePlan(int $equipmentId, string $userId, array $input, ?int $planId = null): array {
		[$e] = $this->require($equipmentId, $userId, PermissionService::ROLE_MEMBER);
		if ($planId !== null) {
			$p = $this->plan($planId, $equipmentId);
		} else {
			$p = new MaintPlan();
			$p->setEquipmentId($equipmentId);
			$p->setActive(true);
		}
		if (array_key_exists('title', $input)) {
			$p->setTitle(trim(mb_substr((string)$input['title'], 0, 255)));
		}
		if (array_key_exists('every', $input)) {
			$p->setEvery(max(1, min(120, (int)$input['every'])));
		}
		if (array_key_exists('unit', $input)) {
			if (!in_array($input['unit'], self::UNITS, true)) {
				throw new ValidationException('Périodicité invalide');
			}
			$p->setUnit((string)$input['unit']);
		}
		if (array_key_exists('nextDate', $input)) {
			$p->setNextDate(self::date($input['nextDate']) ?? throw new ValidationException('Date de la prochaine échéance invalide'));
		}
		if (array_key_exists('leadDays', $input)) {
			$p->setLeadDays(max(0, min(365, (int)$input['leadDays'])));
		}
		if (array_key_exists('assignee', $input)) {
			$p->setAssignee($input['assignee'] ? (string)$input['assignee'] : null);
		}
		if (array_key_exists('checklist', $input)) {
			$lines = array_values(array_filter(array_map('trim', is_array($input['checklist']) ? $input['checklist'] : explode("\n", (string)$input['checklist']))));
			$p->setChecklist(json_encode(array_slice($lines, 0, 50), JSON_UNESCAPED_UNICODE));
		}
		if (array_key_exists('regulatory', $input)) {
			$p->setRegulatory((bool)$input['regulatory']);
		}
		if (array_key_exists('active', $input)) {
			$p->setActive((bool)$input['active']);
		}
		if (!$p->getTitle() || !$p->getNextDate()) {
			throw new ValidationException('Intitulé et prochaine échéance obligatoires');
		}
		$p->setEvery($p->getEvery() ?: 1);
		$p->setUnit($p->getUnit() ?: 'month');
		$p->setLeadDays($p->getLeadDays() ?? 14);
		$p = $planId !== null ? $this->planMapper->update($p) : $this->planMapper->insert($p);
		// La tâche est créée tout de suite si l'échéance est déjà dans la fenêtre de préparation
		$this->generate($p, $e);
		return $this->serializePlan($this->planMapper->find((int)$p->getId()));
	}

	public function deletePlan(int $equipmentId, int $planId, string $userId): void {
		$this->require($equipmentId, $userId, PermissionService::ROLE_MEMBER);
		$this->planMapper->delete($this->plan($planId, $equipmentId));
	}

	/**
	 * Intervention sur un équipement (signalement depuis le QR code ou la fiche) : tâche du projet de l'équipement.
	 */
	public function intervention(int $equipmentId, string $userId, array $input): array {
		[$e] = $this->require($equipmentId, $userId, PermissionService::ROLE_MEMBER);
		$title = trim((string)($input['title'] ?? ''));
		if ($title === '') {
			throw new ValidationException('Décrivez l\'intervention');
		}
		$today = $this->today();
		return $this->tasks->create((int)$e->getProjectId(), $userId, array_filter([
			'title' => mb_substr($title, 0, 250),
			'description' => (string)($input['description'] ?? '') ?: null,
			'priority' => isset($input['priority']) ? (int)$input['priority'] : 1,
			'startDate' => $today,
			'endDate' => self::date($input['endDate'] ?? null) ?? $today,
			'equipmentId' => (int)$e->getId(),
			'assignees' => !empty($input['assignee']) ? [['userId' => (string)$input['assignee'], 'allocation' => 100]] : null,
		], static fn ($v) => $v !== null));
	}

	/**
	 * Crée les tâches des échéances qui entrent dans leur fenêtre de préparation (tâche de fond).
	 *
	 * @return int tâches créées
	 */
	public function runMaintenance(): int {
		$created = 0;
		$equipments = [];
		foreach ($this->planMapper->findActive() as $p) {
			$eid = (int)$p->getEquipmentId();
			try {
				$equipments[$eid] ??= $this->mapper->find($eid);
				if ($this->generate($p, $equipments[$eid])) {
					$created++;
				}
			} catch (\Throwable $e) {
				$this->logger->warning('Maintenance préventive (plan ' . $p->getId() . ') : ' . $e->getMessage());
			}
		}
		return $created;
	}

	/**
	 * Tâche terminée : si elle vient d'un plan de maintenance, l'échéance suivante est calculée.
	 */
	public function taskCompleted(Task $task): void {
		if (!$task->getMaintPlanId()) {
			return;
		}
		try {
			$p = $this->planMapper->find((int)$task->getMaintPlanId());
		} catch (DoesNotExistException) {
			return;
		}
		if ((int)$p->getLastTaskId() !== (int)$task->getId()) {
			return;
		}
		$today = $this->today();
		$next = self::advance((string)$p->getNextDate(), (int)$p->getEvery(), (string)$p->getUnit());
		while ($next <= $today) {
			$next = self::advance($next, (int)$p->getEvery(), (string)$p->getUnit());
		}
		$p->setLastDone($today);
		$p->setNextDate($next);
		$this->planMapper->update($p);
	}

	/** Échéance suivante d'une périodicité (fin de mois conservée : 31/01 + 1 mois → 28/02) */
	public static function advance(string $date, int $every, string $unit): string {
		$d = new \DateTimeImmutable($date);
		if ($unit === 'month' || $unit === 'year') {
			$months = $unit === 'year' ? 12 * $every : $every;
			$first = $d->modify('first day of this month')->modify('+' . $months . ' months');
			$day = min((int)$d->format('j'), (int)$first->format('t'));
			return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), $day)->format('Y-m-d');
		}
		return $d->modify('+' . ($unit === 'week' ? 7 * $every : $every) . ' days')->format('Y-m-d');
	}

	// ------------------------------------------------------------------------------------------------------------

	private function generate(MaintPlan $p, Equipment $e): bool {
		if (!$p->getActive() || $e->getArchived()) {
			return false;
		}
		$today = $this->today();
		$prepare = (new \DateTimeImmutable((string)$p->getNextDate()))->modify('-' . (int)$p->getLeadDays() . ' days')->format('Y-m-d');
		if ($prepare > $today) {
			return false;
		}
		if ($p->getLastTaskId()) {
			try {
				$last = $this->taskMapper->find((int)$p->getLastTaskId());
				if (in_array($last->getStatus(), self::OPEN, true) || $last->getEndDate() === $p->getNextDate()) {
					return false; // déjà créée pour cette échéance (ou encore en cours)
				}
			} catch (DoesNotExistException) {
				// supprimée : recréée
			}
		}
		$project = $this->projectMapper->find((int)$e->getProjectId());
		if ($project->getArchived()) {
			return false;
		}
		$name = trim(($e->getCode() ? $e->getCode() . ' · ' : '') . $e->getName());
		$created = $this->tasks->create((int)$project->getId(), (string)$project->getOwnerId(), array_filter([
			'title' => mb_substr($p->getTitle() . ' — ' . $name, 0, 250),
			'description' => ($p->getRegulatory() ? '⚖ Contrôle réglementaire. ' : '') . 'Maintenance préventive de ' . $name
				. ($e->getLocation() ? ' (' . $e->getLocation() . ')' : '') . ', échéance du ' . date('d/m/Y', (int)strtotime((string)$p->getNextDate())) . '.',
			'startDate' => min(max($prepare, $today), (string)$p->getNextDate()),
			'endDate' => $p->getNextDate(),
			'priority' => $p->getRegulatory() ? 2 : 1,
			'equipmentId' => (int)$e->getId(),
			'assignees' => $p->getAssignee() ? [['userId' => $p->getAssignee(), 'allocation' => 100]] : null,
		], static fn ($v) => $v !== null));
		$task = $this->taskMapper->find((int)$created['id']);
		$task->setMaintPlanId((int)$p->getId());
		$this->taskMapper->update($task);
		foreach (json_decode((string)$p->getChecklist(), true) ?: [] as $item) {
			try {
				$this->tasks->addChecklistItem((int)$task->getId(), (string)$project->getOwnerId(), (string)$item);
			} catch (\Throwable) {
			}
		}
		$p->setLastTaskId((int)$task->getId());
		$this->planMapper->update($p);
		return true;
	}

	/**
	 * @return array{0: Equipment, 1: Project}
	 */
	private function require(int $equipmentId, string $userId, string $role = PermissionService::ROLE_VIEWER): array {
		try {
			/** @var Equipment $e */
			$e = $this->mapper->find($equipmentId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Équipement introuvable');
		}
		return [$e, $this->permissions->requireRole((int)$e->getProjectId(), $userId, $role)];
	}

	private function plan(int $planId, int $equipmentId): MaintPlan {
		try {
			/** @var MaintPlan $p */
			$p = $this->planMapper->find($planId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Plan de maintenance introuvable');
		}
		if ((int)$p->getEquipmentId() !== $equipmentId) {
			throw new NotFoundException('Plan de maintenance introuvable');
		}
		return $p;
	}

	private function detail(Equipment $e, Project $project, string $userId): array {
		$data = $this->serialize($e);
		$data['projectName'] = $project->getName();
		$data['projectColor'] = $project->getColor();
		$data['canEdit'] = $this->permissions->can($project, $userId, PermissionService::ROLE_MEMBER) && !$project->getArchived();
		$data['plans'] = array_map([$this, 'serializePlan'], $this->planMapper->findBy('equipment_id', (int)$e->getId(), 'next_date'));
		$accessible = array_flip($this->permissions->accessibleProjectIds($userId));
		$tasks = array_values(array_filter($this->taskMapper->findBy('equipment_id', (int)$e->getId()),
			static fn (Task $t) => isset($accessible[(int)$t->getProjectId()])));
		usort($tasks, static fn (Task $a, Task $b) => [in_array($b->getStatus(), self::OPEN, true), $b->getEndDate()] <=> [in_array($a->getStatus(), self::OPEN, true), $a->getEndDate()]);
		$data['interventions'] = array_map(static fn (array $t) => array_intersect_key($t, array_flip([
			'id', 'projectId', 'title', 'status', 'priority', 'startDate', 'endDate', 'progress', 'completedAt', 'assignees',
			'maintPlanId', 'attachmentCount', 'commentCount', 'checklist',
		])), $this->tasks->serializeMany($tasks));
		$visible = array_flip(array_map(static fn (Task $t) => (int)$t->getId(), $tasks));
		$data['reports'] = array_values(array_filter(\OCP\Server::get(InterventionReportService::class)->forEquipment((int)$e->getId()),
			static fn (array $r) => isset($visible[$r['taskId']])));
		return $data;
	}

	public function serialize(Equipment $e): array {
		return [
			'id' => (int)$e->getId(),
			'projectId' => (int)$e->getProjectId(),
			'code' => $e->getCode(),
			'name' => $e->getName(),
			'category' => $e->getCategory(),
			'location' => $e->getLocation(),
			'supplier' => $e->getSupplier(),
			'contract' => $e->getContract(),
			'serial' => $e->getSerial(),
			'installDate' => $e->getInstallDate(),
			'notes' => $e->getNotes(),
			'archived' => (bool)$e->getArchived(),
			'qrUrl' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.equipment', ['token' => $e->getQrToken()]),
		];
	}

	public function serializePlan(MaintPlan $p): array {
		return [
			'id' => (int)$p->getId(),
			'equipmentId' => (int)$p->getEquipmentId(),
			'title' => $p->getTitle(),
			'every' => (int)$p->getEvery(),
			'unit' => $p->getUnit(),
			'nextDate' => $p->getNextDate(),
			'leadDays' => (int)$p->getLeadDays(),
			'assignee' => $p->getAssignee(),
			'assigneeName' => $p->getAssignee() ? $this->principals->getUserDisplayName($p->getAssignee()) : null,
			'checklist' => json_decode((string)$p->getChecklist(), true) ?: [],
			'regulatory' => (bool)$p->getRegulatory(),
			'active' => (bool)$p->getActive(),
			'lastTaskId' => $p->getLastTaskId(),
			'lastDone' => $p->getLastDone(),
		];
	}

	private function apply(Equipment $e, array $input): void {
		foreach (['code' => 64, 'name' => 255, 'category' => 128, 'location' => 255, 'supplier' => 255, 'contract' => 255, 'serial' => 128] as $field => $max) {
			if (array_key_exists($field, $input)) {
				$v = trim((string)$input[$field]);
				$e->{'set' . ucfirst($field)}($v !== '' ? mb_substr($v, 0, $max) : null);
			}
		}
		if (array_key_exists('installDate', $input)) {
			$e->setInstallDate(self::date($input['installDate']));
		}
		if (array_key_exists('notes', $input)) {
			$e->setNotes($input['notes'] !== null ? mb_substr((string)$input['notes'], 0, 10000) : null);
		}
	}

	private function today(): string {
		return $this->time->getDateTime()->format('Y-m-d');
	}

	private static function date(mixed $v): ?string {
		return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
	}
}
