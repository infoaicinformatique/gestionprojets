<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use OCA\DAV\CalDAV\Integration\ExternalCalendar;
use OCA\DAV\CalDAV\Integration\ICalendarProvider;
use OCA\GestionProjets\AppInfo\Application;

/**
 * Expose un agenda CalDAV par projet dans l'espace agenda de chaque membre
 * (applications Agenda et Tâches de Nextcloud, Thunderbird, DAVx⁵, iOS/macOS…).
 */
class CalendarPlugin implements ICalendarProvider {
	public function __construct(
		private CalendarBackend $backend,
	) {
	}

	public function getAppId(): string {
		return Application::APP_ID;
	}

	public function fetchAllForCalendarHome(string $principalUri): array {
		$uid = $this->backend->uidFromPrincipal($principalUri);
		if ($uid === null || !$this->backend->isEnabled()) {
			return [];
		}
		$calendars = [];
		if ($this->backend->myListEnabled()) {
			$calendars[] = new MyTasksCalendar($principalUri, $uid, $this->backend);
		}
		foreach ($this->backend->getProjects($uid) as $project) {
			$calendars[] = new ProjectCalendar($principalUri, 'project-' . $project->getId(), $project, $uid, $this->backend, 'VEVENT');
			if ($this->backend->tasksEnabled()) {
				$calendars[] = new ProjectCalendar($principalUri, 'tasks-' . $project->getId(), $project, $uid, $this->backend, 'VTODO');
			}
		}
		return $calendars;
	}

	public function hasCalendarInCalendarHome(string $principalUri, string $calendarUri): bool {
		return $this->getCalendarInCalendarHome($principalUri, $calendarUri) !== null;
	}

	public function getCalendarInCalendarHome(string $principalUri, string $calendarUri): ?ExternalCalendar {
		$uid = $this->backend->uidFromPrincipal($principalUri);
		if ($uid !== null && $calendarUri === MyTasksCalendar::URI && $this->backend->isEnabled() && $this->backend->myListEnabled()) {
			return new MyTasksCalendar($principalUri, $uid, $this->backend);
		}
		if ($uid === null || !$this->backend->isEnabled() || !preg_match('/^(project|tasks)-(\d+)$/', $calendarUri, $m)) {
			return null;
		}
		if ($m[1] === 'tasks' && !$this->backend->tasksEnabled()) {
			return null;
		}
		foreach ($this->backend->getProjects($uid) as $project) {
			if ((int)$project->getId() === (int)$m[2]) {
				return new ProjectCalendar($principalUri, $calendarUri, $project, $uid, $this->backend, $m[1] === 'tasks' ? 'VTODO' : 'VEVENT');
			}
		}
		return null;
	}
}
