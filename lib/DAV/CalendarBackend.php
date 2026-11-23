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
use Sabre\VObject\Component\VCalendar;

/**
 * Accès aux données des projets pour l'intégration CalDAV.
 */
class CalendarBackend {
	private const STATUS = [
		'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée',
		'done' => 'Terminée', 'cancelled' => 'Annulée',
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
	 * Tâches datées du projet (les phases parentes incluses, affichées comme événements englobants).
	 *
	 * @return Task[]
	 */
	public function getTasks(Project $project): array {
		return array_values(array_filter(
			$this->taskMapper->findByProject((int)$project->getId()),
			static fn (Task $t) => $t->getStartDate() && $t->getEndDate() && $t->getStatus() !== 'cancelled',
		));
	}

	public function objectName(Task $task): string {
		return 'task-' . $task->getId() . '.ics';
	}

	public function etag(Task $task): string {
		return '"' . md5(implode('|', [$task->getTitle(), $task->getStartDate(), $task->getEndDate(), $task->getStatus(),
			$task->getProgress(), $task->getType(), $task->getUpdatedAt(), $task->getDescription()])) . '"';
	}

	public function toVCalendar(Project $project, Task $task): VCalendar {
		$host = parse_url($this->urlGenerator->getAbsoluteURL('/'), PHP_URL_HOST) ?: 'nextcloud';
		$url = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()]);
		$prefix = $task->getType() === 'milestone' ? '◆ ' : ($task->getStatus() === 'done' ? '✔ ' : '');
		$start = new \DateTimeImmutable((string)$task->getStartDate(), new \DateTimeZone('UTC'));
		$end = (new \DateTimeImmutable((string)$task->getEndDate(), new \DateTimeZone('UTC')))->modify('+1 day');
		$description = trim(($task->getDescription() ? $task->getDescription() . "\n\n" : '')
			. 'Statut : ' . (self::STATUS[$task->getStatus()] ?? $task->getStatus()) . ' · avancement ' . (int)$task->getProgress() . " %\n" . $url);

		$vcal = new VCalendar();
		$vcal->add('PRODID', '-//Nextcloud//Gestion de projets//FR');
		/** @var \Sabre\VObject\Component\VEvent $event */
		$event = $vcal->add('VEVENT', [
			'UID' => 'gestionprojets-task-' . $task->getId() . '@' . $host,
			'SUMMARY' => $prefix . $task->getTitle(),
			'DESCRIPTION' => $description,
			'URL' => $url,
			'CATEGORIES' => (string)$project->getName(),
			'TRANSP' => 'TRANSPARENT',
			'DTSTAMP' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
			'LAST-MODIFIED' => (new \DateTimeImmutable('@' . (int)$task->getUpdatedAt())),
		]);
		$event->add('DTSTART', $start, ['VALUE' => 'DATE']);
		$event->add('DTEND', $end, ['VALUE' => 'DATE']);
		return $vcal;
	}

	/**
	 * Applique une modification faite depuis un client d'agenda (déplacement, redimensionnement, renommage).
	 */
	public function applyChange(Task $task, string $uid, string $data): void {
		$vcal = \Sabre\VObject\Reader::read($data);
		$event = $vcal->VEVENT ?? null;
		if ($event === null) {
			throw new \InvalidArgumentException('Événement attendu');
		}
		$changes = [];
		if (isset($event->DTSTART)) {
			$start = $event->DTSTART->getDateTime()->format('Y-m-d');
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
			$title = trim(preg_replace('/^(◆|✔)\s*/u', '', (string)$event->SUMMARY) ?? '');
			if ($title !== '' && $title !== $task->getTitle()) {
				$changes['title'] = $title;
			}
		}
		$vcal->destroy();
		if ($changes !== []) {
			if (isset($changes['startDate']) && !isset($changes['endDate']) && SchedulingService::isValidDate($task->getEndDate())
				&& $changes['startDate'] > $task->getEndDate()) {
				$changes['endDate'] = $changes['startDate'];
			}
			$this->tasks->update((int)$task->getId(), $uid, $changes);
		}
	}

	/**
	 * Crée une tâche à partir d'un événement (titre, dates, description).
	 */
	public function createFromCalendar(Project $project, string $uid, string $data): void {
		$vcal = \Sabre\VObject\Reader::read($data);
		$event = $vcal->VEVENT ?? null;
		if ($event === null) {
			throw new \InvalidArgumentException('Événement attendu');
		}
		$start = isset($event->DTSTART) ? $event->DTSTART->getDateTime()->format('Y-m-d') : null;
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

	public function reloadTask(int $id): ?Task {
		try {
			return $this->taskMapper->find($id);
		} catch (\Throwable) {
			return null;
		}
	}
}
