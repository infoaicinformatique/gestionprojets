<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Db\TimeEntryMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Suivi financier d'un projet par la méthode de la valeur acquise :
 *
 *  - budget (BAC) : budget du projet, sinon somme des budgets des tâches (budget saisi, sinon charge × taux horaire) ;
 *  - valeur planifiée (PV) : part du budget qui devrait être réalisée aujourd'hui selon les dates des tâches ;
 *  - valeur acquise (EV) : part du budget réellement réalisée (avancement des tâches) ;
 *  - coût réel (AC) : temps passé × taux horaire de chacun, plus les dépenses Cospend ;
 *  - indices CPI = EV / AC (rentabilité) et SPI = EV / PV (tenue des délais) ; coût à terminaison EAC = BAC / CPI
 *    en cas de dépassement (CPI < 1), sinon coût réel + reste du budget.
 *
 * Les alertes de consommation (seuils réglés par l'administrateur) sont envoyées une fois par seuil aux responsables.
 */
class FinanceService {
	public function __construct(
		private PermissionService $permissions,
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private TimeEntryMapper $timeEntries,
		private AssignmentMapper $assignments,
		private ResourceMapper $resources,
		private MemberMapper $members,
		private PrincipalService $principals,
		private CospendService $cospend,
		private SettingsService $settings,
		private NotificationService $notifications,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	private function today(): string {
		return $this->time->getDateTime()->format('Y-m-d');
	}

	/** Part (0 à 1) d'une tâche qui devrait être faite à une date, selon ses dates de début et de fin */
	public static function plannedShare(?string $start, ?string $end, string $at): float {
		if (!$end) {
			return 0.0;
		}
		$start = $start ?: $end;
		if ($at < $start) {
			return 0.0;
		}
		if ($at >= $end) {
			return 1.0;
		}
		$s = SchedulingService::toDay($start);
		$e = SchedulingService::toDay($end);
		$n = SchedulingService::toDay($at);
		return $e > $s ? max(0.0, min(1.0, ($n - $s + 1) / ($e - $s + 1))) : 1.0;
	}

	/**
	 * Indicateurs à partir des totaux.
	 *
	 * @return array{cpi: ?float, spi: ?float, eac: float, etc: float, vac: float, consumed: ?float}
	 */
	public static function indicators(float $bac, float $pv, float $ev, float $ac): array {
		$cpi = $ac > 0 ? $ev / $ac : null;
		$spi = $pv > 0 ? $ev / $pv : null;
		// Prudence : un dépassement (CPI < 1) est extrapolé au reste du projet ; une économie ne l'est pas
		// (prévision = coût réel + reste du budget), ni un projet sans dépense ou sans avancement
		$eac = $cpi !== null && $cpi > 0.05 && $cpi < 1 ? $bac / $cpi : $ac + max(0.0, $bac - $ev);
		$eac = max($eac, $ac);
		return [
			'cpi' => $cpi !== null ? round($cpi, 2) : null,
			'spi' => $spi !== null ? round($spi, 2) : null,
			'eac' => round($eac, 2),
			'etc' => round(max(0.0, $eac - $ac), 2),
			'vac' => round($bac - $eac, 2),
			'consumed' => $bac > 0 ? round($ac / $bac * 100, 1) : null,
		];
	}

	/** Taux horaires des personnes (identifiant Nextcloud → taux) et des ressources (identifiant → taux) */
	private function rates(): array {
		$byUser = [];
		$byResource = [];
		foreach ($this->resources->findAll() as $r) {
			$rate = (float)$r->getCostRate();
			$byResource[(int)$r->getId()] = $rate;
			if ($r->getUserId()) {
				$byUser[(string)$r->getUserId()] = $rate;
			}
		}
		return [$byUser, $byResource];
	}

	/**
	 * Calcul complet pour un projet (sans contrôle d'accès).
	 */
	public function compute(Project $project, ?string $from = null, ?string $to = null): array {
		$today = $this->today();
		$pid = (int)$project->getId();
		[$userRates, $resourceRates] = $this->rates();
		$tasks = $this->taskMapper->findByProject($pid);
		$byId = [];
		foreach ($tasks as $t) {
			$byId[(int)$t->getId()] = $t;
		}
		$assign = [];
		foreach ($tasks === [] ? [] : $this->assignments->findByIn('task_id', array_keys($byId)) as $a) {
			$assign[(int)$a->getTaskId()][] = $a;
		}
		$knownRates = array_values(array_filter($resourceRates, static fn ($r) => $r > 0));
		$defaultRate = $knownRates !== [] ? array_sum($knownRates) / count($knownRates) : 0.0;

		// Coût réel par tâche et par semaine (courbe)
		$entries = $this->timeEntries->findForProject($pid);
		$acTask = [];
		$acByDate = [];
		$hours = 0.0;
		$billable = 0.0;
		$periodBillable = 0.0;
		$missingRates = [];
		foreach ($entries as $e) {
			$uid = (string)$e->getUserId();
			$rate = $userRates[$uid] ?? 0.0;
			if ($rate <= 0) {
				$missingRates[$uid] = true;
			}
			$cost = (float)$e->getHours() * $rate;
			$acTask[(int)$e->getTaskId()] = ($acTask[(int)$e->getTaskId()] ?? 0) + $cost;
			$acByDate[(string)$e->getDate()] = ($acByDate[(string)$e->getDate()] ?? 0) + $cost;
			$hours += (float)$e->getHours();
			if ($e->getBillable()) {
				$billable += (float)$e->getHours();
				if ((!$from || $e->getDate() >= $from) && (!$to || $e->getDate() <= $to)) {
					$periodBillable += (float)$e->getHours();
				}
			}
		}

		// Budget, valeurs planifiée et acquise des tâches « feuilles » (les phases regroupent)
		$isParent = [];
		foreach ($tasks as $t) {
			if ($t->getParentId()) {
				$isParent[(int)$t->getParentId()] = true;
			}
		}
		$rows = [];
		foreach ($tasks as $t) {
			$id = (int)$t->getId();
			if (isset($isParent[$id]) || $t->getType() === 'milestone' || $t->getStatus() === 'cancelled') {
				continue;
			}
			$rate = 0.0;
			$alloc = 0;
			foreach ($assign[$id] ?? [] as $a) {
				$rate += ($resourceRates[(int)$a->getResourceId()] ?? 0.0) * max(1, (int)$a->getAllocation());
				$alloc += max(1, (int)$a->getAllocation());
			}
			$rate = $alloc > 0 && $rate > 0 ? $rate / $alloc : $defaultRate;
			$bac = $t->getBudget() !== null ? (float)$t->getBudget() : (float)$t->getEstimatedHours() * $rate;
			$progress = $t->getStatus() === 'done' ? 1.0 : max(0, min(100, (int)$t->getProgress())) / 100;
			$rows[$id] = [
				'bac' => $bac,
				'pv' => $bac * self::plannedShare($t->getStartDate(), $t->getEndDate(), $today),
				'ev' => $bac * $progress,
				'ac' => $acTask[$id] ?? 0.0,
				'start' => $t->getStartDate(),
				'end' => $t->getEndDate(),
			];
		}
		// Coût des tâches retirées du calcul (phase, jalon, annulée) : compté dans le coût réel du projet
		$tasksBac = array_sum(array_column($rows, 'bac'));
		$sumPv = array_sum(array_column($rows, 'pv'));
		$sumEv = array_sum(array_column($rows, 'ev'));
		$labor = array_sum($acTask);
		$expenses = $project->getCospendProjectId() ? $this->cospend->getTotal($project) : 0.0;
		// Pièces sorties du stock pour le projet (rapports d'intervention, sorties manuelles)
		$parts = \OCP\Server::get(StockService::class)->projectCost($pid);
		$expenses += $parts;
		$ac = $labor + $expenses;

		// Budget du projet : s'il est saisi, valeurs planifiée et acquise rapportées à ce budget
		$bac = $project->getBudget() !== null && (float)$project->getBudget() > 0 ? (float)$project->getBudget() : $tasksBac;
		$scale = $tasksBac > 0 ? $bac / $tasksBac : 0.0;
		$pv = $sumPv * $scale;
		$ev = $sumEv * $scale;

		// Phases (tâches parentes) : agrégats de leurs sous-tâches
		$phases = [];
		foreach ($tasks as $t) {
			$id = (int)$t->getId();
			if (!isset($isParent[$id])) {
				continue;
			}
			$sum = ['bac' => 0.0, 'pv' => 0.0, 'ev' => 0.0, 'ac' => $acTask[$id] ?? 0.0];
			foreach ($this->descendants($id, $tasks) as $cid) {
				if (isset($rows[$cid])) {
					foreach (['bac', 'pv', 'ev', 'ac'] as $k) {
						$sum[$k] += $rows[$cid][$k];
					}
				} else {
					$sum['ac'] += $acTask[$cid] ?? 0.0;
				}
			}
			$phaseBac = $t->getBudget() !== null ? (float)$t->getBudget() : $sum['bac'];
			$share = $sum['bac'] > 0 ? $phaseBac / $sum['bac'] : 0.0;
			$phases[] = [
				'id' => $id,
				'title' => $t->getTitle(),
				'manualBudget' => $t->getBudget() !== null,
				'bac' => round($phaseBac, 2),
				'pv' => round($sum['pv'] * $share, 2),
				'ev' => round($sum['ev'] * $share, 2),
				'ac' => round($sum['ac'], 2),
			] + self::indicators($phaseBac, $sum['pv'] * $share, $sum['ev'] * $share, $sum['ac']);
		}

		// Courbe en S : valeur planifiée et coût réel cumulés, par semaine, du début du projet à sa fin
		$curve = [];
		$starts = array_filter(array_merge([$project->getStartDate()], array_column($rows, 'start'), array_keys($acByDate)));
		$ends = array_filter(array_merge([$project->getEndDate()], array_column($rows, 'end'), [$today]));
		if ($starts !== [] && $ends !== []) {
			$first = new \DateTimeImmutable(min($starts));
			$first = $first->modify('-' . ((int)$first->format('N') - 1) . ' days');
			$last = max($ends);
			ksort($acByDate);
			$cumAc = 0.0;
			$dates = array_keys($acByDate);
			$i = 0;
			for ($d = $first, $n = 0; $d->format('Y-m-d') <= $last && $n < 260; $d = $d->modify('+7 days'), $n++) {
				$day = $d->modify('+6 days')->format('Y-m-d');
				$planned = 0.0;
				foreach ($rows as $r) {
					$planned += $r['bac'] * self::plannedShare($r['start'], $r['end'], $day);
				}
				while ($i < count($dates) && $dates[$i] <= $day) {
					$cumAc += $acByDate[$dates[$i]];
					$i++;
				}
				$curve[] = [
					'week' => $d->format('Y-m-d'),
					'pv' => round($planned * $scale, 2),
					// coût réel connu jusqu'à aujourd'hui ; les dépenses (non datées) comptées sur la semaine en cours
					'ac' => $d->format('Y-m-d') <= $today ? round($cumAc + ($day >= $today ? $expenses : 0.0), 2) : null,
				];
			}
		}

		$billingRate = $project->getBillingRate() !== null ? (float)$project->getBillingRate() : null;
		return [
			'projectId' => $pid,
			'currency' => $this->settings->get('currency'),
			'budget' => $project->getBudget(),
			'budgetSource' => $project->getBudget() !== null && (float)$project->getBudget() > 0 ? 'project' : 'tasks',
			'tasksBudget' => round($tasksBac, 2),
			'bac' => round($bac, 2),
			'pv' => round($pv, 2),
			'ev' => round($ev, 2),
			'ac' => round($ac, 2),
			'labor' => round($labor, 2),
			'expenses' => round($expenses, 2),
			'parts' => round($parts, 2),
			'hours' => round($hours, 2),
			'plannedProgress' => $bac > 0 ? round($pv / $bac * 100, 1) : null,
			'earnedProgress' => $bac > 0 ? round($ev / $bac * 100, 1) : null,
			'missingRates' => array_map(fn ($u) => $this->principals->getUserDisplayName((string)$u), array_keys($missingRates)),
			'phases' => $phases,
			'curve' => $curve,
			'billing' => [
				'rate' => $billingRate,
				'billableHours' => round($billable, 2),
				'amount' => $billingRate !== null ? round($billable * $billingRate, 2) : null,
				'from' => $from,
				'to' => $to,
				'periodHours' => round($periodBillable, 2),
				'periodAmount' => $billingRate !== null ? round($periodBillable * $billingRate, 2) : null,
			],
			'thresholds' => array_values(array_map('intval', (array)$this->settings->get('budget_alert_thresholds'))),
		] + self::indicators($bac, $pv, $ev, $ac);
	}

	/** @param Task[] $tasks @return int[] */
	private function descendants(int $id, array $tasks): array {
		$children = [];
		foreach ($tasks as $t) {
			if ((int)$t->getParentId() === $id) {
				$children[] = (int)$t->getId();
				array_push($children, ...$this->descendants((int)$t->getId(), $tasks));
			}
		}
		return $children;
	}

	public function forProject(int $projectId, string $userId, ?string $from = null, ?string $to = null): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$from = SchedulingService::isValidDate($from) ? $from : null;
		$to = SchedulingService::isValidDate($to) ? $to : null;
		$data = $this->compute($project, $from, $to);
		$data['canEdit'] = $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER);
		return $data;
	}

	/** Budget et taux de refacturation du projet (responsables) */
	public function update(int $projectId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		foreach (['budget' => 'setBudget', 'billingRate' => 'setBillingRate'] as $key => $setter) {
			if (!array_key_exists($key, $input)) {
				continue;
			}
			$v = $input[$key];
			if ($v === null || $v === '') {
				$project->$setter(null);
				continue;
			}
			$v = (float)str_replace(',', '.', (string)$v);
			if ($v < 0 || $v > 1e12) {
				throw new ValidationException('Montant invalide');
			}
			$project->$setter(round($v, 2));
		}
		$this->projectMapper->update($project);
		$this->checkAlerts($project);
		return $this->forProject($projectId, $userId);
	}

	/**
	 * Alertes de consommation du budget : une notification aux responsables par seuil franchi (réarmée si le budget
	 * est relevé), et une autre si la prévision à terminaison dépasse le budget.
	 */
	public function checkAlerts(Project $project): void {
		$f = $this->compute($project);
		if ($f['bac'] <= 0) {
			return;
		}
		$sent = array_filter(explode(',', (string)$project->getBudgetAlerts()));
		$kept = [];
		$new = [];
		foreach ($f['thresholds'] as $th) {
			$key = (string)$th;
			if ($f['consumed'] !== null && $f['consumed'] >= $th) {
				$kept[] = $key;
				if (!in_array($key, $sent, true)) {
					$new[] = $th;
				}
			}
		}
		$overrun = $f['vac'] < -0.005 * $f['bac'] && $f['ac'] > 0;
		if ($overrun) {
			$kept[] = 'eac';
		}
		$alertOverrun = $overrun && !in_array('eac', $sent, true);
		if ($kept !== $sent) {
			$project->setBudgetAlerts($kept !== [] ? implode(',', $kept) : null);
			$this->projectMapper->update($project);
		}
		if ($new === [] && !$alertOverrun) {
			return;
		}
		$managers = $this->principals->expandMembers(array_filter($this->members->findByProject((int)$project->getId()),
			static fn ($m) => $m->getRole() === PermissionService::ROLE_MANAGER));
		$managers[] = (string)$project->getOwnerId();
		$managers = array_values(array_unique(array_filter($managers)));
		$this->notifications->notify($managers, 'budget_alert', $project, null, '', [
			'threshold' => $new !== [] ? max($new) : null,
			'consumed' => $f['consumed'],
			'eac' => $f['eac'],
			'bac' => $f['bac'],
			'overrun' => $alertOverrun,
			'currency' => $f['currency'],
		]);
	}

	/** Tâche de fond : contrôle de tous les projets actifs */
	public function checkAll(): int {
		$n = 0;
		foreach ($this->projectMapper->findAll() as $p) {
			if ($p->getArchived() || in_array($p->getStatus(), ['completed', 'cancelled'], true)) {
				continue;
			}
			try {
				$this->checkAlerts($p);
				$n++;
			} catch (\Throwable $e) {
				$this->logger->warning('Alerte budgétaire (projet ' . $p->getId() . ') : ' . $e->getMessage());
			}
		}
		return $n;
	}
}
