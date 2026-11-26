<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\ChecklistItem;
use OCA\GestionProjets\Db\ChecklistItemMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Tâches récurrentes (contrôles mensuels, réunions hebdomadaires, maintenance…) : quand une occurrence est terminée,
 * la suivante est créée avec les mêmes informations (description, priorité, étiquettes, affectations, liste de
 * contrôle décochée), ses dates décalées de la période. La répétition s'arrête à la date de fin éventuelle.
 */
class RecurrenceService {
	public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

	public function __construct(
		private TaskMapper $taskMapper,
		private ChecklistItemMapper $checklistMapper,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Date suivante (AAAA-MM-JJ). Un 31 suivi d'un mois de 30 jours donne le 30 (dernier jour du mois), puis on revient
	 * au 31 quand le mois le permet : l'ancre est le jour du mois d'origine.
	 */
	public static function next(string $date, string $frequency, int $interval = 1, ?int $anchorDay = null): string {
		$d = new \DateTimeImmutable(substr($date, 0, 10));
		$interval = max(1, $interval);
		switch ($frequency) {
			case 'daily':
				return $d->modify('+' . $interval . ' day')->format('Y-m-d');
			case 'weekly':
				return $d->modify('+' . (7 * $interval) . ' day')->format('Y-m-d');
			case 'monthly':
			case 'yearly':
				$months = $frequency === 'monthly' ? $interval : 12 * $interval;
				$first = $d->modify('first day of this month')->modify('+' . $months . ' month');
				$day = min($anchorDay ?? (int)$d->format('j'), (int)$first->format('t'));
				return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), $day)->format('Y-m-d');
		}
		throw new \InvalidArgumentException('Fréquence inconnue : ' . $frequency);
	}

	/**
	 * Dates de l'occurrence suivante (durée conservée), ou null si la répétition est terminée.
	 *
	 * @return array{start: ?string, end: ?string}|null
	 */
	public static function nextDates(?string $start, ?string $end, string $frequency, int $interval, ?string $until, string $today, ?int $anchorDay = null): ?array {
		$ref = $end ?: $start ?: $today;
		$newRef = self::next($ref, $frequency, $interval, $anchorDay);
		if ($until !== null && $until !== '' && $newRef > $until) {
			return null;
		}
		if ($start && $end) {
			$days = (int)round((strtotime($end . ' 12:00') - strtotime($start . ' 12:00')) / 86400);
			return ['start' => (new \DateTimeImmutable($newRef))->modify('-' . $days . ' day')->format('Y-m-d'), 'end' => $newRef];
		}
		return ['start' => $start ? $newRef : null, 'end' => $end || !$start ? $newRef : null];
	}

	/**
	 * La tâche vient d'être terminée : création de l'occurrence suivante (une seule fois par occurrence).
	 */
	public function completed(Task $task, string $userId): ?int {
		$frequency = (string)$task->getRecurrence();
		if ($frequency === '' || !in_array($frequency, self::FREQUENCIES, true) || $task->getRecurrenceNextId()) {
			return null;
		}
		$today = $this->time->getDateTime()->format('Y-m-d');
		$ref = $task->getEndDate() ?: $task->getStartDate();
		$anchorDay = $task->getRecurrenceDay() ?: ($ref ? (int)substr($ref, 8, 2) : null);
		$dates = self::nextDates($task->getStartDate(), $task->getEndDate(), $frequency, (int)($task->getRecurrenceInterval() ?: 1),
			$task->getRecurrenceEnd(), $today, $anchorDay);
		if ($dates === null) {
			return null;
		}
		$tasks = \OCP\Server::get(TaskService::class);
		try {
			$detail = $tasks->getDetail((int)$task->getId(), $userId);
			$created = $tasks->create((int)$task->getProjectId(), $userId, array_filter([
				'title' => $task->getTitle(),
				'description' => $task->getDescription(),
				'type' => $task->getType(),
				'priority' => $task->getPriority(),
				'estimatedHours' => $task->getEstimatedHours(),
				'color' => $task->getColor(),
				'parentId' => $task->getParentId(),
				'startDate' => $dates['start'],
				'endDate' => $dates['end'],
				'labels' => $detail['labels'] ?? [],
				'assignees' => array_map(static fn ($a) => ['resourceId' => $a['resourceId'], 'allocation' => $a['allocation']], $detail['assignees'] ?? []),
				'recurrence' => $frequency,
				'recurrenceInterval' => $task->getRecurrenceInterval() ?: 1,
				'recurrenceEnd' => $task->getRecurrenceEnd(),
			], static fn ($v) => $v !== null));
		} catch (\Throwable $e) {
			$this->logger->warning('Occurrence suivante de la tâche ' . $task->getId() . ' non créée : ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
		$nextId = (int)$created['id'];
		if ($anchorDay !== null) {
			$next = $this->taskMapper->find($nextId);
			$next->setRecurrenceDay($anchorDay);
			$this->taskMapper->update($next);
		}
		foreach ($detail['checklistItems'] ?? [] as $i => $c) {
			$item = new ChecklistItem();
			$item->setTaskId($nextId);
			$item->setTitle((string)$c['title']);
			$item->setDone(false);
			$item->setSortOrder((int)($c['sortOrder'] ?? ($i + 1) * 10));
			$this->checklistMapper->insert($item);
		}
		$task->setRecurrenceNextId($nextId);
		$this->taskMapper->update($task);
		return $nextId;
	}
}
