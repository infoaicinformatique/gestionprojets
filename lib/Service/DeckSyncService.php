<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Synchronisation Deck → projet : les modifications faites dans le tableau Deck associé au projet
 * (carte renommée, déplacée dans une autre colonne, terminée, échéance, description, personnes assignées)
 * sont reportées sur la tâche liée ; une carte créée dans Deck crée une tâche, une carte supprimée
 * est simplement dissociée de sa tâche.
 *
 * Les modifications sont faites avec les droits de la personne qui agit dans Deck (membre du projet).
 * Les requêtes de la synchronisation projet → Deck sont marquées (en-tête X-GestionProjets-Sync) et ignorées.
 */
class DeckSyncService {
	public const SYNC_HEADER = 'X-GestionProjets-Sync';

	/** Colonne Deck → statut (même correspondance que l'interface, src/services/deck.js) */
	private const STACKS = [
		'todo' => ['à faire', 'a faire', 'todo', 'to do', 'backlog', 'à traiter', 'nouveau'],
		'in_progress' => ['en cours', 'in progress', 'doing', 'wip', 'en traitement'],
		'review' => ['en revue', 'review', 'à valider', 'validation', 'test', 'recette'],
		'blocked' => ['bloquée', 'bloqué', 'blocked', 'en attente', 'waiting'],
		'done' => ['terminée', 'terminé', 'done', 'fait', 'fini', 'clos', 'closed'],
	];

	public function __construct(
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private TaskService $tasks,
		private SettingsService $settings,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private MemberMapper $memberMapper,
		private IUserSession $userSession,
		private IRequest $request,
		private IConfig $config,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return $this->settings->get('deck_integration') && $this->settings->get('deck_two_way');
	}

	public static function statusForStack(string $title): string {
		$t = mb_strtolower(trim($title));
		foreach (self::STACKS as $status => $aliases) {
			foreach ($aliases as $a) {
				if ($t === $a || str_starts_with($t, $a)) {
					return $status;
				}
			}
		}
		return 'todo';
	}

	/**
	 * Retire de la description d'une carte ce que la synchronisation projet → Deck y ajoute
	 * (mention de la phase, lien vers la tâche).
	 */
	public static function cleanDescription(string $description): string {
		$d = (string)preg_replace('/^\*\*Phase :\*\* [^\n]*\n\n/u', '', $description);
		$d = (string)preg_replace('/\s*\n---\n\[Ouvrir dans Gestion de projets\]\([^)]*\)\s*$/u', '', $d);
		return trim($d);
	}

	public static function cleanTitle(string $title): string {
		return trim((string)preg_replace('/^◆\s*/u', '', $title));
	}

	/**
	 * Modifications à reporter sur la tâche à partir de l'état de la carte.
	 *
	 * @param array{title: string, description: string, status: string, done: bool, due: ?string} $card
	 * @return array<string, mixed>
	 */
	public static function changesFor(Task $task, array $card): array {
		$changes = [];
		$title = self::cleanTitle($card['title']);
		if ($title !== '' && $title !== $task->getTitle()) {
			$changes['title'] = mb_substr($title, 0, 255);
		}
		$description = self::cleanDescription($card['description']);
		if ($description !== trim((string)$task->getDescription())) {
			$changes['description'] = $description !== '' ? $description : null;
		}
		$status = $card['done'] ? 'done' : $card['status'];
		// Une tâche annulée est rangée dans la colonne « Terminée » : ce n'est pas un changement
		$current = $task->getStatus() === 'cancelled' ? 'done' : $task->getStatus();
		if ($status !== $current) {
			$changes['status'] = $status;
		}
		$due = $card['due'];
		if ($due !== null && $due !== $task->getEndDate()) {
			$changes['endDate'] = $due;
			$start = $task->getStartDate();
			if ($task->getType() === 'milestone' || !$start || $start > $due) {
				$changes['startDate'] = $due;
			}
		}
		return $changes;
	}

	/**
	 * @param object $card carte Deck (OCA\Deck\Db\Card)
	 * @param string $kind created | updated | deleted
	 * @param bool $syncAssignees vrai pour une affectation (événement sans état précédent)
	 */
	public function handle(object $card, string $kind, bool $syncAssignees = false): void {
		if (!$this->isEnabled() || DeckPushService::$active || $this->request->getHeader(self::SYNC_HEADER) !== '') {
			return;
		}
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}
		$uid = $user->getUID();
		try {
			$project = $this->projectFor($card);
			if ($project === null || $project->getArchived()) {
				return;
			}
			$cardId = (int)$card->getId();
			$task = $this->taskMapper->findByDeckCard((int)$project->getId(), $cardId);
			$deleted = $kind === 'deleted' || (int)$card->getDeletedAt() > 0;

			if ($deleted) {
				if ($task !== null && $this->permissions->can($project, $uid, PermissionService::ROLE_MEMBER)) {
					$this->tasks->setDeckCards((int)$project->getId(), $uid, [(string)$task->getId() => null]);
				}
				return;
			}
			if ($card->getArchived() || !$this->permissions->can($project, $uid, PermissionService::ROLE_MEMBER)) {
				return;
			}
			$state = $this->cardState($card, $uid);
			if ($task === null) {
				$assignees = $this->assignees($project, $cardId);
				if ($kind !== 'created') {
					return;
				}
				$input = [
					'title' => mb_substr(self::cleanTitle($state['title']) ?: 'Nouvelle tâche', 0, 255),
					'description' => self::cleanDescription($state['description']) ?: null,
					'startDate' => $state['due'],
					'endDate' => $state['due'],
				];
				$status = $state['done'] ? 'done' : $state['status'];
				if ($status !== 'todo') {
					$input['status'] = $status;
				}
				if ($assignees) {
					$input['assignees'] = array_map(static fn ($u) => ['userId' => $u, 'allocation' => 100], $assignees);
				}
				$created = $this->tasks->create((int)$project->getId(), $uid, $input);
				$this->tasks->setDeckCards((int)$project->getId(), $uid, [(string)$created['id'] => $cardId]);
				return;
			}

			$changes = self::changesFor($task, $state);
			$wanted = $syncAssignees ? $this->assigneeChanges($task, $this->assignees($project, $cardId)) : null;
			if ($wanted !== null) {
				$changes['assignees'] = $wanted;
			}
			if ($changes !== []) {
				$this->tasks->update((int)$task->getId(), $uid, $changes);
			}
		} catch (\Throwable $e) {
			$this->logger->info('Synchronisation Deck → projet ignorée : ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	private function projectFor(object $card): ?Project {
		/** @psalm-suppress UndefinedClass */
		$stack = \OCP\Server::get('OCA\\Deck\\Db\\StackMapper')->find((int)$card->getStackId());
		try {
			return $this->projectMapper->findByDeckBoard((int)$stack->getBoardId());
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @return array{title: string, description: string, status: string, done: bool, due: ?string}
	 */
	private function cardState(object $card, string $uid): array {
		/** @psalm-suppress UndefinedClass */
		$stack = \OCP\Server::get('OCA\\Deck\\Db\\StackMapper')->find((int)$card->getStackId());
		$due = null;
		$duedate = $card->getDuedate();
		if ($duedate instanceof \DateTimeInterface) {
			try {
				$tz = new \DateTimeZone($this->config->getUserValue($uid, 'core', 'timezone', date_default_timezone_get()) ?: 'UTC');
			} catch (\Throwable) {
				$tz = new \DateTimeZone('UTC');
			}
			$due = \DateTimeImmutable::createFromInterface($duedate)->setTimezone($tz)->format('Y-m-d');
		}
		return [
			'title' => (string)$card->getTitle(),
			'description' => (string)$card->getDescription(),
			'status' => self::statusForStack((string)$stack->getTitle()),
			'done' => $card->getDone() instanceof \DateTimeInterface,
			'due' => $due,
		];
	}

	/**
	 * Personnes assignées à la carte qui font partie de l'équipe du projet.
	 *
	 * @return list<string>
	 */
	private function assignees(Project $project, int $cardId): array {
		$team = array_flip($this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId())));
		$out = [];
		/** @psalm-suppress UndefinedClass */
		foreach (\OCP\Server::get('OCA\\Deck\\Db\\AssignmentMapper')->findAll($cardId) as $a) {
			if ((int)$a->getType() !== 0) {
				continue;
			}
			$p = $a->getParticipant();
			$uid = is_object($p) && method_exists($p, 'getUID') ? (string)$p->getUID() : (string)$p;
			if (isset($team[$uid])) {
				$out[] = $uid;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * Nouvelles affectations si les personnes assignées dans Deck diffèrent de celles de la tâche ;
	 * les ressources qui ne sont pas des personnes (salles, matériel…) et les charges sont conservées.
	 *
	 * @param list<string> $deckUsers
	 * @return list<array<string, mixed>>|null
	 */
	private function assigneeChanges(Task $task, array $deckUsers): ?array {
		$data = $this->tasks->serializeMany([$task])[0] ?? null;
		if ($data === null) {
			return null;
		}
		$current = [];
		$others = [];
		foreach ($data['assignees'] as $a) {
			$userId = $a['resource']['userId'] ?? null;
			if ($userId) {
				$current[(string)$userId] = (int)$a['allocation'];
			} else {
				$others[] = ['resourceId' => (int)$a['resourceId'], 'allocation' => (int)$a['allocation']];
			}
		}
		$a = array_keys($current);
		$b = $deckUsers;
		sort($a);
		sort($b);
		if ($a === $b) {
			return null;
		}
		$out = $others;
		foreach ($deckUsers as $u) {
			$out[] = ['userId' => $u, 'allocation' => $current[$u] ?? 100];
		}
		return $out;
	}
}
