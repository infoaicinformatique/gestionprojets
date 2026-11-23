<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\IURLGenerator;

/**
 * Génère un flux iCalendar (RFC 5545) des tâches et jalons d'un projet,
 * pouvant être abonné dans l'application Agenda de Nextcloud ou tout client CalDAV.
 */
class CalendarService {
	public function __construct(
		private TaskMapper $taskMapper,
		private IURLGenerator $urlGenerator,
	) {
	}

	private static function escape(string $text): string {
		return str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\;", "\\,", "\\n", "\\n"], $text);
	}

	/**
	 * Découpe les lignes à 75 octets comme l'exige la RFC.
	 */
	public static function fold(string $line): string {
		$out = '';
		while (strlen($line) > 75) {
			$cut = 75;
			// Ne pas couper au milieu d'un caractère UTF-8
			while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
				$cut--;
			}
			$out .= substr($line, 0, $cut) . "\r\n ";
			$line = substr($line, $cut);
		}
		return $out . $line . "\r\n";
	}

	public function generate(Project $project): string {
		$host = parse_url($this->urlGenerator->getAbsoluteURL('/'), PHP_URL_HOST) ?: 'nextcloud';
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Nextcloud//Gestion de projets//FR',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escape((string)$project->getName()),
			'X-APPLE-CALENDAR-COLOR:' . $project->getColor(),
			'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
		];
		$stamp = gmdate('Ymd\THis\Z');
		if ($project->getStartDate() && $project->getEndDate()) {
			$lines = array_merge($lines, [
				'BEGIN:VEVENT',
				'UID:project-' . $project->getId() . '@' . $host,
				'DTSTAMP:' . $stamp,
				'DTSTART;VALUE=DATE:' . str_replace('-', '', (string)$project->getStartDate()),
				'DTEND;VALUE=DATE:' . gmdate('Ymd', strtotime($project->getEndDate() . ' +1 day UTC')),
				'SUMMARY:' . self::escape('📁 ' . $project->getName()),
				'TRANSP:TRANSPARENT',
				'END:VEVENT',
			]);
		}
		foreach ($this->taskMapper->findByProject((int)$project->getId()) as $t) {
			if (!$t->getStartDate() || !$t->getEndDate() || $t->getStatus() === 'cancelled') {
				continue;
			}
			$url = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $t->getId()]);
			$prefix = $t->getType() === 'milestone' ? '◆ ' : ($t->getStatus() === 'done' ? '✔ ' : '');
			$lines = array_merge($lines, [
				'BEGIN:VEVENT',
				'UID:task-' . $t->getId() . '@' . $host,
				'DTSTAMP:' . $stamp,
				'LAST-MODIFIED:' . gmdate('Ymd\THis\Z', (int)$t->getUpdatedAt()),
				'DTSTART;VALUE=DATE:' . str_replace('-', '', (string)$t->getStartDate()),
				'DTEND;VALUE=DATE:' . gmdate('Ymd', strtotime($t->getEndDate() . ' +1 day UTC')),
				'SUMMARY:' . self::escape($prefix . $t->getTitle()),
				'DESCRIPTION:' . self::escape(mb_substr((string)$t->getDescription(), 0, 2000)),
				'URL:' . $url,
				'CATEGORIES:' . self::escape((string)$project->getName()),
				'STATUS:' . ($t->getStatus() === 'done' ? 'CONFIRMED' : 'TENTATIVE'),
				'TRANSP:TRANSPARENT',
				'END:VEVENT',
			]);
		}
		$lines[] = 'END:VCALENDAR';
		return implode('', array_map([self::class, 'fold'], $lines));
	}
}
