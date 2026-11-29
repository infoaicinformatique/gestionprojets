<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\AbsenceMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Db\TimeEntry;
use OCA\GestionProjets\Db\TimeEntryMapper;
use OCA\GestionProjets\Db\Timesheet;
use OCA\GestionProjets\Db\TimesheetMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Feuilles de temps hebdomadaires : chacun soumet sa semaine (saisies de toutes ses tâches), un valideur l'approuve
 * ou la renvoie avec un commentaire. Une semaine soumise ou validée est verrouillée : ses saisies ne peuvent plus être
 * ajoutées, modifiées ni supprimées (sauf réouverture par le valideur).
 */
class TimesheetService {
	public const DRAFT = 'draft';
	public const SUBMITTED = 'submitted';
	public const APPROVED = 'approved';
	public const REJECTED = 'rejected';

	public function __construct(
		private TimesheetMapper $mapper,
		private TimeEntryMapper $entries,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private ResourceMapper $resourceMapper,
		private AbsenceMapper $absenceMapper,
		private SettingsService $settings,
		private PrincipalService $principals,
		private INotificationManager $notifications,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	// ------------------------------------------------------------------ semaines

	/** Semaine ISO d'une date (« 2026-W48 ») */
	public static function weekOf(string $date): string {
		$d = new \DateTimeImmutable($date);
		return $d->format('o') . '-W' . $d->format('W');
	}

	/** @return array{0: string, 1: string} lundi et dimanche d'une semaine ISO */
	public static function bounds(string $week): array {
		if (!preg_match('/^(\d{4})-W(\d{2})$/', $week, $m) || (int)$m[2] < 1 || (int)$m[2] > 53) {
			throw new ValidationException('Semaine invalide');
		}
		$monday = (new \DateTimeImmutable())->setISODate((int)$m[1], (int)$m[2], 1);
		return [$monday->format('Y-m-d'), $monday->modify('+6 days')->format('Y-m-d')];
	}

	public static function shiftWeek(string $week, int $delta): string {
		[$monday] = self::bounds($week);
		return self::weekOf((new \DateTimeImmutable($monday))->modify(($delta >= 0 ? '+' : '') . (7 * $delta) . ' days')->format('Y-m-d'));
	}

	public function currentWeek(): string {
		return self::weekOf($this->time->getDateTime()->format('Y-m-d'));
	}

	private function find(string $userId, string $week): ?Timesheet {
		foreach ($this->mapper->findBy('user_id', $userId) as $t) {
			if ($t->getWeek() === $week) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * Saisie impossible : la semaine de cette date est soumise ou validée.
	 *
	 * @throws ValidationException
	 */
	public function assertEditable(string $userId, string $date): void {
		if (!SchedulingService::isValidDate($date)) {
			return;
		}
		$t = $this->find($userId, self::weekOf($date));
		if ($t !== null && in_array($t->getStatus(), [self::SUBMITTED, self::APPROVED], true)) {
			throw new ValidationException($t->getStatus() === self::APPROVED
				? 'Cette semaine est validée : ses temps ne peuvent plus être modifiés'
				: 'Cette semaine est soumise à validation : rappelez-la pour modifier ses temps');
		}
	}

	// ------------------------------------------------------------------ consultation

	/** Feuille de temps d'une semaine (la sienne, ou celle d'un autre pour un valideur) */
	public function week(string $actor, ?string $userId, string $week): array {
		$userId = $userId ?: $actor;
		if ($userId !== $actor && !$this->settings->canApproveTimesheets($actor)) {
			throw new ForbiddenException('Vous ne pouvez consulter que votre propre feuille de temps');
		}
		[$from, $to] = self::bounds($week);
		$sheet = $this->find($userId, $week);
		$entries = $this->entries->findForUser($userId, $from, $to);
		$tasks = [];
		foreach ($this->taskMapper->findByIds(array_values(array_unique(array_map(static fn (TimeEntry $e) => (int)$e->getTaskId(), $entries)))) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$projects = [];
		foreach ($this->projectMapper->findByIds(array_values(array_unique(array_map(static fn (TimeEntry $e) => (int)$e->getProjectId(), $entries)))) as $p) {
			$projects[(int)$p->getId()] = $p;
		}
		$days = [];
		for ($i = 0; $i < 7; $i++) {
			$days[] = (new \DateTimeImmutable($from))->modify("+$i days")->format('Y-m-d');
		}
		$rows = [];
		$byDay = array_fill_keys($days, 0.0);
		$total = 0.0;
		$billable = 0.0;
		foreach ($entries as $e) {
			$key = (int)$e->getTaskId();
			$p = $projects[(int)$e->getProjectId()] ?? null;
			$rows[$key] ??= [
				'taskId' => $key,
				'taskTitle' => isset($tasks[$key]) ? (string)$tasks[$key]->getTitle() : '?',
				'projectId' => (int)$e->getProjectId(),
				'projectName' => $p ? (string)$p->getName() : '?',
				'projectColor' => $p ? (string)$p->getColor() : null,
				'days' => array_fill_keys($days, 0.0),
				'entries' => [],
				'total' => 0.0,
			];
			$h = (float)$e->getHours();
			$rows[$key]['days'][(string)$e->getDate()] += $h;
			$rows[$key]['total'] += $h;
			$rows[$key]['entries'][] = $e->jsonSerialize();
			$byDay[(string)$e->getDate()] = ($byDay[(string)$e->getDate()] ?? 0) + $h;
			$total += $h;
			if ($e->getBillable()) {
				$billable += $h;
			}
		}
		usort($rows, static fn ($a, $b) => [$a['projectName'], $a['taskTitle']] <=> [$b['projectName'], $b['taskTitle']]);
		return [
			'week' => $week,
			'userId' => $userId,
			'displayName' => $this->principals->getUserDisplayName($userId),
			'from' => $from,
			'to' => $to,
			'days' => $days,
			'rows' => array_values($rows),
			'byDay' => array_map(static fn ($h) => round($h, 2), $byDay),
			'total' => round($total, 2),
			'billable' => round($billable, 2),
			'expected' => $this->expectedHours($userId, $from, $to),
			'status' => $sheet?->getStatus() ?? self::DRAFT,
			'id' => $sheet?->getId(),
			'submittedAt' => $sheet?->getSubmittedAt(),
			'decidedBy' => $sheet?->getDecidedBy(),
			'decidedByName' => $sheet?->getDecidedBy() ? $this->principals->getUserDisplayName($sheet->getDecidedBy()) : null,
			'decidedAt' => $sheet?->getDecidedAt(),
			'comment' => $sheet?->getComment(),
			'canApprove' => $this->settings->canApproveTimesheets($actor),
			'current' => $week === $this->currentWeek(),
		];
	}

	/** Heures attendues : jours ouvrés × heures par jour, moins les absences (hors astreintes) */
	public function expectedHours(string $userId, string $from, string $to): float {
		$hoursPerDay = (float)$this->settings->get('hours_per_day');
		$resource = $this->resourceMapper->findByUser($userId);
		if ($resource !== null && $resource->getCapacity()) {
			$hoursPerDay = (float)$resource->getCapacity();
		}
		$working = array_map('intval', (array)$this->settings->get('working_days'));
		$absent = [];
		foreach ($this->absenceMapper->findOverlapping($from, $to, [$userId]) as $a) {
			if (in_array($a->getKind(), AbsenceService::INFORMATIVE, true)) {
				continue;
			}
			for ($d = max($from, (string)$a->getStartDate()); $d <= min($to, (string)$a->getEndDate()); $d = (new \DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d')) {
				$absent[$d] = true;
			}
		}
		$hours = 0.0;
		for ($d = $from; $d <= $to; $d = (new \DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d')) {
			if (in_array((int)(new \DateTimeImmutable($d))->format('w'), $working, true) && !isset($absent[$d])) {
				$hours += $hoursPerDay;
			}
		}
		return round($hours, 2);
	}

	/** Mes dernières semaines (statut et total), pour l'historique */
	public function history(string $userId, int $weeks = 8): array {
		$out = [];
		$week = $this->currentWeek();
		for ($i = 0; $i < $weeks; $i++) {
			[$from, $to] = self::bounds($week);
			$sheet = $this->find($userId, $week);
			$total = array_sum(array_map(static fn (TimeEntry $e) => (float)$e->getHours(), $this->entries->findForUser($userId, $from, $to)));
			$out[] = ['week' => $week, 'from' => $from, 'total' => round($total, 2), 'status' => $sheet?->getStatus() ?? self::DRAFT, 'comment' => $sheet?->getComment()];
			$week = self::shiftWeek($week, -1);
		}
		return $out;
	}

	// ------------------------------------------------------------------ cycle de validation

	public function submit(string $userId, string $week, string $comment = ''): array {
		[$from, $to] = self::bounds($week);
		$sheet = $this->find($userId, $week) ?? new Timesheet();
		if (in_array($sheet->getStatus(), [self::SUBMITTED, self::APPROVED], true)) {
			throw new ValidationException('Cette semaine est déjà soumise');
		}
		if ($week > $this->currentWeek()) {
			throw new ValidationException('Une semaine à venir ne peut pas être soumise');
		}
		$total = array_sum(array_map(static fn (TimeEntry $e) => (float)$e->getHours(), $this->entries->findForUser($userId, $from, $to)));
		$sheet->setUserId($userId);
		$sheet->setWeek($week);
		$sheet->setStatus(self::SUBMITTED);
		$sheet->setHours(round($total, 2));
		$sheet->setSubmittedAt($this->time->getTime());
		$sheet->setComment(trim($comment) !== '' ? mb_substr(trim($comment), 0, 1000) : null);
		$sheet->setDecidedBy(null);
		$sheet->setDecidedAt(null);
		$sheet = $sheet->getId() === null ? $this->mapper->insert($sheet) : $this->mapper->update($sheet);
		$this->dismiss($sheet);
		$approvers = array_values(array_diff($this->settings->timesheetApprovers(), [$userId]));
		$this->notify($approvers, 'timesheet_submitted', $sheet, $userId);
		return $this->week($userId, $userId, $week);
	}

	/** Rappel d'une semaine soumise mais pas encore validée */
	public function recall(string $userId, string $week): array {
		$sheet = $this->find($userId, $week);
		if ($sheet === null || $sheet->getStatus() !== self::SUBMITTED) {
			throw new ValidationException('Seule une semaine soumise et pas encore validée peut être rappelée');
		}
		$sheet->setStatus(self::DRAFT);
		$this->mapper->update($sheet);
		$this->dismiss($sheet);
		return $this->week($userId, $userId, $week);
	}

	/**
	 * Décision du valideur : approve, reject (commentaire obligatoire) ou reopen (semaine validée rouverte).
	 */
	public function decide(string $actor, int $id, string $decision, string $comment = ''): array {
		if (!$this->settings->canApproveTimesheets($actor)) {
			throw new ForbiddenException('Vous ne validez pas les feuilles de temps');
		}
		try {
			$sheet = $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Feuille de temps introuvable');
		}
		$comment = trim($comment);
		switch ($decision) {
			case 'approve':
				if ($sheet->getStatus() !== self::SUBMITTED) {
					throw new ValidationException('Cette feuille n\'est pas en attente de validation');
				}
				$sheet->setStatus(self::APPROVED);
				break;
			case 'reject':
				if ($sheet->getStatus() !== self::SUBMITTED) {
					throw new ValidationException('Cette feuille n\'est pas en attente de validation');
				}
				if ($comment === '') {
					throw new ValidationException('Indiquez ce qui doit être corrigé');
				}
				$sheet->setStatus(self::REJECTED);
				break;
			case 'reopen':
				if ($sheet->getStatus() !== self::APPROVED) {
					throw new ValidationException('Seule une semaine validée peut être rouverte');
				}
				$sheet->setStatus(self::DRAFT);
				break;
			default:
				throw new ValidationException('Décision inconnue');
		}
		if ($comment !== '' || $decision !== 'approve') {
			$sheet->setComment($comment !== '' ? mb_substr($comment, 0, 1000) : $sheet->getComment());
		}
		$sheet->setDecidedBy($actor);
		$sheet->setDecidedAt($this->time->getTime());
		$this->mapper->update($sheet);
		$this->dismiss($sheet);
		if ($decision !== 'reopen' && $sheet->getUserId() !== $actor) {
			$this->notify([(string)$sheet->getUserId()], $decision === 'approve' ? 'timesheet_approved' : 'timesheet_rejected', $sheet, $actor);
		}
		return $this->week($actor, (string)$sheet->getUserId(), (string)$sheet->getWeek());
	}

	/**
	 * Tableau du valideur : feuilles en attente, et semaines non soumises des personnes ayant saisi du temps.
	 */
	public function approvals(string $actor, ?string $week = null): array {
		if (!$this->settings->canApproveTimesheets($actor)) {
			throw new ForbiddenException('Vous ne validez pas les feuilles de temps');
		}
		$pending = [];
		foreach ($this->mapper->findBy('status', self::SUBMITTED, 'week') as $s) {
			[$from, $to] = self::bounds((string)$s->getWeek());
			$pending[] = [
				'id' => (int)$s->getId(),
				'userId' => $s->getUserId(),
				'displayName' => $this->principals->getUserDisplayName($s->getUserId()),
				'week' => $s->getWeek(),
				'from' => $from,
				'hours' => (float)$s->getHours(),
				'expected' => $this->expectedHours((string)$s->getUserId(), $from, $to),
				'submittedAt' => $s->getSubmittedAt(),
				'comment' => $s->getComment(),
			];
		}
		// Semaine examinée (par défaut la précédente) : qui n'a pas encore soumis
		$week ??= self::shiftWeek($this->currentWeek(), -1);
		[$from, $to] = self::bounds($week);
		$totals = [];
		foreach ($this->entries->findForUser(null, $from, $to) as $e) {
			$totals[(string)$e->getUserId()] = ($totals[(string)$e->getUserId()] ?? 0) + (float)$e->getHours();
		}
		foreach ($this->resourceMapper->findAll() as $r) {
			if ($r->getType() === 'person' && $r->getUserId() && $r->getActive()) {
				$totals[(string)$r->getUserId()] ??= 0.0;
			}
		}
		$weekRows = [];
		foreach ($totals as $uid => $h) {
			$sheet = $this->find((string)$uid, $week);
			$weekRows[] = [
				'userId' => (string)$uid,
				'displayName' => $this->principals->getUserDisplayName((string)$uid),
				'hours' => round($h, 2),
				'expected' => $this->expectedHours((string)$uid, $from, $to),
				'status' => $sheet?->getStatus() ?? self::DRAFT,
				'id' => $sheet?->getId(),
			];
		}
		usort($weekRows, static fn ($a, $b) => strcasecmp($a['displayName'], $b['displayName']));
		return ['pending' => $pending, 'week' => $week, 'from' => $from, 'to' => $to, 'people' => $weekRows];
	}

	/**
	 * Export CSV (séparateur « ; », Excel) des saisies d'une période, avec le statut de chaque semaine.
	 */
	public function exportCsv(string $actor, string $from, string $to, bool $approvedOnly): string {
		if (!$this->settings->canApproveTimesheets($actor)) {
			throw new ForbiddenException('Vous ne validez pas les feuilles de temps');
		}
		if (!SchedulingService::isValidDate($from) || !SchedulingService::isValidDate($to) || $from > $to) {
			throw new ValidationException('Période invalide');
		}
		$entries = $this->entries->findForUser(null, $from, $to);
		$tasks = [];
		foreach ($this->taskMapper->findByIds(array_values(array_unique(array_map(static fn (TimeEntry $e) => (int)$e->getTaskId(), $entries)))) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$projects = [];
		foreach ($this->projectMapper->findByIds(array_values(array_unique(array_map(static fn (TimeEntry $e) => (int)$e->getProjectId(), $entries)))) as $p) {
			$projects[(int)$p->getId()] = $p;
		}
		$status = [];
		$labels = [self::DRAFT => 'non soumise', self::SUBMITTED => 'soumise', self::APPROVED => 'validée', self::REJECTED => 'à corriger'];
		$out = fopen('php://temp', 'r+');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, ['Semaine', 'Date', 'Identifiant', 'Personne', 'Projet', 'Code projet', 'Tâche', 'Heures', 'Facturable', 'Commentaire', 'Statut de la semaine'], ';', '"', '');
		foreach ($entries as $e) {
			$uid = (string)$e->getUserId();
			$week = self::weekOf((string)$e->getDate());
			$status[$uid . $week] ??= $this->find($uid, $week)?->getStatus() ?? self::DRAFT;
			if ($approvedOnly && $status[$uid . $week] !== self::APPROVED) {
				continue;
			}
			$p = $projects[(int)$e->getProjectId()] ?? null;
			fputcsv($out, [
				$week, $e->getDate(), $uid, $this->principals->getUserDisplayName($uid),
				$p?->getName() ?? '', $p?->getCode() ?? '', isset($tasks[(int)$e->getTaskId()]) ? $tasks[(int)$e->getTaskId()]->getTitle() : '',
				str_replace('.', ',', (string)round((float)$e->getHours(), 2)), $e->getBillable() ? 'oui' : 'non',
				(string)$e->getComment(), $labels[$status[$uid . $week]] ?? '',
			], ';', '"', '');
		}
		rewind($out);
		$csv = (string)stream_get_contents($out);
		fclose($out);
		return $csv;
	}

	/**
	 * Relance (tâche de fond, le lundi) : semaine précédente ni soumise ni validée, pour ceux qui ont saisi du temps ou
	 * qui ont des tâches affectées.
	 */
	public function sendReminders(): int {
		if (!$this->settings->get('timesheet_reminders')) {
			return 0;
		}
		$now = $this->time->getDateTime();
		if ((int)$now->format('N') !== 1 || (int)$now->format('G') < 9) {
			return 0;
		}
		$week = self::shiftWeek($this->currentWeek(), -1);
		[$from, $to] = self::bounds($week);
		$users = [];
		foreach ($this->entries->findForUser(null, $from, $to) as $e) {
			$users[(string)$e->getUserId()] = true;
		}
		$sent = 0;
		foreach (array_keys($users) as $uid) {
			$sheet = $this->find((string)$uid, $week);
			if ($sheet !== null && ($sheet->getRemindedAt() || in_array($sheet->getStatus(), [self::SUBMITTED, self::APPROVED], true))) {
				continue;
			}
			$sheet ??= new Timesheet();
			$sheet->setUserId((string)$uid);
			$sheet->setWeek($week);
			$sheet->setStatus($sheet->getStatus() ?? self::DRAFT);
			$sheet->setRemindedAt($this->time->getTime());
			$sheet = $sheet->getId() === null ? $this->mapper->insert($sheet) : $this->mapper->update($sheet);
			$this->notify([(string)$uid], 'timesheet_reminder', $sheet, '');
			$sent++;
		}
		return $sent;
	}

	// ------------------------------------------------------------------ notifications

	/** @param string[] $userIds */
	private function notify(array $userIds, string $subject, Timesheet $sheet, string $actor): void {
		foreach (array_unique($userIds) as $uid) {
			try {
				$n = $this->notifications->createNotification();
				$n->setApp(Application::APP_ID)
					->setUser($uid)
					->setDateTime($this->time->getDateTime())
					->setObject('timesheet', (string)$sheet->getId())
					->setSubject($subject, [
						'actor' => $actor,
						'userId' => $sheet->getUserId(),
						'week' => $sheet->getWeek(),
						'hours' => (float)$sheet->getHours(),
						'comment' => (string)$sheet->getComment(),
					]);
				$this->notifications->notify($n);
			} catch (\Throwable $e) {
				$this->logger->warning('Notification de feuille de temps impossible : ' . $e->getMessage());
			}
		}
	}

	private function dismiss(Timesheet $sheet): void {
		try {
			$n = $this->notifications->createNotification();
			$n->setApp(Application::APP_ID)->setObject('timesheet', (string)$sheet->getId());
			$this->notifications->markProcessed($n);
		} catch (\Throwable $e) {
			$this->logger->debug($e->getMessage());
		}
	}
}
