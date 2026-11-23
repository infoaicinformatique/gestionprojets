<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

/**
 * Logique de planification pure (sans dépendance à Nextcloud) :
 * propagation des dépendances, détection de cycles et calcul du chemin critique.
 *
 * Les dates sont des chaînes Y-m-d, les intervalles sont inclusifs (une tâche du 1er au 1er dure 1 jour).
 * Types de dépendances : FS (fin → début), SS (début → début), FF (fin → fin), SF (début → fin).
 */
class SchedulingService {
	public const TYPES = ['FS', 'SS', 'FF', 'SF'];

	public static function toDay(string $date): int {
		$d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
		if ($d === false) {
			throw new \InvalidArgumentException('Date invalide : ' . $date);
		}
		return intdiv($d->getTimestamp(), 86400);
	}

	public static function fromDay(int $day): string {
		return gmdate('Y-m-d', $day * 86400);
	}

	public static function isValidDate(?string $date): bool {
		if ($date === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			return false;
		}
		[$y, $m, $d] = array_map('intval', explode('-', $date));
		return checkdate($m, $d, $y);
	}

	/**
	 * Nombre de jours ouvrés (inclusifs) entre deux dates.
	 *
	 * @param int[] $workingDays 0 = dimanche … 6 = samedi
	 */
	public static function workingDaysBetween(string $start, string $end, array $workingDays = [1, 2, 3, 4, 5]): int {
		$a = self::toDay($start);
		$b = self::toDay($end);
		if ($b < $a) {
			return 0;
		}
		$count = 0;
		for ($day = $a; $day <= $b; $day++) {
			// Le 01/01/1970 était un jeudi (4)
			if (in_array(($day + 4) % 7, $workingDays, true)) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Vérifie si l'ajout du lien pred → succ créerait un cycle.
	 *
	 * @param array<array{predecessorId:int, successorId:int}> $deps
	 */
	public function wouldCreateCycle(array $deps, int $predecessorId, int $successorId): bool {
		if ($predecessorId === $successorId) {
			return true;
		}
		$graph = [];
		foreach ($deps as $d) {
			$graph[$d['predecessorId']][] = $d['successorId'];
		}
		// Existe-t-il un chemin succ → … → pred ?
		$stack = [$successorId];
		$visited = [];
		while ($stack !== []) {
			$n = array_pop($stack);
			if ($n === $predecessorId) {
				return true;
			}
			if (isset($visited[$n])) {
				continue;
			}
			$visited[$n] = true;
			foreach ($graph[$n] ?? [] as $next) {
				$stack[] = $next;
			}
		}
		return false;
	}

	/**
	 * Décale les successeurs dont les contraintes ne sont plus respectées (décalage vers l'avant uniquement,
	 * en conservant la durée). Renvoie les nouvelles dates des tâches modifiées.
	 *
	 * @param array<int, array{start: ?string, end: ?string}> $tasks
	 * @param array<array{predecessorId:int, successorId:int, type:string, lagDays:int}> $deps
	 * @param int[] $changedIds tâches dont les dates viennent de changer
	 * @return array<int, array{start: string, end: string}>
	 */
	public function propagate(array $tasks, array $deps, array $changedIds): array {
		$bySource = [];
		foreach ($deps as $d) {
			$bySource[$d['predecessorId']][] = $d;
		}
		$queue = $changedIds;
		$updated = [];
		$guard = 0;
		$limit = max(100, count($tasks) * count($deps) + 10);
		while ($queue !== [] && $guard++ < $limit) {
			$predId = array_shift($queue);
			$pred = $tasks[$predId] ?? null;
			if ($pred === null || !self::isValidDate($pred['start']) || !self::isValidDate($pred['end'])) {
				continue;
			}
			$ps = self::toDay($pred['start']);
			$pe = self::toDay($pred['end']);
			foreach ($bySource[$predId] ?? [] as $d) {
				$sid = $d['successorId'];
				$succ = $tasks[$sid] ?? null;
				if ($succ === null || !self::isValidDate($succ['start']) || !self::isValidDate($succ['end'])) {
					continue;
				}
				$ss = self::toDay($succ['start']);
				$se = self::toDay($succ['end']);
				$lag = (int)$d['lagDays'];
				$shift = match ($d['type']) {
					'SS' => ($ps + $lag) - $ss,
					'FF' => ($pe + $lag) - $se,
					'SF' => ($ps + $lag) - $se,
					default => ($pe + 1 + $lag) - $ss,
				};
				if ($shift > 0) {
					$tasks[$sid]['start'] = self::fromDay($ss + $shift);
					$tasks[$sid]['end'] = self::fromDay($se + $shift);
					$updated[$sid] = ['start' => $tasks[$sid]['start'], 'end' => $tasks[$sid]['end']];
					$queue[] = $sid;
				}
			}
		}
		return $updated;
	}

	/**
	 * Calcule le chemin critique (tâches sans marge totale).
	 *
	 * @param array<int, array{start: ?string, end: ?string}> $tasks
	 * @param array<array{predecessorId:int, successorId:int, type:string, lagDays:int}> $deps
	 * @return array{critical: int[], float: array<int, int>}
	 */
	public function criticalPath(array $tasks, array $deps): array {
		$days = [];
		foreach ($tasks as $id => $t) {
			if (self::isValidDate($t['start']) && self::isValidDate($t['end'])) {
				$s = self::toDay($t['start']);
				$e = max($s, self::toDay($t['end']));
				$days[$id] = ['s' => $s, 'e' => $e, 'dur' => $e - $s + 1];
			}
		}
		if ($days === []) {
			return ['critical' => [], 'float' => []];
		}
		$deps = array_values(array_filter($deps, static fn ($d) => isset($days[$d['predecessorId']], $days[$d['successorId']])));
		$projectEnd = max(array_column($days, 'e'));

		// Ordre topologique (Kahn)
		$indeg = array_fill_keys(array_keys($days), 0);
		$out = [];
		foreach ($deps as $d) {
			$indeg[$d['successorId']]++;
			$out[$d['predecessorId']][] = $d;
		}
		$queue = array_keys(array_filter($indeg, static fn ($n) => $n === 0));
		$order = [];
		while ($queue !== []) {
			$n = array_shift($queue);
			$order[] = $n;
			foreach ($out[$n] ?? [] as $d) {
				if (--$indeg[$d['successorId']] === 0) {
					$queue[] = $d['successorId'];
				}
			}
		}

		// Passe arrière : date de fin au plus tard
		$lf = [];
		foreach (array_reverse($order) as $id) {
			$dur = $days[$id]['dur'];
			$late = $projectEnd;
			foreach ($out[$id] ?? [] as $d) {
				$sid = $d['successorId'];
				if (!isset($lf[$sid])) {
					continue;
				}
				$sLf = $lf[$sid];
				$sLs = $sLf - $days[$sid]['dur'] + 1;
				$lag = (int)$d['lagDays'];
				$c = match ($d['type']) {
					'SS' => $sLs - $lag + $dur - 1,
					'FF' => $sLf - $lag,
					'SF' => $sLf - $lag + $dur - 1,
					default => $sLs - 1 - $lag,
				};
				$late = min($late, $c);
			}
			$lf[$id] = $late;
		}

		$float = [];
		$critical = [];
		foreach ($lf as $id => $late) {
			$float[$id] = $late - $days[$id]['e'];
			if ($float[$id] <= 0) {
				$critical[] = $id;
			}
		}
		sort($critical);
		return ['critical' => $critical, 'float' => $float];
	}
}
