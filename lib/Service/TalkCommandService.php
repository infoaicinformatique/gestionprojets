<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Commandes du bot « Gestion de projets » dans la conversation Talk d'un projet.
 *
 *   !tâche Titre de la tâche @identifiant 05/12/2026   crée une tâche (membres et gestionnaires)
 *   !statut                                            avancement, retards et prochaines échéances
 *   !mes-tâches                                        tâches ouvertes de l'auteur dans ce projet
 *   !fait 12 | !fait maquettes                         termine une tâche (numéro ou partie du titre)
 *   !échéances                                         retards et échéances des 14 prochains jours
 *   !réunion Point d'avancement 05/12 14h30 45min      planifie une réunion de l'équipe dans la conversation
 *   !aide                                              liste des commandes
 *
 * Chaque commande s'exécute avec les droits de l'auteur du message dans le projet.
 */
class TalkCommandService {
	private const HELP = "**Commandes de Gestion de projets**\n"
		. "• `!tâche Titre @identifiant 05/12/2026` : crée une tâche (affectation et échéance facultatives)\n"
		. "• `!statut` : avancement, retards et prochaines échéances du projet\n"
		. "• `!mes-tâches` : vos tâches ouvertes dans ce projet, avec leur numéro\n"
		. "• `!fait 12` ou `!fait maquettes` : termine la tâche n° 12, ou celle dont le titre contient « maquettes »\n"
		. "• `!prendre 12` : vous affecte à la tâche n° 12 (en plus des personnes déjà affectées)\n"
		. "• `!reporter 12` ou `!reporter 12 3` : décale la tâche d'une semaine (ou du nombre de jours indiqué)\n"
		. "• `!échéances` : tâches en retard et échéances des 14 prochains jours\n"
		. "• `!réunion Point d'avancement 05/12 14h30 45min` : planifie une réunion de l'équipe dans cette conversation (invitations envoyées)\n"
		. '• `!aide` : cette aide';

	public function __construct(
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private TaskService $tasks,
		private ProjectService $projects,
		private PermissionService $permissions,
		private TalkService $talk,
		private PrincipalService $principals,
		private MemberMapper $memberMapper,
		private SettingsService $settings,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private MeetingService $meetings,
		private IUserManager $userManager,
	) {
	}

	/**
	 * Réponse du bot à un message de la conversation, ou null si ce n'est pas une commande.
	 *
	 * @param array<string, mixed> $invocation message transmis par Talk (format ActivityStreams)
	 */
	public function handle(array $invocation): ?string {
		if (($invocation['type'] ?? '') !== 'Create' || !$this->settings->get('talk_bot')) {
			return null;
		}
		$text = $this->messageText((string)($invocation['object']['content'] ?? ''));
		if (!preg_match('/^\s*!(\S+)\s*(.*)$/su', $text, $m)) {
			return null;
		}
		$command = mb_strtolower($m[1]);
		$args = trim($m[2]);
		$actorId = (string)($invocation['actor']['id'] ?? '');
		if (!str_starts_with($actorId, 'users/')) {
			return null;
		}
		$userId = substr($actorId, 6);
		try {
			$project = $this->projectMapper->findByTalkToken((string)($invocation['target']['id'] ?? ''));
		} catch (DoesNotExistException) {
			return null;
		}
		return $this->execute($project, $userId, $command, $args);
	}

	/**
	 * Exécute une commande pour un utilisateur Nextcloud dans un projet (Talk : « !statut » ; Mattermost : « /projet statut »).
	 * Les droits de l'utilisateur dans le projet s'appliquent comme dans l'application. Null : commande inconnue.
	 */
	public function execute(Project $project, string $userId, string $command, string $args): ?string {
		$command = mb_strtolower(ltrim($command, '!'));
		try {
			return match ($command) {
				'tâche', 'tache', 'task' => $this->createTask($project, $userId, $args),
				'statut', 'status', 'avancement' => $this->status($project, $userId),
				'mes-tâches', 'mes-taches', 'mestaches', 'mestâches' => $this->myTasks($project, $userId),
				'fait', 'terminé', 'termine', 'terminée', 'done' => $this->complete($project, $userId, $args),
				'prendre', 'take', 'moi' => $this->take($project, $userId, $args),
				'reporter', 'report', 'décaler', 'decaler', 'postpone' => $this->postpone($project, $userId, $args),
				'échéances', 'echeances', 'échéance', 'echeance', 'planning' => $this->deadlines($project, $userId),
				'réunion', 'reunion', 'meeting' => $this->meeting($project, $userId, $args),
				'aide', 'help', 'gp' => self::HELP,
				default => null,
			};
		} catch (ForbiddenException|NotFoundException $e) {
			return '⛔ ' . $e->getMessage();
		} catch (ValidationException $e) {
			return '⚠️ ' . $e->getMessage();
		} catch (\Throwable $e) {
			$this->logger->warning('Commande en échec : ' . $e->getMessage(), ['exception' => $e]);
			return '⚠️ La commande n\'a pas pu être exécutée.';
		}
	}

	/**
	 * Aide des commandes, au format de la messagerie : « !commande » (Talk) ou « /projet commande » (Mattermost).
	 */
	public static function help(string $prefix = '!'): string {
		return str_replace('`!', '`' . $prefix, self::HELP);
	}

	/**
	 * Texte du message, mentions remplacées par « @identifiant ».
	 */
	public function messageText(string $content): string {
		$data = json_decode($content, true);
		if (!is_array($data)) {
			return $content;
		}
		$message = (string)($data['message'] ?? '');
		foreach ((array)($data['parameters'] ?? []) as $key => $param) {
			if (!is_array($param)) {
				continue;
			}
			$replacement = ($param['type'] ?? '') === 'user' ? '@' . ($param['id'] ?? '') : (string)($param['name'] ?? '');
			$message = str_replace('{' . $key . '}', $replacement, $message);
		}
		return $message;
	}

	/**
	 * « Titre @bob 05/12/2026 » : titre, identifiants mentionnés et échéance.
	 *
	 * @return array{title: string, users: list<string>, due: ?string}
	 */
	public static function parseTask(string $args, int $now): array {
		$users = [];
		if (preg_match_all('/(?<![\w.])@"?([\w.\-@]+)"?/u', $args, $m)) {
			$users = array_values(array_unique($m[1]));
			$args = (string)preg_replace('/(?<![\w.])@"?[\w.\-@]+"?/u', '', $args);
		}
		$due = null;
		if (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b/', $args, $d)) {
			$year = isset($d[3]) ? (int)$d[3] : (int)date('Y', $now);
			$year = $year < 100 ? 2000 + $year : $year;
			if (checkdate((int)$d[2], (int)$d[1], $year)) {
				$due = sprintf('%04d-%02d-%02d', $year, (int)$d[2], (int)$d[1]);
				// Sans année : la prochaine occurrence de la date
				if (!isset($d[3]) && $due < date('Y-m-d', $now)) {
					$due = sprintf('%04d-%02d-%02d', $year + 1, (int)$d[2], (int)$d[1]);
				}
				$args = str_replace($d[0], '', $args);
			}
		} elseif (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $args, $d) && checkdate((int)$d[2], (int)$d[3], (int)$d[1])) {
			$due = $d[0];
			$args = str_replace($d[0], '', $args);
		}
		$title = trim((string)preg_replace('/\s+/u', ' ', $args), " \t\n\r\0\x0B-–—:");
		return ['title' => $title, 'users' => $users, 'due' => $due];
	}

	private function createTask(Project $project, string $userId, string $args): string {
		$parsed = self::parseTask($args, $this->time->getTime());
		if ($parsed['title'] === '') {
			throw new ValidationException('Indiquez le titre : `!tâche Envoyer le devis @bob 05/12`');
		}
		$team = array_flip($this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId())));
		$assignees = [];
		$ignored = [];
		foreach ($parsed['users'] as $uid) {
			if (isset($team[$uid])) {
				$assignees[] = ['userId' => $uid, 'allocation' => 100];
			} else {
				$ignored[] = '@' . $uid;
			}
		}
		// La réponse du bot annonce la tâche : pas de publication automatique en double dans cette conversation
		$this->talk->mute($project->getTalkToken());
		try {
			$task = $this->tasks->create((int)$project->getId(), $userId, [
				'title' => mb_substr($parsed['title'], 0, 250),
				'endDate' => $parsed['due'],
				'assignees' => $assignees,
				'description' => 'Créée depuis la conversation Talk du projet.',
			]);
		} finally {
			$this->talk->mute(null);
		}
		$details = array_filter([
			$parsed['due'] ? 'échéance ' . date('d/m/Y', (int)strtotime($parsed['due'])) : null,
			$assignees ? 'affectée à ' . implode(', ', array_map(static fn ($a) => '@' . $a['userId'], $assignees)) : null,
		]);
		return '✅ Tâche créée : **' . $task['title'] . '**' . ($details ? ' (' . implode(', ', $details) . ')' : '')
			. ($ignored ? "\n" . 'Non affectée à ' . implode(', ', $ignored) . ' (hors de l\'équipe du projet).' : '')
			. "\n" . $this->taskUrl($project, (int)$task['id']);
	}

	private function status(Project $project, string $userId): string {
		$s = $this->projects->getStats((int)$project->getId(), $userId);
		$t = $s['tasks'];
		$lines = ['📊 **' . $project->getName() . '** — avancement ' . (int)$t['progress'] . ' %'
			. ($s['plannedProgress'] !== null ? ' (prévu : ' . (int)$s['plannedProgress'] . ' %)' : '')];
		$lines[] = (int)$t['done'] . ' / ' . (int)$t['total'] . ' tâches terminées · ' . (int)$t['overdue'] . ' en retard · ' . (int)$t['blocked'] . ' bloquée(s)';
		if ($s['upcoming']) {
			$lines[] = '**Prochaines échéances**';
			foreach (array_slice($s['upcoming'], 0, 5) as $u) {
				$lines[] = '• ' . date('d/m', (int)strtotime((string)$u['endDate'])) . ' — ' . $u['title'];
			}
		}
		$lines[] = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		return implode("\n", $lines);
	}

	private function myTasks(Project $project, string $userId): string {
		$this->permissions->requireRole((int)$project->getId(), $userId);
		$mine = array_values(array_filter($this->tasks->mine($userId), static fn ($t) => (int)$t['projectId'] === (int)$project->getId()));
		if ($mine === []) {
			return '🎉 Aucune tâche ouverte pour vous dans ce projet.';
		}
		$today = date('Y-m-d', $this->time->getTime());
		$lines = ['📋 **Vos tâches** (' . count($mine) . ')'];
		foreach (array_slice($mine, 0, 10) as $t) {
			$late = $t['endDate'] && $t['endDate'] < $today ? ' ⚠️' : '';
			$lines[] = '• #' . $t['id'] . ' ' . $t['title'] . ($t['endDate'] ? ' — ' . date('d/m', (int)strtotime((string)$t['endDate'])) . $late : '');
		}
		if (count($mine) > 10) {
			$lines[] = '… et ' . (count($mine) - 10) . ' autre(s)';
		}
		return implode("\n", $lines);
	}

	/**
	 * Tâche ouverte désignée par son numéro ou un extrait de son titre ; sinon, message pour l'utilisateur.
	 */
	private function openTask(Project $project, string $args, string $command): Task|string {
		$args = trim($args);
		if ($args === '') {
			throw new ValidationException('Indiquez la tâche : `!' . $command . ' 12` ou `!' . $command . ' maquettes` (numéros affichés par `!mes-tâches`)');
		}
		$open = array_values(array_filter($this->taskMapper->findByProject((int)$project->getId()),
			static fn ($t) => !in_array($t->getStatus(), ['done', 'cancelled'], true) && $t->getType() !== 'phase'));
		$matches = self::findTasks($open, $args);
		if ($matches === []) {
			return '🔍 Aucune tâche ouverte ne correspond à « ' . $args . ' ».';
		}
		if (count($matches) > 1) {
			$lines = ['Plusieurs tâches correspondent, précisez le numéro :'];
			foreach (array_slice($matches, 0, 8) as $t) {
				$lines[] = '• `!' . $command . ' ' . $t->getId() . '` ' . $t->getTitle();
			}
			return implode("\n", $lines);
		}
		return $matches[0];
	}

	/** Exécute une modification de tâche sans que le bot Talk ne la republie dans la conversation */
	private function quietly(Project $project, callable $fn): mixed {
		$this->talk->mute($project->getTalkToken());
		try {
			return $fn();
		} finally {
			$this->talk->mute(null);
		}
	}

	private function take(Project $project, string $userId, string $args): string {
		$task = $this->openTask($project, $args, 'prendre');
		if (is_string($task)) {
			return $task;
		}
		$detail = $this->tasks->getDetail((int)$task->getId(), $userId);
		$items = array_map(static fn ($a) => ['resourceId' => $a['resourceId'], 'allocation' => $a['allocation']], $detail['assignees'] ?? []);
		foreach ($detail['assignees'] ?? [] as $a) {
			if (($a['resource']['userId'] ?? null) === $userId) {
				return 'ℹ️ Vous êtes déjà affecté(e) à **' . $task->getTitle() . '**.';
			}
		}
		$items[] = ['userId' => $userId];
		$this->quietly($project, fn () => $this->tasks->update((int)$task->getId(), $userId, ['assignees' => $items]));
		return '🙋 ' . $this->principals->getUserDisplayName($userId) . ' s\'occupe de **' . $task->getTitle() . '**' . "\n" . $this->taskUrl($project, (int)$task->getId());
	}

	/**
	 * « 12 », « 12 3 », « maquettes 10 » : tâche et nombre de jours (7 par défaut, de 1 à 365).
	 *
	 * @return array{0: string, 1: int}
	 */
	public static function parsePostpone(string $args): array {
		$args = trim($args);
		if (preg_match('/^(.+?)\s+(\d{1,3})\s*(?:j|jours?)?$/u', $args, $m)) {
			return [trim($m[1]), max(1, min(365, (int)$m[2]))];
		}
		return [$args, 7];
	}

	private function postpone(Project $project, string $userId, string $args): string {
		[$query, $days] = self::parsePostpone($args);
		$task = $this->openTask($project, $query, 'reporter');
		if (is_string($task)) {
			return $task;
		}
		if (!$task->getEndDate() && !$task->getStartDate()) {
			return 'ℹ️ **' . $task->getTitle() . '** n\'a pas de date : rien à reporter.';
		}
		$shift = static fn (?string $d) => $d ? (new \DateTimeImmutable($d))->modify('+' . $days . ' day')->format('Y-m-d') : null;
		$input = array_filter(['startDate' => $shift($task->getStartDate()), 'endDate' => $shift($task->getEndDate())], static fn ($v) => $v !== null);
		$this->quietly($project, fn () => $this->tasks->update((int)$task->getId(), $userId, $input));
		$end = $input['endDate'] ?? $input['startDate'];
		return '📅 **' . $task->getTitle() . '** reportée de ' . $days . ' jour' . ($days > 1 ? 's' : '') . ' (échéance le '
			. date('d/m/Y', (int)strtotime($end)) . ')' . "\n" . $this->taskUrl($project, (int)$task->getId());
	}

	private function complete(Project $project, string $userId, string $args): string {
		$args = trim($args);
		if ($args === '') {
			throw new ValidationException('Indiquez la tâche : `!fait 12` ou `!fait maquettes` (numéros affichés par `!mes-tâches`)');
		}
		$open = array_values(array_filter($this->taskMapper->findByProject((int)$project->getId()),
			static fn ($t) => !in_array($t->getStatus(), ['done', 'cancelled'], true) && $t->getType() !== 'phase'));
		$matches = self::findTasks($open, $args);
		if ($matches === []) {
			return '🔍 Aucune tâche ouverte ne correspond à « ' . $args . ' ».';
		}
		if (count($matches) > 1) {
			$lines = ['Plusieurs tâches correspondent, précisez le numéro :'];
			foreach (array_slice($matches, 0, 8) as $t) {
				$lines[] = '• `!fait ' . $t->getId() . '` ' . $t->getTitle();
			}
			return implode("\n", $lines);
		}
		$task = $matches[0];
		$this->talk->mute($project->getTalkToken());
		try {
			$this->tasks->update((int)$task->getId(), $userId, ['status' => 'done']);
		} finally {
			$this->talk->mute(null);
		}
		return '✅ Tâche terminée : **' . $task->getTitle() . '**' . "\n" . $this->taskUrl($project, (int)$task->getId());
	}

	/**
	 * Tâches désignées par un numéro (« 12 », « #12 ») ou une partie du titre (sans tenir compte des accents).
	 *
	 * @param \OCA\GestionProjets\Db\Task[] $tasks
	 * @return \OCA\GestionProjets\Db\Task[]
	 */
	public static function findTasks(array $tasks, string $query): array {
		if (preg_match('/^#?(\d+)$/', trim($query), $m)) {
			return array_values(array_filter($tasks, static fn ($t) => (int)$t->getId() === (int)$m[1]));
		}
		$fold = static function (string $s): string {
			if (class_exists(\Normalizer::class)) {
				$s = (string)preg_replace('/\p{Mn}/u', '', (string)\Normalizer::normalize($s, \Normalizer::FORM_D));
			}
			return mb_strtolower($s);
		};
		$q = $fold(trim($query));
		$exact = array_values(array_filter($tasks, static fn ($t) => $fold((string)$t->getTitle()) === $q));
		if ($exact !== []) {
			return $exact;
		}
		return array_values(array_filter($tasks, static fn ($t) => str_contains($fold((string)$t->getTitle()), $q)));
	}

	private function deadlines(Project $project, string $userId): string {
		$this->permissions->requireRole((int)$project->getId(), $userId);
		$today = date('Y-m-d', $this->time->getTime());
		$limit = date('Y-m-d', $this->time->getTime() + 14 * 86400);
		$late = [];
		$soon = [];
		foreach ($this->taskMapper->findByProject((int)$project->getId()) as $t) {
			if (in_array($t->getStatus(), ['done', 'cancelled'], true) || $t->getType() === 'phase' || !$t->getEndDate()) {
				continue;
			}
			if ($t->getEndDate() < $today) {
				$late[] = $t;
			} elseif ($t->getEndDate() <= $limit) {
				$soon[] = $t;
			}
		}
		if ($late === [] && $soon === []) {
			return '📅 Aucune échéance dans les 14 prochains jours, et aucun retard.';
		}
		$sort = static fn ($a, $b) => strcmp((string)$a->getEndDate(), (string)$b->getEndDate());
		usort($late, $sort);
		usort($soon, $sort);
		$fmt = fn ($t) => '• ' . date('d/m', (int)strtotime((string)$t->getEndDate())) . ' — #' . $t->getId() . ' '
			. ($t->getType() === 'milestone' ? '◆ ' : '') . $t->getTitle() . $this->assigneeNames((int)$t->getId());
		$lines = ['📅 **' . $project->getName() . '** — échéances'];
		if ($late !== []) {
			$lines[] = '**⚠️ En retard (' . count($late) . ')**';
			foreach (array_slice($late, 0, 10) as $t) {
				$lines[] = $fmt($t);
			}
		}
		if ($soon !== []) {
			$lines[] = '**14 prochains jours (' . count($soon) . ')**';
			foreach (array_slice($soon, 0, 15) as $t) {
				$lines[] = $fmt($t);
			}
		}
		return implode("\n", $lines);
	}

	private function assigneeNames(int $taskId): string {
		$data = $this->tasks->serializeMany([$this->taskMapper->find($taskId)])[0] ?? null;
		$names = array_values(array_filter(array_map(static fn ($a) => $a['resource']['displayName'] ?? null, $data['assignees'] ?? [])));
		return $names ? ' (' . implode(', ', $names) . ')' : '';
	}

	/**
	 * « Titre 05/12 14h30 45min » : titre, date, heure et durée.
	 *
	 * @return array{title: string, date: ?string, time: ?string, duration: int}
	 */
	public static function parseMeeting(string $args, int $now): array {
		$duration = 60;
		if (preg_match('/\b(\d{1,3})\s*min\b/u', $args, $m)) {
			$duration = (int)$m[1];
			$args = str_replace($m[0], '', $args);
		}
		$time = null;
		if (preg_match('/\b([01]?\d|2[0-3])\s*[h:]\s*([0-5]\d)?\b/u', $args, $m)) {
			$time = sprintf('%02d:%02d', (int)$m[1], (int)($m[2] ?? 0));
			$args = str_replace($m[0], '', $args);
		}
		$parsed = self::parseTask($args, $now);
		$title = $parsed['title'] !== '' ? $parsed['title'] : 'Réunion';
		$date = $parsed['due'];
		if ($date === null && preg_match('/\b(aujourd\'hui|demain)\b/iu', $title, $m)) {
			$date = date('Y-m-d', $now + (mb_strtolower($m[1]) === 'demain' ? 86400 : 0));
			$title = trim((string)preg_replace('/\s+/u', ' ', str_ireplace($m[0], '', $title))) ?: 'Réunion';
		}
		return ['title' => $title, 'date' => $date, 'time' => $time, 'duration' => max(5, min(480, $duration))];
	}

	private function meeting(Project $project, string $userId, string $args): string {
		$m = self::parseMeeting($args, $this->time->getTime());
		if ($m['date'] === null || $m['time'] === null) {
			throw new ValidationException('Indiquez la date et l\'heure : `!réunion Point d\'avancement 05/12 14h30 45min` (ou « demain 10h »)');
		}
		$emails = [];
		foreach ($this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId())) as $uid) {
			$email = $this->userManager->get($uid)?->getEMailAddress();
			if ($email) {
				$emails[] = $email;
			}
		}
		$result = $this->meetings->create((int)$project->getId(), $userId, [
			'title' => $m['title'],
			'start' => $m['date'] . 'T' . $m['time'],
			'duration' => $m['duration'],
			'talk' => true,
			'attendees' => $emails,
			'agenda' => 'Réunion planifiée depuis la conversation Talk du projet.',
		]);
		$when = date('d/m/Y', (int)strtotime($m['date'])) . ' à ' . str_replace(':', 'h', $m['time']);
		return '📆 Réunion planifiée : **' . $m['title'] . '** le ' . $when . ' (' . $m['duration'] . ' min), dans cette conversation.'
			. "\n" . ($result['invited'] > 0 ? $result['invited'] . ' invitation(s) envoyée(s) à l\'équipe.' : 'Ajoutée à votre agenda « ' . $result['calendar'] . ' ».')
			. ($result['noEmail'] ? "\n" . '⚠️ Votre compte n\'a pas d\'adresse e-mail : aucune invitation n\'a pu partir.' : '');
	}

	private function taskUrl(Project $project, int $taskId): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $taskId]);
	}
}
