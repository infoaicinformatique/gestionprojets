<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Absence;
use OCA\GestionProjets\Db\AbsenceMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Calendar\ICalendarQuery;
use OCP\Calendar\IManager as ICalendarManager;
use OCP\IConfig;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Absences (congés, formations, maladie…) et astreintes. Les absences réduisent la capacité dans le plan de charge
 * et sont signalées quand on affecte une tâche à une personne absente ; les astreintes sont informatives.
 *
 * Saisie par chacun (ou par les responsables des ressources pour toute l'équipe), ou importée de l'agenda Nextcloud
 * choisi dans les paramètres personnels (préférence gestionprojets / absence_calendar : uri d'un agenda, ou
 * « *keywords* » pour tous les agendas en ne gardant que les événements dont le titre évoque une absence).
 */
class AbsenceService {
	public const KINDS = ['leave', 'training', 'sick', 'oncall', 'other'];
	/** Sans effet sur la capacité */
	public const INFORMATIVE = ['oncall'];
	private const KEYWORDS = '/\b(cong[ée]s?|cp|rtt|vacances?|absen(t|te|ce)|formation|maladie|arr[êe]t|récup|recup|astreinte|off)\b/iu';

	public function __construct(
		private AbsenceMapper $mapper,
		private MemberMapper $memberMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private ResourceService $resources,
		private ICalendarManager $calendarManager,
		private IConfig $config,
		private IUserManager $userManager,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Absences d'une période (toute l'équipe : dates et type ; la note n'est visible que de l'intéressé et des
	 * responsables des ressources).
	 */
	public function list(string $userId, string $from, string $to, ?array $userIds = null): array {
		if (!self::isDate($from) || !self::isDate($to)) {
			throw new ValidationException('Période invalide');
		}
		$manager = $this->resources->canManage($userId);
		return array_map(fn (Absence $a) => $this->serialize($a, $manager || $a->getUserId() === $userId), $this->mapper->findOverlapping($from, $to, $userIds));
	}

	public function create(string $actor, array $input): array {
		$target = (string)($input['userId'] ?? $actor) ?: $actor;
		$this->requireEditable($actor, $target);
		if (!$this->userManager->userExists($target)) {
			throw new ValidationException('Utilisateur inconnu');
		}
		$a = new Absence();
		$a->setUserId($target);
		$a->setSource('manual');
		$a->setCreatedBy($actor);
		$a->setCreatedAt($this->time->getTime());
		$this->apply($a, $input);
		return $this->serialize($this->mapper->insert($a), true);
	}

	public function update(int $id, string $actor, array $input): array {
		$a = $this->find($id);
		$this->requireEditable($actor, (string)$a->getUserId());
		$this->apply($a, $input);
		return $this->serialize($this->mapper->update($a), true);
	}

	public function delete(int $id, string $actor): void {
		$a = $this->find($id);
		$this->requireEditable($actor, (string)$a->getUserId());
		$this->mapper->delete($a);
	}

	/**
	 * Disponibilité de l'équipe d'un projet sur une période : absences de chacun et charge déjà prévue, pour proposer
	 * un remplaçant à une personne absente.
	 */
	public function availability(int $projectId, string $userId, string $from, string $to): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		if (!self::isDate($from) || !self::isDate($to) || $to < $from) {
			throw new ValidationException('Période invalide');
		}
		$team = $this->principals->expandMembers($this->memberMapper->findByProject($projectId));
		$team[] = (string)$project->getOwnerId();
		$team = array_values(array_unique(array_filter($team)));
		$absences = [];
		foreach ($this->mapper->findOverlapping($from, $to, $team) as $a) {
			if (!in_array($a->getKind(), self::INFORMATIVE, true)) {
				$absences[(string)$a->getUserId()][] = $this->serialize($a, false);
			}
		}
		$load = [];
		try {
			foreach ($this->resources->workload($userId, $from, $to)['resources'] as $r) {
				if (!empty($r['userId'])) {
					$load[(string)$r['userId']] = ['hours' => (float)$r['totalHours'], 'utilization' => (int)$r['utilization']];
				}
			}
		} catch (\Throwable $e) {
			$this->logger->info('Disponibilité : plan de charge indisponible : ' . $e->getMessage());
		}
		$out = [];
		foreach ($team as $uid) {
			$out[] = [
				'userId' => $uid,
				'displayName' => $this->principals->getUserDisplayName($uid),
				'absences' => $absences[$uid] ?? [],
				'available' => !isset($absences[$uid]),
				'hours' => $load[$uid]['hours'] ?? 0.0,
				'utilization' => $load[$uid]['utilization'] ?? 0,
			];
		}
		usort($out, static fn ($a, $b) => [!$a['available'], $a['utilization'], $a['displayName']] <=> [!$b['available'], $b['utilization'], $b['displayName']]);
		return $out;
	}

	// ---------------------------------------------------------------- agenda

	/** Agendas de l'utilisateur proposés pour l'import, et choix actuel */
	public function calendarSettings(string $userId): array {
		$calendars = [];
		try {
			foreach ($this->calendarManager->getCalendarsForPrincipal('principals/users/' . $userId) as $cal) {
				if (method_exists($cal, 'isDeleted') && $cal->isDeleted()) {
					continue;
				}
				$calendars[] = ['uri' => $cal->getUri(), 'name' => (string)($cal->getDisplayName() ?? $cal->getUri())];
			}
		} catch (\Throwable) {
		}
		return [
			'calendar' => $this->config->getUserValue($userId, Application::APP_ID, 'absence_calendar', ''),
			'calendars' => $calendars,
			'lastImport' => (int)$this->config->getUserValue($userId, Application::APP_ID, 'absence_import', '0') ?: null,
		];
	}

	public function saveCalendar(string $userId, string $calendar): array {
		$this->config->setUserValue($userId, Application::APP_ID, 'absence_calendar', mb_substr($calendar, 0, 255));
		if ($calendar === '') {
			// Plus d'import : les absences importées sont retirées
			foreach ($this->mapper->findImported($userId) as $a) {
				$this->mapper->delete($a);
			}
		} else {
			$this->import($userId);
		}
		return $this->calendarSettings($userId);
	}

	/**
	 * Importe (ou met à jour) les absences de l'agenda choisi, de 30 jours en arrière à un an en avant.
	 *
	 * @return int nombre d'absences importées
	 */
	public function import(string $userId): int {
		$calendar = $this->config->getUserValue($userId, Application::APP_ID, 'absence_calendar', '');
		if ($calendar === '') {
			return 0;
		}
		$query = $this->calendarManager->newQuery('principals/users/' . $userId);
		if ($calendar !== '*keywords*') {
			$query->addSearchCalendar($calendar);
		}
		$query->addType('VEVENT');
		$now = new \DateTimeImmutable('@' . $this->time->getTime());
		$query->setTimerangeStart($now->modify('-30 days'));
		$query->setTimerangeEnd($now->modify('+365 days'));
		$query->setLimit(500);
		try {
			$results = $this->calendarManager->searchForPrincipal($query);
		} catch (\Throwable $e) {
			$this->logger->warning('Import des absences de ' . $userId . ' impossible : ' . $e->getMessage());
			return 0;
		}
		$existing = [];
		foreach ($this->mapper->findImported($userId) as $a) {
			$existing[(string)$a->getSourceUid()] = $a;
		}
		$seen = [];
		foreach ($results as $row) {
			$obj = $row['objects'][0] ?? null;
			$start = is_array($obj) ? ($obj['DTSTART'][0] ?? null) : null;
			if (!$start instanceof \DateTimeInterface) {
				continue;
			}
			$summary = trim((string)($obj['SUMMARY'][0] ?? ''));
			if ($calendar === '*keywords*' && !preg_match(self::KEYWORDS, $summary)) {
				continue;
			}
			$end = $obj['DTEND'][0] ?? null;
			$allDay = !($start instanceof \DateTime || $start instanceof \DateTimeImmutable) || $start->format('His') === '000000';
			$startDate = $start->format('Y-m-d');
			$endDate = $end instanceof \DateTimeInterface
				// Fin exclusive d'un événement « journée entière » : la veille
				? ($allDay && $end->format('His') === '000000' && $end->format('Y-m-d') > $startDate ? (new \DateTimeImmutable($end->format('Y-m-d')))->modify('-1 day')->format('Y-m-d') : $end->format('Y-m-d'))
				: $startDate;
			$uid = (string)($obj['UID'][0] ?? $row['uid'] ?? '') . '|' . $startDate;
			$seen[$uid] = true;
			$a = $existing[$uid] ?? new Absence();
			$a->setUserId($userId);
			$a->setStartDate($startDate);
			$a->setEndDate(max($startDate, $endDate));
			$a->setKind(self::guessKind($summary));
			$a->setNote(mb_substr($summary, 0, 255) ?: null);
			$a->setSource('calendar');
			$a->setSourceUid(mb_substr($uid, 0, 255));
			if ($a->getId() === null) {
				$a->setCreatedBy($userId);
				$a->setCreatedAt($this->time->getTime());
				$this->mapper->insert($a);
			} else {
				$this->mapper->update($a);
			}
		}
		foreach ($existing as $uid => $a) {
			if (!isset($seen[$uid])) {
				$this->mapper->delete($a); // supprimé de l'agenda
			}
		}
		$this->config->setUserValue($userId, Application::APP_ID, 'absence_import', (string)$this->time->getTime());
		return count($seen);
	}

	/** Import quotidien pour tous ceux qui ont choisi un agenda */
	public function importAll(): void {
		$qb = \OCP\Server::get(\OCP\IDBConnection::class)->getQueryBuilder();
		$qb->select('userid')->from('preferences')
			->where($qb->expr()->eq('appid', $qb->createNamedParameter(Application::APP_ID)))
			->andWhere($qb->expr()->eq('configkey', $qb->createNamedParameter('absence_calendar')));
		$res = $qb->executeQuery();
		$users = [];
		while ($row = $res->fetch()) {
			$users[] = (string)$row['userid'];
		}
		$res->closeCursor();
		foreach ($users as $uid) {
			try {
				$this->import($uid);
			} catch (\Throwable $e) {
				$this->logger->warning('Import des absences de ' . $uid . ' : ' . $e->getMessage());
			}
		}
	}

	public static function guessKind(string $summary): string {
		return match (true) {
			(bool)preg_match('/formation|training|séminaire|seminaire/iu', $summary) => 'training',
			(bool)preg_match('/maladie|arr[êe]t|sick/iu', $summary) => 'sick',
			(bool)preg_match('/astreinte|on[- ]?call/iu', $summary) => 'oncall',
			default => 'leave',
		};
	}

	// ---------------------------------------------------------------- outils

	private function requireEditable(string $actor, string $target): void {
		if ($actor !== $target && !$this->resources->canManage($actor)) {
			throw new ForbiddenException('Seuls les responsables des ressources peuvent saisir les absences des autres');
		}
	}

	private function find(int $id): Absence {
		try {
			/** @var Absence $a */
			$a = $this->mapper->find($id);
			return $a;
		} catch (DoesNotExistException) {
			throw new NotFoundException('Absence introuvable');
		}
	}

	private function apply(Absence $a, array $input): void {
		if (array_key_exists('startDate', $input)) {
			$a->setStartDate(self::isDate($input['startDate']) ? (string)$input['startDate'] : throw new ValidationException('Date de début invalide'));
		}
		if (array_key_exists('endDate', $input)) {
			$a->setEndDate(self::isDate($input['endDate']) ? (string)$input['endDate'] : throw new ValidationException('Date de fin invalide'));
		}
		if (!$a->getStartDate() || !$a->getEndDate() || $a->getEndDate() < $a->getStartDate()) {
			throw new ValidationException('Période invalide');
		}
		if (array_key_exists('kind', $input) || !$a->getKind()) {
			$kind = (string)($input['kind'] ?? 'leave');
			$a->setKind(in_array($kind, self::KINDS, true) ? $kind : 'leave');
		}
		if (array_key_exists('note', $input)) {
			$a->setNote(trim((string)$input['note']) !== '' ? mb_substr(trim((string)$input['note']), 0, 255) : null);
		}
	}

	public function serialize(Absence $a, bool $withNote): array {
		return [
			'id' => (int)$a->getId(),
			'userId' => $a->getUserId(),
			'displayName' => $this->principals->getUserDisplayName($a->getUserId()),
			'startDate' => $a->getStartDate(),
			'endDate' => $a->getEndDate(),
			'kind' => $a->getKind(),
			'informative' => in_array($a->getKind(), self::INFORMATIVE, true),
			'note' => $withNote ? $a->getNote() : null,
			'source' => $a->getSource(),
		];
	}

	private static function isDate(mixed $v): bool {
		return is_string($v) && (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
	}
}
