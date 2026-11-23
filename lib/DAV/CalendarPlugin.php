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
		return array_map(
			fn ($project) => new ProjectCalendar($principalUri, 'project-' . $project->getId(), $project, $uid, $this->backend),
			$this->backend->getProjects($uid),
		);
	}

	public function hasCalendarInCalendarHome(string $principalUri, string $calendarUri): bool {
		return $this->getCalendarInCalendarHome($principalUri, $calendarUri) !== null;
	}

	public function getCalendarInCalendarHome(string $principalUri, string $calendarUri): ?ExternalCalendar {
		$uid = $this->backend->uidFromPrincipal($principalUri);
		if ($uid === null || !$this->backend->isEnabled() || !preg_match('/^project-(\d+)$/', $calendarUri, $m)) {
			return null;
		}
		foreach ($this->backend->getProjects($uid) as $project) {
			if ((int)$project->getId() === (int)$m[1]) {
				return new ProjectCalendar($principalUri, $calendarUri, $project, $uid, $this->backend);
			}
		}
		return null;
	}
}
