<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\Contract;
use OCA\GestionProjets\Db\ContractMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Contrats de maintenance : délais garantis (SLA) de prise en charge et de résolution, en heures ouvrées,
 * par niveau de priorité. Les demandes du projet reçoivent leurs échéances à la création ; la prise en charge
 * est le premier passage hors de « À faire » ou le premier commentaire de l'équipe, la résolution le passage
 * à « Terminé ». Une tâche de fond prévient à 75 % du délai écoulé puis au dépassement.
 */
class ContractService {
	/** Priorités des tâches (0 basse → 3 urgente) et délais proposés par défaut, en heures ouvrées. */
	public const DEFAULT_DELAYS = [
		'3' => ['response' => 1, 'resolution' => 4],
		'2' => ['response' => 2, 'resolution' => 8],
		'1' => ['response' => 4, 'resolution' => 16],
		'0' => ['response' => 8, 'resolution' => 40],
	];
	public const WARN_RATIO = 0.75;
	// Bits de sla_warned
	public const W_RESPONSE = 1;
	public const B_RESPONSE = 2;
	public const W_RESOLUTION = 4;
	public const B_RESOLUTION = 8;

	public function __construct(
		private ContractMapper $mapper,
		private ProjectMapper $projects,
		private TaskMapper $tasks,
		private AssignmentMapper $assignments,
		private ResourceMapper $resources,
		private PermissionService $permissions,
		private SettingsService $settings,
		private NotificationService $notifications,
		private IConfig $config,
		private IDBConnection $db,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	// ------------------------------------------------------------------ calcul en heures ouvrées

	/**
	 * Ajoute des heures ouvrées à un instant : seules comptent les heures entre $hoursStart et $hoursEnd
	 * des jours travaillés (0 = dimanche … 6 = samedi).
	 *
	 * @param int[] $days
	 */
	public static function addBusinessHours(int $start, float $hours, array $days, int $hoursStart, int $hoursEnd, \DateTimeZone $tz): int {
		$hoursStart = max(0, min(23, $hoursStart));
		$hoursEnd = max($hoursStart + 1, min(24, $hoursEnd));
		if ($days === []) {
			$days = [1, 2, 3, 4, 5];
		}
		$remaining = (int)round($hours * 3600);
		$cur = (new \DateTimeImmutable('@' . $start))->setTimezone($tz);
		for ($guard = 0; $guard < 3660; $guard++) {
			$dayStart = $cur->setTime($hoursStart, 0);
			$dayEnd = $hoursEnd === 24 ? $cur->setTime(0, 0)->modify('+1 day') : $cur->setTime($hoursEnd, 0);
			if (in_array((int)$cur->format('w'), $days, true) && $cur < $dayEnd) {
				$from = $cur < $dayStart ? $dayStart : $cur;
				$available = $dayEnd->getTimestamp() - $from->getTimestamp();
				if ($remaining <= $available) {
					return $from->getTimestamp() + $remaining;
				}
				$remaining -= $available;
			}
			$cur = $cur->setTime(0, 0)->modify('+1 day');
		}
		return $cur->getTimestamp();
	}

	/**
	 * Heures ouvrées écoulées entre deux instants.
	 *
	 * @param int[] $days
	 */
	public static function businessHoursBetween(int $from, int $to, array $days, int $hoursStart, int $hoursEnd, \DateTimeZone $tz): float {
		if ($to <= $from) {
			return 0.0;
		}
		$hoursStart = max(0, min(23, $hoursStart));
		$hoursEnd = max($hoursStart + 1, min(24, $hoursEnd));
		if ($days === []) {
			$days = [1, 2, 3, 4, 5];
		}
		$seconds = 0;
		$cur = (new \DateTimeImmutable('@' . $from))->setTimezone($tz);
		for ($guard = 0; $guard < 3660 && $cur->getTimestamp() < $to; $guard++) {
			$dayStart = $cur->setTime($hoursStart, 0);
			$dayEnd = $hoursEnd === 24 ? $cur->setTime(0, 0)->modify('+1 day') : $cur->setTime($hoursEnd, 0);
			if (in_array((int)$cur->format('w'), $days, true)) {
				$a = max($cur->getTimestamp(), $dayStart->getTimestamp());
				$b = min($to, $dayEnd->getTimestamp());
				if ($b > $a) {
					$seconds += $b - $a;
				}
			}
			$cur = $cur->setTime(0, 0)->modify('+1 day');
		}
		return round($seconds / 3600, 2);
	}

	// ------------------------------------------------------------------ contrats

	public function list(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		return [
			'contracts' => array_map(fn (Contract $c) => $this->serialize($c), $this->mapper->findBy('project_id', $projectId)),
			'canEdit' => $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER),
			'defaults' => self::DEFAULT_DELAYS,
		];
	}

	public function save(int $projectId, string $userId, array $input, ?int $contractId = null): array {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		if ($contractId !== null) {
			$c = $this->contract($projectId, $contractId);
		} else {
			$c = new Contract();
			$c->setProjectId($projectId);
			$c->setCreatedAt($this->time->getTime());
			$c->setActive(true);
			$c->setAllTasks(false);
			$c->setHoursStart(8);
			$c->setHoursEnd(18);
			$c->setDelays(json_encode(self::DEFAULT_DELAYS));
		}
		if (array_key_exists('name', $input) || $contractId === null) {
			$name = trim((string)($input['name'] ?? ''));
			if ($name === '') {
				throw new ValidationException('Donnez un nom au contrat');
			}
			$c->setName(mb_substr($name, 0, 200));
		}
		if (array_key_exists('clientName', $input)) {
			$c->setClientName(trim((string)$input['clientName']) !== '' ? mb_substr(trim((string)$input['clientName']), 0, 200) : null);
		}
		if (array_key_exists('delays', $input) && is_array($input['delays'])) {
			$delays = [];
			foreach (self::DEFAULT_DELAYS as $level => $def) {
				$row = is_array($input['delays'][$level] ?? null) ? $input['delays'][$level] : [];
				$resp = StockService::number($row['response'] ?? null);
				$reso = StockService::number($row['resolution'] ?? null);
				$delays[$level] = [
					'response' => $resp !== null && $resp > 0 ? min(2000.0, $resp) : null,
					'resolution' => $reso !== null && $reso > 0 ? min(5000.0, $reso) : null,
				];
				if ($delays[$level]['response'] !== null && $delays[$level]['resolution'] !== null && $delays[$level]['resolution'] < $delays[$level]['response']) {
					throw new ValidationException('Le délai de résolution doit être supérieur au délai de prise en charge');
				}
			}
			$c->setDelays(json_encode($delays));
		}
		foreach (['hoursStart' => 'setHoursStart', 'hoursEnd' => 'setHoursEnd'] as $key => $setter) {
			if (array_key_exists($key, $input)) {
				$c->$setter(max(0, min(24, (int)$input[$key])));
			}
		}
		if ((int)$c->getHoursEnd() <= (int)$c->getHoursStart()) {
			throw new ValidationException('Les heures ouvrées sont incohérentes');
		}
		foreach (['startsOn' => 'setStartsOn', 'endsOn' => 'setEndsOn'] as $key => $setter) {
			if (array_key_exists($key, $input)) {
				$v = (string)($input[$key] ?? '');
				$c->$setter(preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null);
			}
		}
		if (array_key_exists('allTasks', $input)) {
			$c->setAllTasks((bool)$input['allTasks']);
		}
		if (array_key_exists('active', $input)) {
			$c->setActive((bool)$input['active']);
		}
		$c = $contractId !== null ? $this->mapper->update($c) : $this->mapper->insert($c);
		return $this->serialize($c);
	}

	public function delete(int $projectId, int $contractId, string $userId): void {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$c = $this->contract($projectId, $contractId);
		$qb = $this->db->getQueryBuilder();
		$qb->update('gp_tasks')->set('sla_contract_id', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('sla_contract_id', $qb->createNamedParameter($contractId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
		$this->mapper->delete($c);
	}

	private function contract(int $projectId, int $contractId): Contract {
		try {
			$c = $this->mapper->find($contractId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Contrat introuvable');
		}
		if ((int)$c->getProjectId() !== $projectId) {
			throw new NotFoundException('Contrat introuvable');
		}
		return $c;
	}

	public function serialize(Contract $c): array {
		return [
			'id' => (int)$c->getId(),
			'projectId' => (int)$c->getProjectId(),
			'name' => (string)$c->getName(),
			'clientName' => $c->getClientName(),
			'delays' => $this->delays($c),
			'hoursStart' => (int)$c->getHoursStart(),
			'hoursEnd' => (int)$c->getHoursEnd(),
			'allTasks' => (bool)$c->getAllTasks(),
			'startsOn' => $c->getStartsOn(),
			'endsOn' => $c->getEndsOn(),
			'active' => $c->getActive() !== false,
		];
	}

	/** @return array<int|string, array{response: float|null, resolution: float|null}> */
	private function delays(Contract $c): array {
		$raw = json_decode((string)$c->getDelays(), true);
		$out = [];
		foreach (self::DEFAULT_DELAYS as $level => $def) {
			$row = is_array($raw) && is_array($raw[$level] ?? null) ? $raw[$level] : [];
			$out[$level] = [
				'response' => isset($row['response']) ? (float)$row['response'] : null,
				'resolution' => isset($row['resolution']) ? (float)$row['resolution'] : null,
			];
		}
		return $out;
	}

	/** Contrat actif du projet à une date (le plus récent s'il y en a plusieurs). */
	public function activeFor(int $projectId, string $date): ?Contract {
		$found = null;
		foreach ($this->mapper->findBy('project_id', $projectId) as $c) {
			if ($c->getActive() === false
				|| ($c->getStartsOn() && $date < (string)$c->getStartsOn())
				|| ($c->getEndsOn() && $date > (string)$c->getEndsOn())) {
				continue;
			}
			$found = $c;
		}
		return $found;
	}

	private function timezone(Project $project): \DateTimeZone {
		$tz = $project->getOwnerId() ? (string)$this->config->getUserValue((string)$project->getOwnerId(), 'core', 'timezone', '') : '';
		try {
			return new \DateTimeZone($tz ?: (string)$this->config->getSystemValue('default_timezone', 'Europe/Paris'));
		} catch (\Throwable) {
			return new \DateTimeZone('Europe/Paris');
		}
	}

	/** @return array{0: int[], 1: int, 2: int, 3: \DateTimeZone} */
	private function calendar(Contract $c, Project $project): array {
		return [array_map('intval', (array)$this->settings->get('working_days')), (int)$c->getHoursStart(), (int)$c->getHoursEnd(), $this->timezone($project)];
	}

	// ------------------------------------------------------------------ cycle de vie des demandes

	/**
	 * Événements des tâches (création, changement de statut), appelés avec les règles d'automatisation.
	 */
	public function onTaskEvent(string $event, Project $project, Task $task): void {
		try {
			if ($event === 'task_created') {
				$this->attach($project, $task);
			} elseif ($event === 'status_changed') {
				$this->statusChanged($task);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Délais du contrat : ' . $e->getMessage());
		}
	}

	private function attach(Project $project, Task $task): void {
		if ($task->getSlaContractId() || $task->getType() === 'milestone') {
			return;
		}
		$created = (int)($task->getCreatedAt() ?: $this->time->getTime());
		$c = $this->activeFor((int)$project->getId(), date('Y-m-d', $created));
		if ($c === null || (!$c->getAllTasks() && !$task->getEquipmentId() && !$task->getRequesterEmail())) {
			return;
		}
		$this->applyDelays($c, $project, $task, $created);
		$this->tasks->update($task);
	}

	/** Échéances d'une demande d'après sa priorité. */
	private function applyDelays(Contract $c, Project $project, Task $task, int $from): void {
		$level = max(0, min(3, (int)$task->getPriority()));
		$d = $this->delays($c)[$level];
		[$days, $hs, $he, $tz] = $this->calendar($c, $project);
		$task->setSlaContractId((int)$c->getId());
		$task->setSlaResponseDue($d['response'] !== null ? self::addBusinessHours($from, $d['response'], $days, $hs, $he, $tz) : null);
		$task->setSlaResolutionDue($d['resolution'] !== null ? self::addBusinessHours($from, $d['resolution'], $days, $hs, $he, $tz) : null);
	}

	/** La priorité a changé : échéances recalculées depuis la création de la demande. */
	public function priorityChanged(Task $task): void {
		try {
			if (!$task->getSlaContractId()) {
				return;
			}
			$c = $this->mapper->find((int)$task->getSlaContractId());
			$this->applyDelays($c, $this->projects->find((int)$task->getProjectId()), $task, (int)$task->getCreatedAt());
			$task->setSlaWarned(0);
			$this->tasks->update($task);
		} catch (\Throwable $e) {
			$this->logger->warning('Délais du contrat : ' . $e->getMessage());
		}
	}

	private function statusChanged(Task $task): void {
		if (!$task->getSlaContractId()) {
			return;
		}
		$now = $this->time->getTime();
		$changed = false;
		if ($task->getStatus() !== 'todo' && !$task->getSlaRespondedAt()) {
			$task->setSlaRespondedAt($now);
			$changed = true;
		}
		if ($task->getStatus() === 'done' && !$task->getSlaResolvedAt()) {
			$task->setSlaResolvedAt($now);
			$changed = true;
		} elseif ($task->getStatus() !== 'done' && $task->getSlaResolvedAt()) {
			$task->setSlaResolvedAt(null); // demande rouverte
			$task->setSlaWarned((int)$task->getSlaWarned() & ~(self::W_RESOLUTION | self::B_RESOLUTION));
			$changed = true;
		}
		if ($changed) {
			$this->tasks->update($task);
		}
	}

	/** Premier commentaire d'un membre de l'équipe : la demande est prise en charge. */
	public function onComment(Task $task, Project $project, string $userId): void {
		try {
			if (!$task->getSlaContractId() || $task->getSlaRespondedAt()
				|| !$this->permissions->can($project, $userId, PermissionService::ROLE_MEMBER)) {
				return;
			}
			$task->setSlaRespondedAt($this->time->getTime());
			$this->tasks->update($task);
		} catch (\Throwable $e) {
			$this->logger->warning('Délais du contrat : ' . $e->getMessage());
		}
	}

	/**
	 * État des délais d'une demande, pour l'affichage.
	 *
	 * @return array{state: string, due: int|null, at: int|null}
	 */
	public static function state(?int $due, ?int $at, int $now): array {
		if ($due === null) {
			return ['state' => 'none', 'due' => null, 'at' => $at];
		}
		if ($at !== null) {
			return ['state' => $at <= $due ? 'met' : 'missed', 'due' => $due, 'at' => $at];
		}
		return ['state' => $now > $due ? 'breached' : 'running', 'due' => $due, 'at' => null];
	}

	// ------------------------------------------------------------------ alertes (tâche de fond)

	/**
	 * Prévient à 75 % du délai écoulé puis au dépassement : personnes affectées, à défaut responsable du projet.
	 *
	 * @return int alertes envoyées
	 */
	public function runWarnings(): int {
		$sent = 0;
		$now = $this->time->getTime();
		$contracts = [];
		$projects = [];
		foreach ($this->tasks->findSlaOpen() as $task) {
			try {
				$cid = (int)$task->getSlaContractId();
				$contracts[$cid] ??= $this->mapper->find($cid);
				$pid = (int)$task->getProjectId();
				$projects[$pid] ??= $this->projects->find($pid);
				$sent += $this->checkTask($task, $contracts[$cid], $projects[$pid], $now);
			} catch (\Throwable $e) {
				$this->logger->warning('Délais du contrat (tâche ' . $task->getId() . ') : ' . $e->getMessage());
			}
		}
		return $sent;
	}

	private function checkTask(Task $task, Contract $c, Project $project, int $now): int {
		$flags = (int)$task->getSlaWarned();
		[$days, $hs, $he, $tz] = $this->calendar($c, $project);
		$created = (int)$task->getCreatedAt();
		$alerts = [];
		foreach ([
			['response', $task->getSlaResponseDue(), $task->getSlaRespondedAt(), self::W_RESPONSE, self::B_RESPONSE],
			['resolution', $task->getSlaResolutionDue(), $task->getSlaResolvedAt(), self::W_RESOLUTION, self::B_RESOLUTION],
		] as [$kind, $due, $done, $warnBit, $breachBit]) {
			if ($due === null || $done !== null) {
				continue;
			}
			if ($now > $due) {
				if (!($flags & $breachBit)) {
					$flags |= $breachBit | $warnBit;
					$alerts[] = ['sla_breach', $kind, (int)$due];
				}
				continue;
			}
			if (!($flags & $warnBit)) {
				$total = self::businessHoursBetween($created, (int)$due, $days, $hs, $he, $tz);
				$elapsed = self::businessHoursBetween($created, $now, $days, $hs, $he, $tz);
				if ($total > 0 && $elapsed / $total >= self::WARN_RATIO) {
					$flags |= $warnBit;
					$alerts[] = ['sla_warning', $kind, (int)$due];
				}
			}
		}
		if ($alerts === []) {
			return 0;
		}
		$task->setSlaWarned($flags);
		$this->tasks->update($task);
		$recipients = $this->recipients($task, $project);
		foreach ($alerts as [$subject, $kind, $due]) {
			$this->notifications->notify($recipients, $subject, $project, $task, '', [
				'kind' => $kind,
				'due' => (new \DateTimeImmutable('@' . $due))->setTimezone($tz)->format('d/m/Y H:i'),
				'contract' => (string)$c->getName(),
			]);
		}
		return count($alerts);
	}

	/** @return string[] */
	private function recipients(Task $task, Project $project): array {
		$uids = [];
		$resIds = array_map(static fn ($a) => (int)$a->getResourceId(), $this->assignments->findBy('task_id', (int)$task->getId()));
		foreach ($this->resources->findByIn('id', $resIds) as $r) {
			if ($r->getUserId()) {
				$uids[] = (string)$r->getUserId();
			}
		}
		if ($project->getOwnerId()) {
			$uids[] = (string)$project->getOwnerId();
		}
		return array_values(array_unique($uids));
	}

	// ------------------------------------------------------------------ respect des délais

	/**
	 * Tableau mensuel : demandes sous contrat créées dans le mois, délais tenus ou dépassés.
	 */
	public function compliance(int $projectId, string $userId, ?string $month = null): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$tz = $this->timezone($project);
		$month = $month !== null && preg_match('/^\d{4}-\d{2}$/', $month) ? $month : (new \DateTimeImmutable('now', $tz))->format('Y-m');
		$start = new \DateTimeImmutable($month . '-01 00:00:00', $tz);
		$now = $this->time->getTime();
		$all = $this->tasks->findSlaSince($projectId, $start->modify('-11 months')->getTimestamp());
		$months = [];
		$rows = [];
		foreach ($all as $t) {
			$m = (new \DateTimeImmutable('@' . (int)$t->getCreatedAt()))->setTimezone($tz)->format('Y-m');
			$resp = self::state($t->getSlaResponseDue(), $t->getSlaRespondedAt(), $now);
			$reso = self::state($t->getSlaResolutionDue(), $t->getSlaResolvedAt(), $now);
			$months[$m] ??= ['month' => $m, 'total' => 0, 'responseMet' => 0, 'responseMissed' => 0, 'resolutionMet' => 0, 'resolutionMissed' => 0];
			$months[$m]['total']++;
			foreach (['response' => $resp, 'resolution' => $reso] as $k => $s) {
				if ($s['state'] === 'met') {
					$months[$m][$k . 'Met']++;
				} elseif ($s['state'] === 'missed' || $s['state'] === 'breached') {
					$months[$m][$k . 'Missed']++;
				}
			}
			if ($m === $month) {
				$rows[] = [
					'id' => (int)$t->getId(), 'title' => (string)$t->getTitle(), 'priority' => (int)$t->getPriority(),
					'status' => (string)$t->getStatus(), 'createdAt' => (int)$t->getCreatedAt(),
					'requester' => $t->getRequesterName() ?: $t->getRequesterEmail(),
					'response' => $resp, 'resolution' => $reso,
				];
			}
		}
		foreach ($months as &$row) {
			foreach (['response', 'resolution'] as $k) {
				$decided = $row[$k . 'Met'] + $row[$k . 'Missed'];
				$row[$k . 'Rate'] = $decided > 0 ? round(100 * $row[$k . 'Met'] / $decided, 1) : null;
			}
		}
		unset($row);
		krsort($months);
		return [
			'month' => $month,
			'summary' => $months[$month] ?? ['month' => $month, 'total' => 0, 'responseMet' => 0, 'responseMissed' => 0, 'resolutionMet' => 0,
				'resolutionMissed' => 0, 'responseRate' => null, 'resolutionRate' => null],
			'months' => array_values($months),
			'tasks' => $rows,
		];
	}

	/** Export CSV du mois. */
	public function complianceCsv(int $projectId, string $userId, ?string $month): string {
		$data = $this->compliance($projectId, $userId, $month);
		$fmt = static fn (?int $ts) => $ts ? date('d/m/Y H:i', $ts) : '';
		$labels = ['met' => 'tenu', 'missed' => 'dépassé', 'breached' => 'dépassé (en cours)', 'running' => 'en cours', 'none' => ''];
		$f = fopen('php://temp', 'r+');
		fwrite($f, "\xEF\xBB\xBF");
		fputcsv($f, ['N°', 'Demande', 'Demandeur', 'Priorité', 'Créée le', 'Prise en charge due', 'Prise en charge', 'État', 'Résolution due', 'Résolue le', 'État'], ';', '"', '');
		foreach ($data['tasks'] as $t) {
			fputcsv($f, [$t['id'], $t['title'], $t['requester'], $t['priority'], $fmt($t['createdAt']),
				$fmt($t['response']['due']), $fmt($t['response']['at']), $labels[$t['response']['state']],
				$fmt($t['resolution']['due']), $fmt($t['resolution']['at']), $labels[$t['resolution']['state']]], ';', '"', '');
		}
		rewind($f);
		$csv = (string)stream_get_contents($f);
		fclose($f);
		return $csv;
	}
}
