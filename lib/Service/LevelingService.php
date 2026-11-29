<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AbsenceMapper;
use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Resource;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Nivellement de la charge : repère les périodes où une personne a plus de travail que sa capacité (absences
 * comprises) et propose, pour chacune, des solutions applicables en un clic :
 *
 *  - décaler une tâche dans sa marge (sans repousser la fin du projet), de quelques jours ;
 *  - la confier à un autre membre de l'équipe du projet, libre sur toute la durée de la tâche.
 *
 * Chaque proposition est simulée : on ne propose que ce qui réduit réellement le nombre de jours en surcharge, sans
 * en créer ailleurs.
 */
class LevelingService {
	private const MAX_SUGGESTIONS = 40;

	/** @var int[] */
	private array $working = [1, 2, 3, 4, 5];
	private int $fromDay = 0;
	private int $toDay = 0;

	public function __construct(
		private ResourceMapper $resources,
		private AssignmentMapper $assignments,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private AbsenceMapper $absences,
		private PermissionService $permissions,
		private SettingsService $settings,
		private PrincipalService $principals,
		private ITimeFactory $time,
	) {
	}

	private function isWorking(int $day): bool {
		return in_array(($day + 4) % 7, $this->working, true);
	}

	/** Jour décalé de $n jours ouvrés (un jour chômé de départ compte comme le jour ouvré suivant) */
	private function addWorking(int $day, int $n): int {
		while (!$this->isWorking($day)) {
			$day++;
		}
		while ($n > 0) {
			$day++;
			if ($this->isWorking($day)) {
				$n--;
			}
		}
		return $day;
	}

	/** @return int[] jours ouvrés d'une tâche (décalée de $shift jours ouvrés) dans la fenêtre d'analyse */
	private function days(int $start, int $end, int $shift = 0): array {
		if ($shift > 0) {
			$start = $this->addWorking($start, $shift);
			$end = $this->addWorking($end, $shift);
		}
		$out = [];
		for ($d = max($start, $this->fromDay); $d <= min($end, $this->toDay); $d++) {
			if ($this->isWorking($d)) {
				$out[] = $d;
			}
		}
		return $out;
	}

	/**
	 * @return array{suggestions: list<array>, overloads: list<array>, from: string, to: string}
	 */
	public function suggest(string $userId, ?int $projectId = null, int $horizon = 56): array {
		$horizon = max(7, min(180, $horizon));
		$today = $this->time->getDateTime()->format('Y-m-d');
		$this->fromDay = SchedulingService::toDay($today);
		$this->toDay = $this->fromDay + $horizon;
		$this->working = array_map('intval', (array)$this->settings->get('working_days')) ?: [1, 2, 3, 4, 5];
		$roles = $this->permissions->getRoles($userId);
		if ($projectId !== null && !isset($roles[$projectId])) {
			throw new ValidationException('Projet introuvable');
		}

		// Ressources, capacités et absences
		/** @var array<int, Resource> $res */
		$res = [];
		$byUser = [];
		foreach ($this->resources->findAll() as $r) {
			if ($r->getActive() !== false) {
				$res[(int)$r->getId()] = $r;
				if ($r->getUserId()) {
					$byUser[(string)$r->getUserId()] = (int)$r->getId();
				}
			}
		}
		$absent = [];
		foreach ($byUser === [] ? [] : $this->absences->findOverlapping($today, SchedulingService::fromDay($this->toDay), array_keys($byUser)) as $a) {
			if (in_array($a->getKind(), AbsenceService::INFORMATIVE, true)) {
				continue;
			}
			$rid = $byUser[(string)$a->getUserId()];
			for ($d = SchedulingService::toDay((string)$a->getStartDate()); $d <= SchedulingService::toDay((string)$a->getEndDate()); $d++) {
				$absent[$rid][$d] = true;
			}
		}

		// Charge de chaque affectation (même règle que le plan de charge)
		$assignments = $this->assignments->findByIn('resource_id', array_keys($res));
		$tasks = [];
		foreach ($this->taskMapper->findByIds(array_values(array_unique(array_map(static fn ($a) => (int)$a->getTaskId(), $assignments)))) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$byTask = [];
		foreach ($assignments as $a) {
			$byTask[(int)$a->getTaskId()][] = $a;
		}
		$items = [];
		$load = [];
		foreach ($assignments as $a) {
			$t = $tasks[(int)$a->getTaskId()] ?? null;
			$rid = (int)$a->getResourceId();
			if ($t === null || !$t->getStartDate() || !$t->getEndDate() || in_array($t->getStatus(), ['done', 'cancelled'], true) || $t->getType() !== 'task') {
				continue;
			}
			$ts = SchedulingService::toDay((string)$t->getStartDate());
			$te = SchedulingService::toDay((string)$t->getEndDate());
			if ($te < $this->fromDay || $ts > $this->toDay) {
				continue;
			}
			$capacity = (float)($res[$rid]->getCapacity() ?? 7.0);
			$perDay = $capacity * max(0, (int)$a->getAllocation()) / 100;
			if ($t->getEstimatedHours()) {
				$nb = max(1, SchedulingService::workingDaysBetween((string)$t->getStartDate(), (string)$t->getEndDate(), $this->working));
				$total = array_sum(array_map(static fn ($o) => max(0, (int)$o->getAllocation()), $byTask[(int)$t->getId()]));
				$share = $total > 0 ? max(0, (int)$a->getAllocation()) / $total : 1;
				$perDay = (float)$t->getEstimatedHours() * (1 - (int)$t->getProgress() / 100) * $share / $nb;
			}
			$items[] = ['rid' => $rid, 'taskId' => (int)$t->getId(), 'perDay' => $perDay, 'start' => $ts, 'end' => $te, 'allocation' => (int)$a->getAllocation()];
			foreach ($this->days($ts, $te) as $d) {
				$load[$rid][$d] = ($load[$rid][$d] ?? 0) + $perDay;
			}
		}
		$cap = static fn (int $rid) => (float)($res[$rid]->getCapacity() ?? 7.0);
		$isOver = static fn (int $rid, int $d, float $h) => $h > $cap($rid) + 0.01 || ($h > 0.01 && isset($absent[$rid][$d]));
		$overCount = function (int $rid, array $loads) use ($isOver): int {
			$n = 0;
			foreach ($loads as $d => $h) {
				if ($isOver($rid, (int)$d, (float)$h)) {
					$n++;
				}
			}
			return $n;
		};
		// Heures au-delà de la capacité (toute la charge d'un jour d'absence)
		$excess = function (int $rid, array $loads) use ($cap, $absent): float {
			$x = 0.0;
			foreach ($loads as $d => $h) {
				$x += isset($absent[$rid][(int)$d]) ? max(0.0, (float)$h) : max(0.0, (float)$h - $cap($rid));
			}
			return $x;
		};
		// Une simulation est retenue si elle retire au moins une demi-heure d'excès sans ajouter de jour en surcharge
		$better = static fn (array $before, array $after): bool => $after['excess'] < $before['excess'] - 0.5 && $after['days'] <= $before['days'];

		// Périodes de surcharge par personne
		$projects = [];
		foreach ($this->projectMapper->findByIds(array_keys($roles)) as $p) {
			$projects[(int)$p->getId()] = $p;
		}
		$overloads = [];
		foreach ($load as $rid => $days) {
			ksort($days);
			$periods = [];
			$current = null;
			foreach ($days as $d => $h) {
				if (!$isOver($rid, (int)$d, (float)$h)) {
					continue;
				}
				if ($current !== null && $this->workingGap($current['to'], (int)$d) <= 1) {
					$current['to'] = (int)$d;
					$current['days']++;
					$current['peak'] = max($current['peak'], $h);
				} else {
					if ($current !== null) {
						$periods[] = $current;
					}
					$current = ['from' => (int)$d, 'to' => (int)$d, 'days' => 1, 'peak' => $h];
				}
			}
			if ($current !== null) {
				$periods[] = $current;
			}
			if ($periods === []) {
				continue;
			}
			// Restreint au projet demandé : seulement les surcharges où il a une tâche
			$mine = array_filter($items, fn ($i) => $i['rid'] === $rid && ($projectId === null || (int)$tasks[$i['taskId']]->getProjectId() === $projectId));
			if ($mine === []) {
				continue;
			}
			$overloads[$rid] = $periods;
		}

		// Marges (jours) des tâches, par projet
		$floats = [];
		$floatOf = function (Task $t) use (&$floats, $userId): int {
			$pid = (int)$t->getProjectId();
			if (!isset($floats[$pid])) {
				try {
					$floats[$pid] = (array)(\OCP\Server::get(TaskService::class)->listForProject($pid, $userId)['float'] ?? []);
				} catch (\Throwable) {
					$floats[$pid] = [];
				}
			}
			return (int)($floats[$pid][(int)$t->getId()] ?? $floats[$pid][(string)$t->getId()] ?? 0);
		};

		$suggestions = [];
		$summary = [];
		foreach ($overloads as $rid => $periods) {
			$r = $res[$rid];
			$summary[] = [
				'resourceId' => $rid,
				'name' => (string)$r->getName(),
				'userId' => $r->getUserId(),
				'days' => array_sum(array_column($periods, 'days')),
				'excessHours' => round($excess($rid, $load[$rid] ?? []), 1),
				'periods' => array_map(static fn ($p) => ['from' => SchedulingService::fromDay($p['from']), 'to' => SchedulingService::fromDay($p['to']), 'days' => $p['days'], 'peak' => round($p['peak'], 1)], $periods),
			];
			foreach ($periods as $period) {
				$candidates = array_values(array_filter($items, function ($i) use ($rid, $period, $tasks, $roles, $projectId) {
					if ($i['rid'] !== $rid || $i['end'] < $period['from'] || $i['start'] > $period['to']) {
						return false;
					}
					$pid = (int)$tasks[$i['taskId']]->getProjectId();
					return in_array($roles[$pid] ?? null, [PermissionService::ROLE_MEMBER, PermissionService::ROLE_MANAGER], true)
						&& ($projectId === null || $pid === $projectId);
				}));
				usort($candidates, static fn ($a, $b) => [(int)$tasks[$a['taskId']]->getPriority(), -$a['perDay']] <=> [(int)$tasks[$b['taskId']]->getPriority(), -$b['perDay']]);
				foreach (array_slice($candidates, 0, 3) as $c) {
					$t = $tasks[$c['taskId']];
					$p = $projects[(int)$t->getProjectId()] ?? null;
					if ($p === null) {
						continue;
					}
					$base = [
						'resourceId' => $rid,
						'resourceName' => (string)$r->getName(),
						'period' => ['from' => SchedulingService::fromDay($period['from']), 'to' => SchedulingService::fromDay($period['to']), 'days' => $period['days'], 'peak' => round($period['peak'], 1), 'capacity' => $cap($rid)],
						'task' => [
							'id' => (int)$t->getId(), 'title' => $t->getTitle(), 'projectId' => (int)$p->getId(), 'projectName' => $p->getName(),
							'projectColor' => $p->getColor(), 'priority' => (int)$t->getPriority(), 'startDate' => $t->getStartDate(), 'endDate' => $t->getEndDate(),
							'hoursPerDay' => round($c['perDay'], 1),
						],
					];
					// 1) Décalage dans la marge : toutes les personnes de la tâche sont simulées
					$float = $floatOf($t);
					$people = array_filter($items, static fn ($i) => $i['taskId'] === $c['taskId']);
					$measure = function (array $loadsByRid) use ($overCount, $excess): array {
						$m = ['days' => 0, 'excess' => 0.0];
						foreach ($loadsByRid as $r2 => $l2) {
							$m['days'] += $overCount((int)$r2, $l2);
							$m['excess'] += $excess((int)$r2, $l2);
						}
						return $m;
					};
					$current = [];
					foreach ($people as $i) {
						$current[$i['rid']] = $load[$i['rid']] ?? [];
					}
					$before = $measure($current);
					$beforeOver = $before['days'];
					$best = null;
					// (une tâche déjà commencée ne se décale pas : on l'allonge)
					for ($k = 1; $c['start'] >= $this->fromDay && $k <= 30 && $this->addWorking($c['end'], $k) - $c['end'] <= $float; $k++) {
						$sims = $current;
						foreach ($people as $i) {
							foreach ($this->days($i['start'], $i['end']) as $d) {
								$sims[$i['rid']][$d] -= $i['perDay'];
							}
							foreach ($this->days($i['start'], $i['end'], $k) as $d) {
								$sims[$i['rid']][$d] = ($sims[$i['rid']][$d] ?? 0) + $i['perDay'];
							}
						}
						$after = $measure($sims);
						if ($better($before, $after) && ($best === null || $after['excess'] < $best['after']['excess'] - 0.01)) {
							$best = ['k' => $k, 'after' => $after];
							if ($after['excess'] < 0.01) {
								break;
							}
						}
					}
					if ($best !== null) {
						$newStart = SchedulingService::fromDay($this->addWorking($c['start'], $best['k']));
						$newEnd = SchedulingService::fromDay($this->addWorking($c['end'], $best['k']));
						$suggestions[] = $base + [
							'kind' => 'shift',
							'shiftDays' => $best['k'],
							'float' => $float,
							'gain' => $beforeOver - $best['after']['days'],
							'hoursSaved' => round($before['excess'] - $best['after']['excess'], 1),
							'patch' => ['startDate' => $newStart, 'endDate' => $newEnd],
						];
					}
					// 1 bis) Allongement dans la marge : même travail réparti sur plus de jours (tâche estimée en heures)
					if ($best === null && $t->getEstimatedHours() && count($people) === 1) {
						$nb = max(1, SchedulingService::workingDaysBetween((string)$t->getStartDate(), (string)$t->getEndDate(), $this->working));
						$stretch = null;
						for ($k = 1; $k <= 30 && $this->addWorking($c['end'], $k) - $c['end'] <= $float; $k++) {
							$sim = $load[$rid] ?? [];
							foreach ($this->days($c['start'], $c['end']) as $d) {
								$sim[$d] -= $c['perDay'];
							}
							$newEnd = $this->addWorking($c['end'], $k);
							$per = $c['perDay'] * $nb / ($nb + $k);
							foreach ($this->days($c['start'], $newEnd) as $d) {
								$sim[$d] = ($sim[$d] ?? 0) + $per;
							}
							$after = ['days' => $overCount($rid, $sim), 'excess' => $excess($rid, $sim)];
							if ($better($before, $after) && ($stretch === null || $after['excess'] < $stretch['after']['excess'] - 0.01)) {
								$stretch = ['k' => $k, 'after' => $after, 'per' => $per, 'end' => $newEnd];
								if ($after['excess'] < 0.01) {
									break;
								}
							}
						}
						if ($stretch !== null) {
							$suggestions[] = $base + [
								'kind' => 'stretch',
								'extraDays' => $stretch['k'],
								'hoursPerDayAfter' => round($stretch['per'], 1),
								'float' => $float,
								'gain' => $beforeOver - $stretch['after']['days'],
								'hoursSaved' => round($before['excess'] - $stretch['after']['excess'], 1),
								'patch' => ['endDate' => SchedulingService::fromDay($stretch['end'])],
							];
						}
					}
					// 2) Réaffectation à un membre libre de l'équipe du projet
					$taskDays = array_values(array_filter($this->days($c['start'], $c['end']), fn ($d) => $d >= $this->fromDay));
					$alternative = null;
					foreach ($res as $oid => $o) {
						if ($oid === $rid || !$o->getUserId() || $o->getType() !== 'person') {
							continue;
						}
						if (array_filter($byTask[$c['taskId']] ?? [], static fn ($a) => (int)$a->getResourceId() === $oid) !== []) {
							continue;
						}
						if (!in_array($this->permissions->getRole($p, (string)$o->getUserId()), [PermissionService::ROLE_MEMBER, PermissionService::ROLE_MANAGER], true)) {
							continue;
						}
						$peak = 0.0;
						$fits = true;
						foreach ($taskDays as $d) {
							$h = ($load[$oid][$d] ?? 0) + $c['perDay'];
							if (isset($absent[$oid][$d]) || $h > $cap($oid) + 0.01) {
								$fits = false;
								break;
							}
							$peak = max($peak, $h / max(0.1, $cap($oid)));
						}
						if ($fits && ($alternative === null || $peak < $alternative['peak'])) {
							$alternative = ['rid' => $oid, 'peak' => $peak];
						}
					}
					if ($alternative !== null) {
						$sim = $load[$rid] ?? [];
						foreach ($this->days($c['start'], $c['end']) as $d) {
							$sim[$d] -= $c['perDay'];
						}
						$gain = $overCount($rid, $load[$rid] ?? []) - $overCount($rid, $sim);
						$saved = $excess($rid, $load[$rid] ?? []) - $excess($rid, $sim);
						if ($saved > 0.5) {
							$o = $res[$alternative['rid']];
							$assignees = [];
							foreach ($byTask[$c['taskId']] as $a) {
								if ((int)$a->getResourceId() !== $rid) {
									$assignees[] = ['resourceId' => (int)$a->getResourceId(), 'allocation' => (int)$a->getAllocation()];
								}
							}
							$assignees[] = ['userId' => (string)$o->getUserId(), 'allocation' => $c['allocation']];
							$suggestions[] = $base + [
								'kind' => 'reassign',
								'toUserId' => (string)$o->getUserId(),
								'toName' => (string)$o->getName(),
								'toLoad' => (int)round($alternative['peak'] * 100),
								'gain' => $gain,
								'hoursSaved' => round($saved, 1),
								'patch' => ['assignees' => $assignees],
							];
						}
					}
					if (count($suggestions) >= self::MAX_SUGGESTIONS) {
						break 3;
					}
				}
			}
		}
		usort($summary, static fn ($a, $b) => $b['days'] <=> $a['days']);
		return [
			'from' => $today,
			'to' => SchedulingService::fromDay($this->toDay),
			'overloads' => $summary,
			'suggestions' => $suggestions,
		];
	}

	/** Nombre de jours ouvrés entre deux jours (exclu, inclus) */
	private function workingGap(int $a, int $b): int {
		$n = 0;
		for ($d = $a + 1; $d <= $b; $d++) {
			if ($this->isWorking($d)) {
				$n++;
			}
		}
		return $n;
	}
}
