<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCA\GestionProjets\Service\SchedulingService;
use OCA\GestionProjets\Service\SettingsService;
use OCA\GestionProjets\Service\TaskService;
use OCP\IURLGenerator;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;

/**
 * Accès aux données des projets pour l'intégration CalDAV :
 *  - VEVENT : agenda du projet (une tâche datée = un événement sur sa durée) ;
 *  - VTODO  : liste de tâches du projet (application Tâches, clients de tâches CalDAV), avec hiérarchie.
 */
class CalendarBackend {
	private const STATUS = [
		'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée',
		'done' => 'Terminée', 'cancelled' => 'Annulée',
	];

	/** Statut de la tâche → STATUS iCalendar (VTODO) */
	private const TODO_STATUS = [
		'todo' => 'NEEDS-ACTION', 'in_progress' => 'IN-PROCESS', 'review' => 'IN-PROCESS', 'blocked' => 'IN-PROCESS',
		'done' => 'COMPLETED', 'cancelled' => 'CANCELLED',
	];

	public function __construct(
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private SettingsService $settings,
		private TaskService $tasks,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function isEnabled(): bool {
		return (bool)$this->settings->get('calendar_integration');
	}

	public function tasksEnabled(): bool {
		return (bool)$this->settings->get('tasks_integration');
	}

	public function uidFromPrincipal(string $principalUri): ?string {
		return str_starts_with($principalUri, 'principals/users/') ? substr($principalUri, strlen('principals/users/')) : null;
	}

	/**
	 * Projets non archivés dont l'utilisateur est membre.
	 *
	 * @return Project[]
	 */
	public function getProjects(string $uid): array {
		return array_values(array_filter(
			$this->projectMapper->findByIds($this->permissions->accessibleProjectIds($uid)),
			static fn (Project $p) => !$p->getArchived(),
		));
	}

	public function canEdit(Project $project, string $uid): bool {
		return !$project->getArchived() && $this->permissions->can($project, $uid, PermissionService::ROLE_MEMBER);
	}

	/**
	 * VEVENT : tâches datées non annulées. VTODO : toutes les tâches.
	 *
	 * @return Task[]
	 */
	public function getTasks(Project $project, string $component = 'VEVENT'): array {
		$all = $this->taskMapper->findByProject((int)$project->getId());
		if ($component === 'VTODO') {
			return $all;
		}
		return array_values(array_filter($all,
			static fn (Task $t) => $t->getStartDate() && $t->getEndDate() && $t->getStatus() !== 'cancelled'));
	}

	public function objectName(Task $task): string {
		return 'task-' . $task->getId() . '.ics';
	}

	public function etag(Task $task, string $component = 'VEVENT'): string {
		return '"' . md5(implode('|', [$component, $task->getTitle(), $task->getStartDate(), $task->getEndDate(), $task->getStatus(),
			$task->getProgress(), $task->getType(), $task->getUpdatedAt(), $task->getDescription(), $task->getPriority(),
			$task->getParentId()])) . '"';
	}

	private function host(): string {
		return parse_url($this->urlGenerator->getAbsoluteURL('/'), PHP_URL_HOST) ?: 'nextcloud';
	}

	public function todoUid(int $taskId): string {
		return 'gestionprojets-todo-' . $taskId . '@' . $this->host();
	}

	/**
	 * Priorité de la tâche (0 basse … 3 critique) ↔ PRIORITY iCalendar (1 haute … 9 basse).
	 */
	public static function toIcalPriority(int $p): int {
		return [0 => 9, 1 => 5, 2 => 3, 3 => 1][$p] ?? 5;
	}

	public static function fromIcalPriority(int $p): int {
		return match (true) {
			$p === 0 => 1,
			$p <= 2 => 3,
			$p <= 4 => 2,
			$p === 5 => 1,
			default => 0,
		};
	}

	public function toVCalendar(Project $project, Task $task, string $component = 'VEVENT', bool $hierarchy = true): VCalendar {
		$url = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()]);
		$vcal = new VCalendar();
		$vcal->PRODID = '-//Nextcloud//Gestion de projets//FR';
		$stamp = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$modified = new \DateTimeImmutable('@' . (int)$task->getUpdatedAt());

		if ($component === 'VTODO') {
			/** @var Component\VTodo $todo */
			$todo = $vcal->add('VTODO', [
				// UID distinct dans « Mes tâches de projet » : la même tâche figure aussi dans la liste du projet
				'UID' => $hierarchy ? $this->todoUid((int)$task->getId()) : 'gestionprojets-mytodo-' . $task->getId() . '@' . $this->host(),
				'SUMMARY' => (string)$task->getTitle(),
				'URL' => $url,
				'DTSTAMP' => $stamp,
				'LAST-MODIFIED' => $modified,
				'CREATED' => new \DateTimeImmutable('@' . (int)$task->getCreatedAt()),
				'STATUS' => self::TODO_STATUS[$task->getStatus()] ?? 'NEEDS-ACTION',
				'PERCENT-COMPLETE' => $task->getStatus() === 'done' ? 100 : (int)$task->getProgress(),
				'PRIORITY' => self::toIcalPriority((int)$task->getPriority()),
				'CATEGORIES' => (string)$project->getName(),
			]);
			if ($task->getDescription()) {
				$todo->add('DESCRIPTION', (string)$task->getDescription());
			}
			if ($task->getStartDate() && $task->getType() !== 'milestone') {
				$todo->add('DTSTART', new \DateTimeImmutable((string)$task->getStartDate(), new \DateTimeZone('UTC')), ['VALUE' => 'DATE']);
			}
			if ($task->getEndDate()) {
				$todo->add('DUE', new \DateTimeImmutable((string)$task->getEndDate(), new \DateTimeZone('UTC')), ['VALUE' => 'DATE']);
			}
			if ($task->getStatus() === 'done' && $task->getCompletedAt()) {
				$todo->add('COMPLETED', new \DateTimeImmutable('@' . (int)$task->getCompletedAt()));
			}
			if ($task->getParentId() && $hierarchy) {
				$todo->add('RELATED-TO', $this->todoUid((int)$task->getParentId()), ['RELTYPE' => 'PARENT']);
			}
			return $vcal;
		}

		$prefix = $task->getType() === 'milestone' ? '◆ ' : ($task->getStatus() === 'done' ? '✔ ' : '');
		$description = trim(($task->getDescription() ? $task->getDescription() . "\n\n" : '')
			. 'Statut : ' . (self::STATUS[$task->getStatus()] ?? $task->getStatus()) . ' · avancement ' . (int)$task->getProgress() . " %\n" . $url);
		/** @var Component\VEvent $event */
		$event = $vcal->add('VEVENT', [
			'UID' => 'gestionprojets-task-' . $task->getId() . '@' . $this->host(),
			'SUMMARY' => $prefix . $task->getTitle(),
			'DESCRIPTION' => $description,
			'URL' => $url,
			'CATEGORIES' => (string)$project->getName(),
			'TRANSP' => 'TRANSPARENT',
			'DTSTAMP' => $stamp,
			'LAST-MODIFIED' => $modified,
		]);
		// Avancement et statut, pour les agendas qui les affichent (webmail)
		if ($task->getType() !== 'milestone') {
			$event->add('X-GESTIONPROJETS-PROGRESS', (string)($task->getStatus() === 'done' ? 100 : (int)$task->getProgress()));
		}
		$event->add('X-GESTIONPROJETS-STATUS', (string)$task->getStatus());
		$event->add('DTSTART', new \DateTimeImmutable((string)$task->getStartDate(), new \DateTimeZone('UTC')), ['VALUE' => 'DATE']);
		$event->add('DTEND', (new \DateTimeImmutable((string)$task->getEndDate(), new \DateTimeZone('UTC')))->modify('+1 day'), ['VALUE' => 'DATE']);
		return $vcal;
	}

	private static function dateOf(DateTimeProperty $prop): string {
		return $prop->getDateTime()->format('Y-m-d');
	}

	/**
	 * Identifiant de tâche à partir d'un RELATED-TO (UID VTODO de l'application).
	 */
	private function taskIdFromUid(string $uid): ?int {
		return preg_match('/^gestionprojets-todo-(\d+)@/', $uid, $m) ? (int)$m[1] : null;
	}

	/**
	 * Modifications faites depuis un client d'agenda ou de tâches.
	 */
	public function applyChange(Task $task, string $uid, string $data, string $component = 'VEVENT', bool $hierarchy = true): void {
		$vcal = \Sabre\VObject\Reader::read($data);
		$changes = $component === 'VTODO' ? $this->todoChanges($task, $vcal, $hierarchy) : $this->eventChanges($task, $vcal);
		$vcal->destroy();
		if ($changes !== []) {
			$this->tasks->update((int)$task->getId(), $uid, $changes);
		}
	}

	private function eventChanges(Task $task, VCalendar $vcal): array {
		$event = $vcal->VEVENT ?? null;
		if ($event === null) {
			throw new \InvalidArgumentException('Événement attendu');
		}
		$changes = [];
		if (isset($event->DTSTART)) {
			$start = self::dateOf($event->DTSTART);
			$end = isset($event->DTEND)
				? $event->DTEND->getDateTime()->modify($event->DTEND->hasTime() ? '+0 day' : '-1 day')->format('Y-m-d')
				: $start;
			if ($end < $start) {
				$end = $start;
			}
			if ($start !== $task->getStartDate()) {
				$changes['startDate'] = $start;
			}
			if ($end !== $task->getEndDate()) {
				$changes['endDate'] = $end;
			}
		}
		if (isset($event->SUMMARY)) {
			// Sans le préfixe (◆ jalon, ✔ terminée) ni l'avancement affiché par certains agendas (« (60 %) »)
			$title = trim(preg_replace(['/^(◆|✔)\s*/u', '/\s\(\d{1,3} %\)$/u'], '', (string)$event->SUMMARY) ?? '');
			if ($title !== '' && $title !== $task->getTitle()) {
				$changes['title'] = $title;
			}
		}
		if (isset($changes['startDate']) && !isset($changes['endDate']) && SchedulingService::isValidDate($task->getEndDate())
			&& $changes['startDate'] > $task->getEndDate()) {
			$changes['endDate'] = $changes['startDate'];
		}
		return $changes;
	}

	private function todoChanges(Task $task, VCalendar $vcal, bool $hierarchy = true): array {
		$todo = $vcal->VTODO ?? null;
		if ($todo === null) {
			throw new \InvalidArgumentException('Tâche (VTODO) attendue');
		}
		$changes = [];
		$title = trim((string)($todo->SUMMARY ?? ''));
		if ($title !== '' && $title !== $task->getTitle()) {
			$changes['title'] = $title;
		}
		$description = isset($todo->DESCRIPTION) ? (string)$todo->DESCRIPTION : '';
		if ($description !== (string)$task->getDescription()) {
			$changes['description'] = $description !== '' ? $description : null;
		}
		$start = isset($todo->DTSTART) ? self::dateOf($todo->DTSTART) : null;
		$due = isset($todo->DUE) ? self::dateOf($todo->DUE) : null;
		if ($task->getType() === 'milestone') {
			$start = $due;
		} elseif ($start !== null && $due === null) {
			$due = $task->getEndDate() && $task->getEndDate() >= $start ? $task->getEndDate() : $start;
		} elseif ($due !== null && $start === null) {
			$start = $task->getStartDate() && $task->getStartDate() <= $due ? $task->getStartDate() : $due;
		}
		if ($start !== null && $due !== null && $due < $start) {
			$start = $due;
		}
		if ($start !== $task->getStartDate()) {
			$changes['startDate'] = $start;
		}
		if ($due !== $task->getEndDate()) {
			$changes['endDate'] = $due;
		}
		// Statut : on ne change le statut détaillé (en revue, bloquée…) que si la catégorie iCalendar change
		$icalStatus = strtoupper((string)($todo->STATUS ?? 'NEEDS-ACTION'));
		if (isset($todo->COMPLETED) && $icalStatus !== 'CANCELLED') {
			$icalStatus = 'COMPLETED';
		}
		if ($icalStatus !== (self::TODO_STATUS[$task->getStatus()] ?? '')) {
			$changes['status'] = match ($icalStatus) {
				'COMPLETED' => 'done',
				'CANCELLED' => 'cancelled',
				'IN-PROCESS' => 'in_progress',
				default => 'todo',
			};
		}
		if (isset($todo->{'PERCENT-COMPLETE'}) && ($changes['status'] ?? $task->getStatus()) !== 'done') {
			$percent = max(0, min(100, (int)(string)$todo->{'PERCENT-COMPLETE'}));
			if ($percent !== (int)$task->getProgress() && $percent < 100) {
				$changes['progress'] = $percent;
			}
		}
		if (isset($todo->PRIORITY)) {
			$priority = self::fromIcalPriority((int)(string)$todo->PRIORITY);
			if ($priority !== (int)$task->getPriority()) {
				$changes['priority'] = $priority;
			}
		}
		// Liste « Mes tâches » : sans hiérarchie, la phase de la tâche n'est pas modifiable
		$parentId = isset($todo->{'RELATED-TO'}) ? $this->taskIdFromUid((string)$todo->{'RELATED-TO'}) : null;
		if ($hierarchy && $parentId !== ($task->getParentId() ? (int)$task->getParentId() : null)) {
			$changes['parentId'] = $parentId;
		}
		return $changes;
	}

	/**
	 * Crée une tâche à partir d'un événement (agenda, « Créer un événement » de Mail)
	 * ou d'une tâche VTODO (application Tâches, sous-tâches comprises).
	 */
	public function createFromCalendar(Project $project, string $uid, string $data, string $component = 'VEVENT'): void {
		$vcal = \Sabre\VObject\Reader::read($data);
		if ($component === 'VTODO') {
			$todo = $vcal->VTODO ?? null;
			if ($todo === null) {
				throw new \InvalidArgumentException('Tâche (VTODO) attendue');
			}
			$due = isset($todo->DUE) ? self::dateOf($todo->DUE) : null;
			$start = isset($todo->DTSTART) ? self::dateOf($todo->DTSTART) : $due;
			if ($start !== null && $due === null) {
				$due = $start;
			}
			if ($start !== null && $due !== null && $due < $start) {
				$start = $due;
			}
			$input = [
				'title' => mb_substr(trim((string)($todo->SUMMARY ?? '')) ?: 'Nouvelle tâche', 0, 255),
				'description' => isset($todo->DESCRIPTION) ? (string)$todo->DESCRIPTION : null,
				'startDate' => $start,
				'endDate' => $due,
				'priority' => isset($todo->PRIORITY) ? self::fromIcalPriority((int)(string)$todo->PRIORITY) : 1,
				'parentId' => isset($todo->{'RELATED-TO'}) ? $this->taskIdFromUid((string)$todo->{'RELATED-TO'}) : null,
			];
			if (strtoupper((string)($todo->STATUS ?? '')) === 'COMPLETED') {
				$input['status'] = 'done';
			}
			$vcal->destroy();
			$this->tasks->create((int)$project->getId(), $uid, $input);
			return;
		}

		$event = $vcal->VEVENT ?? null;
		if ($event === null) {
			throw new \InvalidArgumentException('Événement attendu');
		}
		$start = isset($event->DTSTART) ? self::dateOf($event->DTSTART) : null;
		$end = $start;
		if (isset($event->DTEND)) {
			$end = $event->DTEND->getDateTime()->modify($event->DTEND->hasTime() ? '+0 day' : '-1 day')->format('Y-m-d');
		}
		if ($start !== null && ($end === null || $end < $start)) {
			$end = $start;
		}
		$title = trim((string)($event->SUMMARY ?? ''));
		$description = trim((string)($event->DESCRIPTION ?? ''));
		$vcal->destroy();
		$this->tasks->create((int)$project->getId(), $uid, [
			'title' => $title !== '' ? mb_substr($title, 0, 255) : 'Nouvelle tâche',
			'description' => $description !== '' ? $description : null,
			'startDate' => $start,
			'endDate' => $end,
		]);
	}

	public function myListEnabled(): bool {
		return $this->tasksEnabled() && (bool)$this->settings->get('tasks_my_list');
	}

	/**
	 * Tâches affectées à l'utilisateur dans ses projets non archivés : ouvertes, et terminées depuis
	 * moins de 30 jours (pour pouvoir les décocher).
	 *
	 * @return array{tasks: Task[], projects: array<int, Project>}
	 */
	public function getMyTasks(string $uid): array {
		$projects = [];
		foreach ($this->getProjects($uid) as $p) {
			$projects[(int)$p->getId()] = $p;
		}
		$ids = array_map(static fn (array $t) => (int)$t['id'], $this->tasks->mine($uid, true));
		$recent = time() - 30 * 86400;
		$tasks = array_values(array_filter($this->taskMapper->findByIds($ids), static fn (Task $t) =>
			isset($projects[(int)$t->getProjectId()]) && $t->getType() !== 'phase'
			&& (!in_array($t->getStatus(), ['done', 'cancelled'], true) || (int)$t->getCompletedAt() >= $recent || (int)$t->getUpdatedAt() >= $recent)));
		return ['tasks' => $tasks, 'projects' => $projects];
	}

	public function deleteTask(int $taskId, string $uid): void {
		$this->tasks->delete($taskId, $uid);
	}

	public function reloadTask(int $id): ?Task {
		try {
			return $this->taskMapper->find($id);
		} catch (\Throwable) {
			return null;
		}
	}
}
