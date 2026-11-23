<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\Calendar\ICalendarQuery;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\Constants;
use OCP\IConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;
use Sabre\VObject\Component\VCalendar;

/**
 * Réunions du projet (intégration Calendar).
 *
 * La réunion est un événement de l'agenda personnel de l'organisateur, avec les participants invités par
 * Nextcloud (iMIP) : chacun la reçoit dans son agenda. Le lien du projet dans la description la rattache au
 * projet ; la synthèse liste ainsi les prochaines réunions de l'utilisateur pour ce projet, qu'il en soit
 * l'organisateur ou un invité.
 */
class MeetingService {
	public function __construct(
		private IManager $calendarManager,
		private PermissionService $permissions,
		private SettingsService $settings,
		private IUserManager $userManager,
		private IMailer $mailer,
		private IConfig $config,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('meetings_integration');
	}

	public function projectLink(Project $project): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
	}

	/**
	 * @param array{title?: string, start?: string, duration?: int, location?: string, agenda?: string, attendees?: list<string>, talk?: bool, timezone?: string} $input
	 * @return array{title: string, start: string, invited: int, calendar: string, noEmail: bool}
	 */
	public function create(int $projectId, string $userId, array $input): array {
		if (!$this->isAvailable()) {
			throw new ValidationException('Les réunions de projet ne sont pas activées');
		}
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$title = trim((string)($input['title'] ?? ''));
		if ($title === '') {
			throw new ValidationException('L\'objet de la réunion est obligatoire');
		}
		try {
			$tz = new \DateTimeZone((string)($input['timezone'] ?? '') ?: $this->config->getUserValue($userId, 'core', 'timezone', 'Europe/Paris'));
		} catch (\Throwable) {
			$tz = new \DateTimeZone('Europe/Paris');
		}
		$start = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string)($input['start'] ?? ''), $tz);
		if ($start === false) {
			throw new ValidationException('Date ou heure de début invalide');
		}
		$duration = max(5, min(24 * 60, (int)($input['duration'] ?? 60)));
		$end = $start->modify('+' . $duration . ' minutes');

		$calendar = $this->writableCalendar($userId);
		if ($calendar === null) {
			throw new ValidationException('Aucun agenda personnel modifiable pour enregistrer la réunion');
		}

		$organizer = $this->userManager->get($userId);
		$organizerEmail = $organizer?->getEMailAddress();
		$link = $this->projectLink($project);
		$description = trim((string)($input['agenda'] ?? ''));
		$lines = array_filter([$description, '', 'Projet : ' . $project->getName(), $link]);
		if (!empty($input['talk']) && $project->getTalkToken()) {
			$lines[] = 'Conversation Talk : ' . $this->urlGenerator->getAbsoluteURL('/index.php/call/' . $project->getTalkToken());
		}

		$vcal = new VCalendar(['PRODID' => '-//Nextcloud//Gestion de projets//FR']);
		$uid = 'gestionprojets-' . $projectId . '-' . bin2hex(random_bytes(8));
		/** @var \Sabre\VObject\Component\VEvent $event */
		$event = $vcal->add('VEVENT', [
			'UID' => $uid,
			'SUMMARY' => mb_substr($title, 0, 250),
			'DTSTART' => $start,
			'DTEND' => $end,
			'DESCRIPTION' => implode("\n", $lines),
			'CATEGORIES' => (string)$project->getName(),
			'URL' => $link,
			'STATUS' => 'CONFIRMED',
		]);
		$location = trim((string)($input['location'] ?? ''));
		if ($location === '' && !empty($input['talk']) && $project->getTalkToken()) {
			$location = $this->urlGenerator->getAbsoluteURL('/index.php/call/' . $project->getTalkToken());
		}
		if ($location !== '') {
			$event->add('LOCATION', mb_substr($location, 0, 250));
		}

		$invited = 0;
		$attendees = array_values(array_unique(array_filter(array_map('trim', (array)($input['attendees'] ?? [])),
			fn ($e) => $this->mailer->validateMailAddress($e) && strcasecmp($e, (string)$organizerEmail) !== 0)));
		if ($organizerEmail && $attendees !== []) {
			$event->add('ORGANIZER', 'mailto:' . $organizerEmail, ['CN' => $organizer->getDisplayName()]);
			$event->add('ATTENDEE', 'mailto:' . $organizerEmail, ['CN' => $organizer->getDisplayName(), 'PARTSTAT' => 'ACCEPTED', 'ROLE' => 'CHAIR']);
			foreach (array_slice($attendees, 0, 100) as $email) {
				$params = ['PARTSTAT' => 'NEEDS-ACTION', 'ROLE' => 'REQ-PARTICIPANT', 'RSVP' => 'TRUE'];
				$users = $this->userManager->getByEmail($email);
				if ($users !== []) {
					$params['CN'] = $users[0]->getDisplayName();
				}
				$event->add('ATTENDEE', 'mailto:' . $email, $params);
				$invited++;
			}
		}

		// Création par Nextcloud : les invitations partent par le serveur d'agenda (iMIP)
		$calendar->createFromString($uid . '.ics', $vcal->serialize());
		return [
			'title' => $title,
			'start' => $start->format(\DateTimeInterface::ATOM),
			'invited' => $organizerEmail ? $invited : 0,
			'calendar' => (string)$calendar->getDisplayName(),
			'noEmail' => !$organizerEmail && $attendees !== [],
		];
	}

	/**
	 * Réunions à venir du projet dans les agendas de l'utilisateur (organisateur ou invité), sur 90 jours.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function upcoming(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		if (!$this->isAvailable()) {
			return [];
		}
		$query = $this->calendarManager->newQuery('principals/users/' . $userId);
		$query->setSearchPattern($this->projectLink($project));
		$query->addSearchProperty(ICalendarQuery::SEARCH_PROPERTY_DESCRIPTION);
		$query->addType('VEVENT');
		$now = new \DateTimeImmutable('now');
		$query->setTimerangeStart($now->modify('-2 hours'));
		$query->setTimerangeEnd($now->modify('+90 days'));
		$query->setLimit(50);
		$out = [];
		$seen = [];
		try {
			$results = $this->calendarManager->searchForPrincipal($query);
		} catch (\Throwable $e) {
			$this->logger->warning('Recherche des réunions impossible : ' . $e->getMessage());
			return [];
		}
		foreach ($results as $row) {
			$obj = $row['objects'][0] ?? null;
			if (!is_array($obj)) {
				continue;
			}
			$uid = (string)($obj['UID'][0] ?? $row['uid'] ?? '');
			$start = $obj['DTSTART'][0] ?? null;
			if (!$start instanceof \DateTimeInterface || isset($seen[$uid])) {
				continue;
			}
			$seen[$uid] = true;
			$end = $obj['DTEND'][0] ?? null;
			// Chaque participant : [adresse, paramètres] ; l'organisateur n'est pas compté
			$o = $obj['ORGANIZER'][0] ?? '';
			$organizer = (string)(is_array($o) ? ($o[0] ?? '') : $o);
			$attendees = array_filter((array)($obj['ATTENDEE'] ?? []), static fn ($a) => strcasecmp((string)(is_array($a) ? ($a[0] ?? '') : $a), $organizer) !== 0);
			$href = '/remote.php/dav/calendars/' . $userId . '/' . ($row['calendar-uri'] ?? '') . '/' . ($row['uri'] ?? '');
			$out[] = [
				'uid' => $uid,
				'title' => (string)($obj['SUMMARY'][0] ?? '(sans objet)'),
				'start' => $start->format(\DateTimeInterface::ATOM),
				'end' => $end instanceof \DateTimeInterface ? $end->format(\DateTimeInterface::ATOM) : null,
				'location' => (string)($obj['LOCATION'][0] ?? ''),
				'attendees' => count($attendees),
				'organizer' => preg_replace('/^mailto:/i', '', $organizer),
				'url' => $this->urlGenerator->getAbsoluteURL('/index.php/apps/calendar/edit/' . base64_encode($href)),
			];
		}
		usort($out, static fn ($a, $b) => strcmp($a['start'], $b['start']));
		return $out;
	}

	/**
	 * Agenda personnel modifiable de l'utilisateur (« Personnel » de préférence).
	 */
	private function writableCalendar(string $userId): ?ICreateFromString {
		$best = null;
		foreach ($this->calendarManager->getCalendarsForPrincipal('principals/users/' . $userId) as $cal) {
			if (!$cal instanceof ICreateFromString || !($cal->getPermissions() & Constants::PERMISSION_CREATE)) {
				continue;
			}
			if (method_exists($cal, 'isDeleted') && $cal->isDeleted()) {
				continue;
			}
			if ($cal->getUri() === 'personal') {
				return $cal;
			}
			$best ??= $cal;
		}
		return $best;
	}
}
