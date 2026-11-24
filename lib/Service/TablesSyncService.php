<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Table de suivi (application Tables) dans les deux sens.
 *
 *  - Tables → projet : une ligne modifiée dans la table (tâche, statut, priorité, début, fin, avancement) met à jour
 *    sa tâche ; une ligne ajoutée crée une tâche (son n° et son lien sont alors remplis dans la ligne) ; une ligne
 *    supprimée est seulement dissociée de sa tâche.
 *  - Projet → Tables : le titre, le statut, la priorité, les dates et l'avancement d'une tâche modifiés dans le projet
 *    (ou depuis l'Agenda, Tâches, Deck, Talk…) sont reportés aussitôt dans sa ligne.
 *
 * Chacun agit avec ses droits (membre du projet ; droit de modification sur la table). Les requêtes de la
 * synchronisation complète (« Synchroniser la table de suivi ») sont marquées et ignorées ici.
 */
class TablesSyncService {
	public const STATUS = ['todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée',
		'done' => 'Terminée', 'cancelled' => 'Annulée'];
	public const PRIORITY = [0 => 'Basse', 1 => 'Normale', 2 => 'Haute', 3 => 'Critique'];
	/** Colonnes de la table (titre → champ), comme src/services/tables.js */
	public const COLUMNS = ['N°' => 'id', 'Tâche' => 'title', 'Statut' => 'status', 'Priorité' => 'priority', 'Début' => 'start',
		'Fin' => 'end', 'Avancement' => 'progress', 'Lien' => 'link'];

	/** Mise à jour de la table en cours par l'application : les événements correspondants sont ignorés. */
	private static bool $writing = false;

	public function __construct(
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private SettingsService $settings,
		private IUserSession $userSession,
		private IRequest $request,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return $this->settings->get('tables_integration') && $this->settings->get('tables_two_way');
	}

	/**
	 * Statut à partir du libellé de la cellule (libellé de l'application ou identifiant), null si inconnu.
	 */
	public static function statusOf(mixed $label): ?string {
		$l = mb_strtolower(trim((string)$label));
		foreach (self::STATUS as $id => $text) {
			if ($l === mb_strtolower($text) || $l === $id) {
				return $id;
			}
		}
		return match (true) {
			in_array($l, ['fait', 'terminé', 'fini', 'done'], true) => 'done',
			in_array($l, ['en attente', 'bloqué'], true) => 'blocked',
			default => null,
		};
	}

	public static function priorityOf(mixed $label): ?int {
		$l = mb_strtolower(trim((string)$label));
		foreach (self::PRIORITY as $id => $text) {
			if ($l === mb_strtolower($text) || $l === (string)$id) {
				return $id;
			}
		}
		return match ($l) {
			'urgente', 'urgent' => 3,
			'moyenne' => 1,
			default => null,
		};
	}

	public static function dateOf(mixed $value): ?string {
		$v = substr(trim((string)$value), 0, 10);
		return SchedulingService::isValidDate($v) ? $v : null;
	}

	/**
	 * Champs de la tâche à modifier d'après les cellules modifiées (champ → valeur de la cellule).
	 *
	 * @param array<string, mixed> $cells
	 * @return array<string, mixed>
	 */
	public static function changesFor(Task $task, array $cells): array {
		$changes = [];
		if (array_key_exists('title', $cells)) {
			$title = trim((string)$cells['title']);
			if ($title !== '' && $title !== $task->getTitle()) {
				$changes['title'] = mb_substr($title, 0, 255);
			}
		}
		if (array_key_exists('status', $cells) && ($s = self::statusOf($cells['status'])) !== null && $s !== $task->getStatus()) {
			$changes['status'] = $s;
		}
		if (array_key_exists('priority', $cells) && ($p = self::priorityOf($cells['priority'])) !== null && $p !== (int)$task->getPriority()) {
			$changes['priority'] = $p;
		}
		$start = array_key_exists('start', $cells) ? self::dateOf($cells['start']) : null;
		$end = array_key_exists('end', $cells) ? self::dateOf($cells['end']) : null;
		if ($start !== null && $start !== $task->getStartDate()) {
			$changes['startDate'] = $start;
		}
		if ($end !== null && $end !== $task->getEndDate()) {
			$changes['endDate'] = $end;
		}
		$from = $changes['startDate'] ?? $task->getStartDate();
		$to = $changes['endDate'] ?? $task->getEndDate();
		if ($from && $to && $to < $from) {
			// Fin avant le début : la fin suit le début (ou l'inverse si seule la fin a changé)
			isset($changes['endDate']) ? $changes['startDate'] = $to : $changes['endDate'] = $from;
		}
		if (array_key_exists('progress', $cells) && is_numeric($cells['progress']) && ($changes['status'] ?? $task->getStatus()) !== 'done') {
			$progress = max(0, min(100, (int)round((float)$cells['progress'])));
			if ($progress !== (int)$task->getProgress() && $progress < 100) {
				$changes['progress'] = $progress;
			}
		}
		return $changes;
	}

	/**
	 * Cellules d'une ligne par champ. Tables les fournit en liste de {columnId, value} (ou indexées par colonne).
	 *
	 * @param array<int|string, mixed> $cells
	 * @param array<int, string> $columns identifiant de colonne → champ
	 * @return array<string, mixed>
	 */
	public static function cells(array $cells, array $columns): array {
		$out = [];
		foreach ($cells as $key => $cell) {
			[$columnId, $value] = is_array($cell) && array_key_exists('columnId', $cell)
				? [(int)$cell['columnId'], $cell['value'] ?? null]
				: [(int)$key, $cell];
			if (isset($columns[$columnId])) {
				$out[$columns[$columnId]] = $value;
			}
		}
		return $out;
	}

	/**
	 * @return array<int, string> identifiant de colonne → champ
	 */
	private function columns(int $tableId): array {
		$out = [];
		/** @psalm-suppress UndefinedClass */
		foreach (\OCP\Server::get('OCA\\Tables\\Db\\ColumnMapper')->findAllByTable($tableId) as $c) {
			$field = self::COLUMNS[(string)$c->getTitle()] ?? null;
			if ($field !== null) {
				$out[(int)$c->getId()] = $field;
			}
		}
		return $out;
	}

	/**
	 * @param object $row OCA\Tables\Model\Public\Row
	 * @param string $kind added | updated | deleted
	 */
	public function handle(object $row, string $kind): void {
		if (self::$writing || !$this->isEnabled() || $this->request->getHeader(DeckSyncService::SYNC_HEADER) !== '') {
			return;
		}
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return;
		}
		try {
			$project = $this->projectMapper->findByTableId((int)$row->tableId);
		} catch (DoesNotExistException) {
			return;
		}
		if ($project->getArchived()) {
			return;
		}
		try {
			$columns = $this->columns((int)$row->tableId);
			$values = self::cells((array)$row->values, $columns);
			$previous = self::cells((array)$row->previousValues, $columns);
			$task = $this->taskMapper->findByTableRow((int)$project->getId(), (int)$row->rowId);
			if ($task === null && !empty($values['id']) && is_numeric($values['id'])) {
				try {
					$t = $this->taskMapper->find((int)$values['id']);
					$task = (int)$t->getProjectId() === (int)$project->getId() ? $t : null;
				} catch (\Throwable) {
				}
			}
			if (!$this->permissions->can($project, $uid, PermissionService::ROLE_MEMBER)) {
				return;
			}
			$tasks = \OCP\Server::get(TaskService::class);
			if ($kind === 'deleted') {
				if ($task !== null) {
					$tasks->setTableRows((int)$project->getId(), $uid, [(string)$task->getId() => null]);
				}
				return;
			}
			if ($task === null) {
				if ($kind !== 'added' || trim((string)($values['title'] ?? '')) === '') {
					return;
				}
				$this->createFromRow($project, $uid, (int)$row->rowId, $values);
				return;
			}
			// Mise à jour : seulement les cellules modifiées
			$changed = $kind === 'updated'
				? array_filter($values, static fn ($v, $k) => !array_key_exists($k, $previous) || $previous[$k] !== $v, ARRAY_FILTER_USE_BOTH)
				: $values;
			$changes = self::changesFor($task, $changed);
			if ($changes !== []) {
				$tasks->update((int)$task->getId(), $uid, $changes);
			}
		} catch (\Throwable $e) {
			$this->logger->info('Synchronisation Tables → projet ignorée : ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createFromRow(Project $project, string $uid, int $rowId, array $values): void {
		$input = ['title' => mb_substr(trim((string)$values['title']), 0, 255)];
		$start = self::dateOf($values['start'] ?? null);
		$end = self::dateOf($values['end'] ?? null);
		if ($start !== null || $end !== null) {
			$input['startDate'] = $start ?? $end;
			$input['endDate'] = $end !== null && $end >= ($start ?? $end) ? $end : ($start ?? $end);
		}
		if (($s = self::statusOf($values['status'] ?? '')) !== null) {
			$input['status'] = $s;
		}
		if (($p = self::priorityOf($values['priority'] ?? '')) !== null) {
			$input['priority'] = $p;
		}
		$tasks = \OCP\Server::get(TaskService::class);
		$created = $tasks->create((int)$project->getId(), $uid, $input);
		$tasks->setTableRows((int)$project->getId(), $uid, [(string)$created['id'] => $rowId]);
		$task = $this->taskMapper->find((int)$created['id']);
		// N° et lien de la tâche dans la ligne
		$this->write($project, $task, ['id', 'link', 'status', 'priority']);
	}

	/**
	 * Projet → Tables : la ligne de la tâche reprend les champs modifiés.
	 *
	 * @param string[] $changes champs modifiés de la tâche (TaskService)
	 */
	public function push(Project $project, Task $task, array $changes): void {
		$map = ['title' => 'title', 'status' => 'status', 'priority' => 'priority', 'startDate' => 'start', 'endDate' => 'end', 'progress' => 'progress'];
		$fields = array_values(array_unique(array_filter(array_map(static fn ($c) => $map[$c] ?? null, $changes))));
		if (self::$writing || $fields === [] || !$task->getTableRowId() || !$project->getTableId() || !$this->isEnabled()) {
			return;
		}
		if (in_array('status', $fields, true)) {
			$fields[] = 'progress';
		}
		$this->write($project, $task, array_unique($fields));
	}

	/**
	 * @param string[] $fields
	 */
	private function write(Project $project, Task $task, array $fields): void {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || !class_exists('OCA\\Tables\\Service\\RowService')) {
			return;
		}
		$value = fn (string $f) => match ($f) {
			'id' => (int)$task->getId(),
			'title' => (string)$task->getTitle(),
			'status' => self::STATUS[$task->getStatus()] ?? (string)$task->getStatus(),
			'priority' => self::PRIORITY[(int)$task->getPriority()] ?? '',
			'start' => (string)$task->getStartDate(),
			'end' => (string)$task->getEndDate(),
			'progress' => $task->getStatus() === 'done' ? 100 : (int)$task->getProgress(),
			'link' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()]),
			default => null,
		};
		self::$writing = true;
		try {
			$data = [];
			foreach ($this->columns((int)$project->getTableId()) as $columnId => $field) {
				if (in_array($field, $fields, true)) {
					$data[] = ['columnId' => $columnId, 'value' => $value($field)];
				}
			}
			if ($data !== []) {
				/** @psalm-suppress UndefinedClass */
				\OCP\Server::get('OCA\\Tables\\Service\\RowService')->updateSet((int)$task->getTableRowId(), null, $data, $uid, (int)$project->getTableId());
			}
		} catch (\Throwable $e) {
			$this->logger->info('Mise à jour de la ligne Tables impossible : ' . $e->getMessage());
		} finally {
			self::$writing = false;
		}
	}
}
