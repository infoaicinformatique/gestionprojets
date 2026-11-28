<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Review;
use OCA\GestionProjets\Db\ReviewMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use OCP\Files\Folder;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Mode réunion d'équipe : revue guidée des tâches (terminées, en retard, bloquées, à venir, modifiées depuis la
 * dernière réunion), notes de séance, décisions et actions, puis compte rendu.
 *
 * Le salon Element (Matrix) du projet sert de fil de la réunion : un message d'ouverture y est publié avec l'ordre du
 * jour, chaque note, décision et action y est ajoutée dans le fil, et les participants peuvent y répondre depuis
 * Element : « décision : … », « action : Titre @personne 05/12 » (crée la tâche) ou une simple remarque. Ces réponses
 * sont reprises dans la réunion et dans le compte rendu, publié à la fin dans le salon.
 */
class ReviewService {
	public const ITEM_TYPES = ['decision', 'action', 'remark'];

	public function __construct(
		private ReviewMapper $mapper,
		private TaskMapper $taskMapper,
		private MemberMapper $memberMapper,
		private TaskService $tasks,
		private ProjectService $projects,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private MatrixService $matrix,
		private FolderService $folders,
		private AttachmentService $attachments,
		private EventService $events,
		private IUserManager $userManager,
		private IMailer $mailer,
		private Defaults $defaults,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * État de la réunion du projet : réunion en cours (ou null), ordre du jour, réunions précédentes.
	 */
	public function state(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$open = $this->mapper->findOpen($projectId);
		$ended = $this->mapper->findEnded($projectId, 10);
		$since = $open?->getSince() ?? ($ended !== [] ? (int)$ended[0]->getEndedAt() : $this->time->getTime() - 7 * 86400);
		$nextDate = $open?->getNextDate() ?: $this->defaultNextDate();
		return [
			'review' => $open !== null ? $this->serialize($open) : null,
			'agenda' => $this->agenda($projectId, $since, $nextDate),
			'since' => $since,
			'nextDate' => $nextDate,
			'history' => array_map(fn (Review $r) => [
				'id' => (int)$r->getId(),
				'startedAt' => (int)$r->getStartedAt(),
				'endedAt' => (int)$r->getEndedAt(),
				'startedBy' => $this->principals->getUserDisplayName($r->getStartedBy()),
				'decisions' => count(array_filter($r->json('decisions'), static fn ($i) => ($i['type'] ?? '') === 'decision')),
				'actions' => count(array_filter($r->json('decisions'), static fn ($i) => ($i['type'] ?? '') === 'action')),
				'reportPath' => $r->getReportPath(),
			], $ended),
			'team' => $this->team($project),
			'matrix' => [
				'configured' => $this->matrix->isConfigured(),
				'room' => (bool)$project->getMatrixRoomId(),
				'url' => $this->matrix->roomUrl($project, $userId),
			],
		];
	}

	/**
	 * Ordre du jour : identifiants des tâches par rubrique.
	 *
	 * @return array{done: int[], overdue: int[], blocked: int[], upcoming: int[], changed: int[]}
	 */
	public function agenda(int $projectId, int $since, string $nextDate): array {
		$today = $this->time->getDateTime()->format('Y-m-d');
		$all = $this->taskMapper->findByProject($projectId);
		$parents = [];
		foreach ($all as $t) {
			if ($t->getParentId()) {
				$parents[(int)$t->getParentId()] = true;
			}
		}
		$out = ['done' => [], 'overdue' => [], 'blocked' => [], 'upcoming' => [], 'changed' => []];
		foreach ($all as $t) {
			$id = (int)$t->getId();
			if (isset($parents[$id])) {
				continue; // phases : calculées à partir de leurs sous-tâches
			}
			$status = (string)$t->getStatus();
			if ($status === 'cancelled') {
				continue;
			}
			if ($status === 'done') {
				if ((int)$t->getCompletedAt() >= $since) {
					$out['done'][] = $id;
				}
				continue;
			}
			$end = (string)$t->getEndDate();
			if ($status === 'blocked') {
				$out['blocked'][] = $id;
			} elseif ($end !== '' && $end < $today) {
				$out['overdue'][] = $id;
			} elseif ($end !== '' && $end <= $nextDate) {
				$out['upcoming'][] = $id;
			} elseif ((int)$t->getUpdatedAt() >= $since) {
				$out['changed'][] = $id;
			}
		}
		return $out;
	}

	public function start(int $projectId, string $userId, ?string $nextDate, array $attendees): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$open = $this->mapper->findOpen($projectId);
		if ($open !== null) {
			return $this->serialize($open);
		}
		$ended = $this->mapper->findEnded($projectId, 1);
		$r = new Review();
		$r->setProjectId($projectId);
		$r->setStartedBy($userId);
		$r->setStartedAt($this->time->getTime());
		$r->setSince($ended !== [] ? (int)$ended[0]->getEndedAt() : $this->time->getTime() - 7 * 86400);
		$r->setNextDate(self::validDate($nextDate) ?? $this->defaultNextDate());
		$r->setAttendees(json_encode($this->cleanAttendees($project, $attendees)));
		$r->setNotes('{}');
		$r->setDecisions('[]');
		$r->setMatrixSeen('[]');
		$r = $this->mapper->insert($r);

		$a = $this->agenda($projectId, (int)$r->getSince(), (string)$r->getNextDate());
		$url = $this->meetingUrl($project);
		$who = $this->principals->getUserDisplayName($userId);
		$names = implode(', ', array_map(fn ($u) => $this->principals->getUserDisplayName($u), $r->json('attendees')));
		$counts = [
			[count($a['done']), '✔ terminée(s) depuis la dernière réunion'],
			[count($a['overdue']), '⚠ en retard'],
			[count($a['blocked']), '⛔ bloquée(s)'],
			[count($a['upcoming']), '📅 à échéance d\'ici le ' . self::fr((string)$r->getNextDate())],
			[count($a['changed']), '✏ autre(s) tâche(s) modifiée(s)'],
		];
		$lines = array_map(static fn ($c) => $c[0] . ' ' . $c[1], array_filter($counts, static fn ($c) => $c[0] > 0));
		$help = 'Répondez dans ce fil : « décision : … », « action : Titre @personne 05/12 » (crée la tâche) ou une remarque.';
		$text = '🟢 Réunion d\'équipe — ' . $project->getName() . "\n" . 'Animée par ' . $who . ($names !== '' ? ' · participants : ' . $names : '')
			. "\n" . 'Ordre du jour : ' . ($lines !== [] ? implode(' · ', $lines) : 'aucun point particulier') . "\n" . $help . "\n" . $url;
		$html = '<p>🟢 <strong>Réunion d\'équipe — ' . self::h((string)$project->getName()) . '</strong><br>'
			. 'Animée par ' . self::h($who) . ($names !== '' ? ' · participants : ' . self::h($names) : '') . '</p>'
			. '<p><strong>Ordre du jour</strong></p><ul>' . ($lines !== [] ? implode('', array_map(static fn ($l) => '<li>' . self::h($l) . '</li>', $lines)) : '<li>aucun point particulier</li>') . '</ul>'
			. '<p><em>' . self::h($help) . '</em><br><a href="' . self::h($url) . '">Ouvrir la réunion dans Gestion de projets</a></p>';
		try {
			$eventId = $this->matrix->sendHtml($project, $text, $html, null, false);
			if ($eventId !== '') {
				$r->setMatrixEvent($eventId);
				$r = $this->mapper->update($r);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Réunion : publication dans Element impossible : ' . $e->getMessage());
		}
		$this->events->log($project, null, $userId, 'review_started', [], false);
		return $this->serialize($r);
	}

	public function update(int $reviewId, string $userId, array $input): array {
		[$r, $project] = $this->open($reviewId, $userId);
		if (array_key_exists('nextDate', $input) && self::validDate((string)$input['nextDate']) !== null) {
			$r->setNextDate(self::validDate((string)$input['nextDate']));
		}
		if (array_key_exists('attendees', $input) && is_array($input['attendees'])) {
			$r->setAttendees(json_encode($this->cleanAttendees($project, $input['attendees'])));
		}
		return $this->serialize($this->mapper->update($r));
	}

	/** Note de séance sur une tâche (vide : supprimée), ajoutée au fil Element */
	public function note(int $reviewId, string $userId, int $taskId, string $text): array {
		[$r, $project] = $this->open($reviewId, $userId);
		[$task] = $this->tasks->requireTask($taskId, $userId);
		if ((int)$task->getProjectId() !== (int)$project->getId()) {
			throw new ValidationException('Tâche d\'un autre projet');
		}
		$notes = $r->json('notes');
		$text = trim(mb_substr($text, 0, 4000));
		$previous = (string)($notes[(string)$taskId]['text'] ?? '');
		if ($text === '') {
			unset($notes[(string)$taskId]);
		} else {
			$notes[(string)$taskId] = ['text' => $text, 'by' => $userId, 'at' => $this->time->getTime()];
		}
		$r->setNotes(json_encode($notes === [] ? new \stdClass() : $notes, JSON_UNESCAPED_UNICODE));
		$r = $this->mapper->update($r);
		if ($text !== '' && $text !== $previous) {
			$this->thread($project, $r, '📝 ' . $task->getTitle() . ' : ' . $text . ' — ' . $this->principals->getUserDisplayName($userId),
				'📝 <strong>' . self::h((string)$task->getTitle()) . '</strong> : ' . self::h($text) . ' <em>— ' . self::h($this->principals->getUserDisplayName($userId)) . '</em>');
		}
		return $this->serialize($r);
	}

	/**
	 * Décision, action (crée une tâche) ou remarque.
	 */
	public function addItem(int $reviewId, string $userId, string $type, string $text, ?string $assignee = null, ?string $due = null): array {
		[$r, $project] = $this->open($reviewId, $userId);
		$this->pushItem($r, $project, $userId, $type, $text, $assignee !== null && $assignee !== '' ? [$assignee] : [], self::validDate($due), 'nextcloud', $userId);
		return $this->serialize($this->mapper->update($r));
	}

	public function removeItem(int $reviewId, string $userId, int $index): array {
		[$r] = $this->open($reviewId, $userId);
		$items = array_values($r->json('decisions'));
		if (!isset($items[$index])) {
			throw new NotFoundException('Élément introuvable');
		}
		array_splice($items, $index, 1);
		$r->setDecisions(json_encode(array_values($items), JSON_UNESCAPED_UNICODE));
		return $this->serialize($this->mapper->update($r));
	}

	/**
	 * Reprend les réponses publiées dans le fil Element depuis la dernière synchronisation.
	 *
	 * @return array{review: array, added: int}
	 */
	public function sync(int $reviewId, string $userId): array {
		[$r, $project] = $this->open($reviewId, $userId);
		$added = $this->pullMatrix($r, $project, $userId);
		return ['review' => $this->serialize($added > 0 ? $this->mapper->update($r) : $r), 'added' => $added];
	}

	/**
	 * Termine la réunion : dernières réponses Element, compte rendu (fichier Markdown du dossier du projet, fil et salon
	 * Element, e-mail aux participants si demandé).
	 */
	public function end(int $reviewId, string $userId, bool $sendEmail = false): array {
		[$r, $project] = $this->open($reviewId, $userId);
		$this->pullMatrix($r, $project, $userId);
		$r->setEndedAt($this->time->getTime());
		$report = $this->report($project, $r, $userId);

		$path = null;
		try {
			$path = $this->writeReport($project, $r, $userId, $report['markdown']);
			$r->setReportPath($path);
		} catch (\Throwable $e) {
			$this->logger->warning('Compte rendu de réunion : enregistrement impossible : ' . $e->getMessage(), ['exception' => $e]);
		}
		$r = $this->mapper->update($r);

		$items = $r->json('decisions');
		$nd = count(array_filter($items, static fn ($i) => $i['type'] === 'decision'));
		$na = count(array_filter($items, static fn ($i) => $i['type'] === 'action'));
		$summary = '🔴 Réunion terminée — ' . $project->getName() . ' : ' . $nd . ' décision(s), ' . $na . ' action(s).';
		$this->thread($project, $r, $report['text'], $report['html']);
		try {
			$this->matrix->sendHtml($project, $summary . ($path ? ' Compte rendu : ' . $path : ''),
				'<p>' . self::h($summary) . '</p>' . $this->htmlList($items, $project) . ($path ? '<p>Compte rendu : <code>' . self::h($path) . '</code></p>' : ''));
		} catch (\Throwable $e) {
			$this->logger->warning('Réunion : publication du compte rendu dans Element impossible : ' . $e->getMessage());
		}

		$mailed = 0;
		if ($sendEmail) {
			$mailed = $this->mail($project, $r, $userId, $report);
		}
		$this->events->log($project, null, $userId, 'review_ended', ['decisions' => $nd, 'actions' => $na], false);
		return ['review' => $this->serialize($r), 'reportPath' => $path, 'mailed' => $mailed, 'markdown' => $report['markdown']];
	}

	public function cancel(int $reviewId, string $userId): void {
		[$r, $project] = $this->open($reviewId, $userId);
		if ($r->getStartedBy() !== $userId && !$this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER)) {
			throw new ForbiddenException('Seuls l\'animateur et les gestionnaires peuvent annuler la réunion');
		}
		$this->thread($project, $r, '⏹ Réunion annulée.', '⏹ <em>Réunion annulée.</em>');
		$this->mapper->delete($r);
	}

	// ------------------------------------------------------------------------------------------------------------

	/**
	 * @return array{0: Review, 1: Project}
	 */
	private function open(int $reviewId, string $userId): array {
		try {
			/** @var Review $r */
			$r = $this->mapper->find($reviewId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Réunion introuvable');
		}
		$project = $this->permissions->requireRole((int)$r->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if ($r->getEndedAt()) {
			throw new ValidationException('Cette réunion est terminée');
		}
		return [$r, $project];
	}

	/**
	 * @param string[] $users comptes Nextcloud à affecter (actions)
	 */
	private function pushItem(Review $r, Project $project, string $userId, string $type, string $text, array $users, ?string $due, string $source, string $author, bool $announce = true): void {
		if (!in_array($type, self::ITEM_TYPES, true)) {
			throw new ValidationException('Type inconnu');
		}
		$text = trim(mb_substr($text, 0, 2000));
		if ($text === '') {
			throw new ValidationException('Le texte est obligatoire');
		}
		$item = ['type' => $type, 'text' => $text, 'by' => $author, 'byName' => $this->authorName($author), 'at' => $this->time->getTime(), 'source' => $source];
		if ($type === 'action') {
			$team = array_flip($this->teamIds($project));
			$assignees = [];
			foreach ($users as $u) {
				if (isset($team[$u])) {
					$assignees[] = ['userId' => $u, 'allocation' => 100];
				}
			}
			$created = $this->tasks->create((int)$project->getId(), $userId, [
				'title' => mb_substr($text, 0, 250),
				'endDate' => $due,
				'startDate' => $due !== null ? min($due, $this->time->getDateTime()->format('Y-m-d')) : null,
				'assignees' => $assignees,
				'description' => 'Action décidée en réunion d\'équipe le ' . date('d/m/Y', (int)$r->getStartedAt()) . '.',
			]);
			$item['taskId'] = (int)$created['id'];
			$item['assignees'] = array_map(fn ($a) => $this->principals->getUserDisplayName($a['userId']), $assignees);
			$item['due'] = $due;
		}
		$items = $r->json('decisions');
		$items[] = $item;
		$r->setDecisions(json_encode($items, JSON_UNESCAPED_UNICODE));
		if ($announce) {
			[$text, $html] = $this->itemLine($item, $project);
			$this->thread($project, $r, $text, $html);
		}
	}

	/** Reprise des réponses du fil Element ; renvoie le nombre d'éléments ajoutés */
	private function pullMatrix(Review $r, Project $project, string $userId): int {
		if (!$r->getMatrixEvent()) {
			return 0;
		}
		try {
			$replies = $this->matrix->threadReplies($project, (string)$r->getMatrixEvent());
		} catch (\Throwable $e) {
			$this->logger->warning('Réunion : lecture du fil Element impossible : ' . $e->getMessage());
			return 0;
		}
		$seen = array_flip($r->json('matrixSeen'));
		$added = 0;
		foreach ($replies as $reply) {
			if (isset($seen[$reply['id']])) {
				continue;
			}
			$seen[$reply['id']] = true;
			$author = $this->matrix->nextcloudUser($reply['sender']) ?? $reply['sender'];
			[$type, $text] = self::classify($reply['body']);
			try {
				if ($type === 'action') {
					$parsed = TalkCommandService::parseTask($text, $this->time->getTime());
					$users = array_map(fn ($u) => $this->resolveMention($u), $parsed['users']);
					// L'action est créée au nom de son auteur s'il est membre du projet, sinon de l'animateur
					$creator = in_array($author, $this->teamIds($project), true) ? $author : $userId;
					$this->pushItem($r, $project, $creator, 'action', $parsed['title'] !== '' ? $parsed['title'] : $text, $users, $parsed['due'], 'element', $author);
				} else {
					$this->pushItem($r, $project, $userId, $type, $text, [], null, 'element', $author, false);
				}
				$added++;
			} catch (\Throwable $e) {
				$this->logger->warning('Réunion : réponse Element ignorée : ' . $e->getMessage());
			}
		}
		$r->setMatrixSeen(json_encode(array_keys($seen)));
		return $added;
	}

	/**
	 * Type d'une réponse Element : « décision : … », « action : … » (ou « tâche », « todo », « à faire »), sinon remarque.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function classify(string $body): array {
		$body = trim($body);
		if (preg_match('/^(?:✅\s*)?(?:d[ée]cision|decided|décidé)\s*[:\-–—]?\s*(.+)$/isu', $body, $m)) {
			return ['decision', trim($m[1])];
		}
		if (preg_match('/^(?:📌\s*)?(?:action|t[âa]che|todo|to-do|[àa] faire)\s*[:\-–—]?\s*(.+)$/isu', $body, $m)) {
			return ['action', trim($m[1])];
		}
		return ['remark', $body];
	}

	/** Mention dans Element (@bob, @bob:serveur ou nom complet Matrix) → compte Nextcloud si possible */
	private function resolveMention(string $mention): string {
		if (str_contains($mention, ':')) {
			return $this->matrix->nextcloudUser('@' . ltrim($mention, '@')) ?? $mention;
		}
		return $mention;
	}

	private function authorName(string $author): string {
		return str_starts_with($author, '@') ? $author : $this->principals->getUserDisplayName($author);
	}

	/** Message dans le fil de la réunion (sans effet si Element n'est pas configuré) */
	private function thread(Project $project, Review $r, string $text, string $html): void {
		if (!$r->getMatrixEvent()) {
			return;
		}
		try {
			$this->matrix->sendHtml($project, $text, $html, (string)$r->getMatrixEvent());
		} catch (\Throwable $e) {
			$this->logger->warning('Réunion : publication dans le fil Element impossible : ' . $e->getMessage());
		}
	}

	/** @return array{0: string, 1: string} texte et HTML d'une décision / action / remarque */
	private function itemLine(array $item, Project $project): array {
		$icon = ['decision' => '✅ Décision', 'action' => '📌 Action', 'remark' => '💬'][$item['type']];
		$extra = '';
		if ($item['type'] === 'action') {
			$extra = ($item['assignees'] ?? []) !== [] ? ' — ' . implode(', ', $item['assignees']) : '';
			$extra .= !empty($item['due']) ? ' — échéance ' . self::fr((string)$item['due']) : '';
		}
		$text = $icon . ' : ' . $item['text'] . $extra . ($item['type'] === 'remark' ? ' — ' . $item['byName'] : '');
		$html = '<strong>' . self::h($icon) . '</strong> : ' . self::h($item['text']) . self::h($extra)
			. (!empty($item['taskId']) ? ' (<a href="' . self::h($this->taskUrl($project, (int)$item['taskId'])) . '">tâche #' . (int)$item['taskId'] . '</a>)' : '')
			. ($item['type'] === 'remark' ? ' <em>— ' . self::h($item['byName']) . '</em>' : '');
		return [$text, $html];
	}

	private function htmlList(array $items, Project $project): string {
		$items = array_filter($items, static fn ($i) => $i['type'] !== 'remark');
		if ($items === []) {
			return '';
		}
		return '<ul>' . implode('', array_map(fn ($i) => '<li>' . $this->itemLine($i, $project)[1] . '</li>', $items)) . '</ul>';
	}

	/**
	 * Compte rendu en Markdown, texte et HTML.
	 *
	 * @return array{markdown: string, text: string, html: string, title: string}
	 */
	private function report(Project $project, Review $r, string $userId): array {
		$pid = (int)$project->getId();
		$tasks = [];
		foreach ($this->taskMapper->findByProject($pid) as $t) {
			$tasks[(int)$t->getId()] = $t;
		}
		$notes = $r->json('notes');
		$items = $r->json('decisions');
		// Les tâches créées comme actions de la réunion figurent dans la rubrique Actions
		$fromActions = array_flip(array_map('intval', array_filter(array_column($items, 'taskId'))));
		$agenda = array_map(static fn ($ids) => array_values(array_filter($ids, static fn ($id) => !isset($fromActions[$id]))),
			$this->agenda($pid, (int)$r->getSince(), (string)$r->getNextDate()));
		$stats = $this->projects->getStats($pid, $userId)['tasks'] ?? [];
		$date = date('d/m/Y', (int)$r->getStartedAt());
		$title = 'Réunion d\'équipe — ' . $project->getName() . ' — ' . $date;
		$attendees = array_map(fn ($u) => $this->principals->getUserDisplayName($u), $r->json('attendees'));
		$duration = max(1, (int)round(((int)($r->getEndedAt() ?: $this->time->getTime()) - (int)$r->getStartedAt()) / 60));

		$md = ['# ' . $title, ''];
		$md[] = '> Animée par ' . $this->principals->getUserDisplayName($r->getStartedBy()) . ' · ' . $duration . ' min'
			. ($attendees !== [] ? ' · Participants : ' . implode(', ', $attendees) : '');
		$md[] = '> ' . $this->meetingUrl($project);
		$md[] = '';
		$md[] = '## Avancement';
		$md[] = '';
		$md[] = '- Avancement du projet : **' . (int)($stats['progress'] ?? 0) . ' %** · ' . (int)($stats['done'] ?? 0) . ' / ' . (int)($stats['total'] ?? 0)
			. ' tâches terminées · ' . (int)($stats['overdue'] ?? 0) . ' en retard · ' . (int)($stats['blocked'] ?? 0) . ' bloquée(s)';
		$md[] = '';
		$line = function (int $id) use ($tasks, $notes): ?string {
			$t = $tasks[$id] ?? null;
			if ($t === null) {
				return null;
			}
			$who = $this->assigneeNames($t);
			$s = '- **' . $t->getTitle() . '**' . ($who !== '' ? ' (' . $who . ')' : '')
				. ($t->getEndDate() ? ' — échéance ' . self::fr((string)$t->getEndDate()) : '')
				. ($t->getStatus() !== 'done' && (int)$t->getProgress() > 0 ? ' — ' . (int)$t->getProgress() . ' %' : '');
			$note = $notes[(string)$id]['text'] ?? '';
			return $s . ($note !== '' ? "\n  - 📝 " . str_replace("\n", "\n    ", $note) : '');
		};
		$noted = array_map('intval', array_keys($notes));
		$listed = [];
		$sections = [
			'done' => 'Terminées depuis la dernière réunion',
			'overdue' => '⚠ En retard',
			'blocked' => '⛔ Bloquées',
			'upcoming' => '📅 À échéance d\'ici le ' . self::fr((string)$r->getNextDate()),
			'changed' => '✏ Autres tâches modifiées',
		];
		foreach ($sections as $key => $label) {
			$lines = array_filter(array_map($line, $agenda[$key]));
			$listed = array_merge($listed, $agenda[$key]);
			if ($lines !== []) {
				$md[] = '## ' . $label;
				$md[] = '';
				array_push($md, ...$lines);
				$md[] = '';
			}
		}
		$others = array_filter(array_map($line, array_diff($noted, $listed)));
		if ($others !== []) {
			$md[] = '## Autres points';
			$md[] = '';
			array_push($md, ...$others);
			$md[] = '';
		}
		$block = function (string $type, string $label) use (&$md, $items, $project): void {
			$list = array_values(array_filter($items, static fn ($i) => $i['type'] === $type));
			if ($list === []) {
				return;
			}
			$md[] = '## ' . $label;
			$md[] = '';
			foreach ($list as $i) {
				$md[] = match ($type) {
					'action' => '- [ ] ' . $i['text'] . (($i['assignees'] ?? []) !== [] ? ' — ' . implode(', ', $i['assignees']) : '')
						. (!empty($i['due']) ? ' — échéance ' . self::fr((string)$i['due']) : '')
						. (!empty($i['taskId']) ? ' — [tâche #' . (int)$i['taskId'] . '](' . $this->taskUrl($project, (int)$i['taskId']) . ')' : ''),
					'remark' => '- ' . $i['byName'] . ' : ' . $i['text'],
					default => '- ' . $i['text'] . ($i['source'] === 'element' ? ' _(' . $i['byName'] . ', depuis Element)_' : ''),
				};
			}
			$md[] = '';
		};
		$block('decision', 'Décisions');
		$block('action', 'Actions');
		$block('remark', 'Remarques (fil Element)');
		$md[] = '## Prochaine réunion';
		$md[] = '';
		$md[] = self::fr((string)$r->getNextDate());
		$markdown = implode("\n", $md) . "\n";
		return ['markdown' => $markdown, 'text' => $markdown, 'html' => self::markdownToHtml($markdown), 'title' => $title];
	}

	private function writeReport(Project $project, Review $r, string $userId, string $markdown): ?string {
		$root = $this->folders->getProjectFolder($project);
		if ($root === null) {
			return null;
		}
		$folder = $root->nodeExists('Comptes rendus') ? $root->get('Comptes rendus') : $root->newFolder('Comptes rendus');
		if (!$folder instanceof Folder) {
			return null;
		}
		$name = $folder->getNonExistingName('Réunion du ' . date('Y-m-d', (int)$r->getStartedAt()) . '.md');
		$file = $folder->newFile($name, $markdown);
		try {
			$this->attachments->recordNode($project, null, $userId, $file, (string)$project->getFolderOwner());
		} catch (\Throwable $e) {
			$this->logger->info('Compte rendu non joint au projet : ' . $e->getMessage());
		}
		$base = $this->folders->getFolderPathFor($project, $userId);
		return ($base !== null ? rtrim($base, '/') : $root->getName()) . '/Comptes rendus/' . $name;
	}

	private function mail(Project $project, Review $r, string $userId, array $report): int {
		$emails = [];
		foreach ($r->json('attendees') ?: $this->teamIds($project) as $uid) {
			$e = (string)($this->userManager->get($uid)?->getEMailAddress() ?? '');
			if ($e !== '') {
				$emails[$e] = $this->principals->getUserDisplayName($uid);
			}
		}
		if ($emails === []) {
			return 0;
		}
		$sender = $this->principals->getUserDisplayName($userId);
		$t = $this->mailer->createEMailTemplate('gestionprojets.review', ['projectId' => $project->getId()]);
		$t->setSubject($report['title']);
		$t->addHeader();
		$t->addBodyText($report['html'], $report['text']);
		$t->addBodyButton('Ouvrir le projet', $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]));
		$t->addFooter('Compte rendu envoyé par ' . $sender . ' depuis ' . $this->defaults->getName() . ' — Gestion de projets');
		$mail = $this->mailer->createMessage();
		$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $sender . ' (' . $this->defaults->getName() . ')']);
		$mail->setTo([Util::getDefaultEmailAddress('noreply') => $project->getName()]);
		$mail->setBcc(array_keys($emails));
		$mail->useTemplate($t);
		try {
			return count($emails) - count($this->mailer->send($mail));
		} catch (\Throwable $e) {
			$this->logger->warning('Compte rendu de réunion : envoi impossible : ' . $e->getMessage());
			return 0;
		}
	}

	/** Markdown du compte rendu → HTML (titres, listes, cases, gras, italique, liens, citations) */
	public static function markdownToHtml(string $md): string {
		$out = [];
		$list = 0;
		$inline = static function (string $s): string {
			$s = htmlspecialchars($s, ENT_QUOTES);
			$s = (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
			$s = (string)preg_replace('/(?<!\w)_(.+?)_(?!\w)/u', '<em>$1</em>', $s);
			$s = (string)preg_replace('/\[([^\]]+)\]\((https?:[^)\s]+)\)/u', '<a href="$2">$1</a>', $s);
			return (string)preg_replace('/(?<![">])(https?:\/\/[^\s<]+)/u', '<a href="$1">$1</a>', $s);
		};
		$close = static function (int $to) use (&$out, &$list): void {
			while ($list > $to) {
				$out[] = '</li></ul>';
				$list--;
			}
		};
		foreach (explode("\n", $md) as $line) {
			if (preg_match('/^( *)- (\[ \] )?(.*)$/u', $line, $m)) {
				$depth = intdiv(strlen($m[1]), 2) + 1;
				if ($depth > $list) {
					while ($list < $depth) {
						$out[] = '<ul>';
						$list++;
					}
					$out[] = '<li>';
				} else {
					$close($depth);
					$out[] = '</li><li>';
				}
				$out[] = ($m[2] !== '' ? '☐ ' : '') . $inline($m[3]);
				continue;
			}
			$close(0);
			if ($line === '') {
				continue;
			}
			if (preg_match('/^(#{1,3}) (.*)$/u', $line, $m)) {
				$level = strlen($m[1]) + 1;
				$out[] = '<h' . $level . '>' . $inline($m[2]) . '</h' . $level . '>';
			} elseif (str_starts_with($line, '> ')) {
				$out[] = '<blockquote>' . $inline(substr($line, 2)) . '</blockquote>';
			} else {
				$out[] = '<p>' . $inline($line) . '</p>';
			}
		}
		$close(0);
		return implode('', $out);
	}

	private function serialize(Review $r): array {
		$notes = [];
		foreach ($r->json('notes') as $taskId => $n) {
			$notes[(string)$taskId] = $n + ['byName' => $this->principals->getUserDisplayName((string)($n['by'] ?? ''))];
		}
		return [
			'id' => (int)$r->getId(),
			'projectId' => (int)$r->getProjectId(),
			'startedBy' => $r->getStartedBy(),
			'startedByName' => $this->principals->getUserDisplayName($r->getStartedBy()),
			'startedAt' => (int)$r->getStartedAt(),
			'endedAt' => $r->getEndedAt() ? (int)$r->getEndedAt() : null,
			'since' => (int)$r->getSince(),
			'nextDate' => $r->getNextDate(),
			'attendees' => $r->json('attendees'),
			'notes' => (object)$notes,
			'items' => $r->json('decisions'),
			'matrixThread' => (bool)$r->getMatrixEvent(),
			'reportPath' => $r->getReportPath(),
		];
	}

	/** @return list<array{id: string, name: string}> */
	private function team(Project $project): array {
		return array_map(fn ($u) => ['id' => $u, 'name' => $this->principals->getUserDisplayName($u)], $this->teamIds($project));
	}

	/** @return string[] */
	private function teamIds(Project $project): array {
		$uids = $this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId()));
		$uids[] = (string)$project->getOwnerId();
		return array_values(array_unique(array_filter($uids)));
	}

	/** @return string[] */
	private function cleanAttendees(Project $project, array $attendees): array {
		$team = $this->teamIds($project);
		$list = array_values(array_intersect(array_map('strval', $attendees), $team));
		return $list !== [] ? $list : $team;
	}

	private function assigneeNames(Task $t): string {
		$data = $this->tasks->serializeMany([$t])[0] ?? [];
		return implode(', ', array_filter(array_map(static fn ($a) => $a['resource']['displayName'] ?? null, $data['assignees'] ?? [])));
	}

	private function defaultNextDate(): string {
		return $this->time->getDateTime()->modify('+7 days')->format('Y-m-d');
	}

	private function meetingUrl(Project $project): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $project->getId(), 'view' => 'meeting']);
	}

	private function taskUrl(Project $project, int $taskId): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $taskId]);
	}

	private static function validDate(?string $d): ?string {
		return $d !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
	}

	private static function fr(string $d): string {
		return $d !== '' ? date('d/m/Y', (int)strtotime($d)) : '';
	}

	private static function h(string $s): string {
		return htmlspecialchars($s, ENT_QUOTES);
	}
}
