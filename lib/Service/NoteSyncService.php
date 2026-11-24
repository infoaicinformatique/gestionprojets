<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\NoteLink;
use OCA\GestionProjets\Db\NoteLinkMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Cases à cocher synchronisées entre les tâches et les textes Markdown qui les citent : notes (Notes),
 * pages de Collectives, documents Text du projet…
 *
 *   - [ ] Envoyer le planning → [tâche #22](https://…/apps/gestionprojets/projects/1/tasks/22)
 *
 * Cocher la ligne termine la tâche, la décocher la rouvre ; terminer ou rouvrir la tâche dans l'application
 * (ou depuis Deck, Tâches, Talk…) coche ou décoche la ligne dans chaque texte qui la cite.
 */
class NoteSyncService {
	private const LINK = '#/apps/gestionprojets/projects/(\d+)/tasks/(\d+)(?!\d)#';
	private const CHECKBOX = '/^(\s*(?:[-*+]|\d+[.)])\s+\[)([ xX])(\])/';
	private const MAX_SIZE = 524288;

	/** Écriture en cours par l'application : l'événement correspondant est ignoré. */
	private static bool $writing = false;
	/** Fichier dont la modification est en cours de traitement (pas de réécriture en retour). */
	private static ?int $source = null;

	public function __construct(
		private NoteLinkMapper $links,
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private SettingsService $settings,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return (bool)$this->settings->get('notes_checkbox_sync');
	}

	/**
	 * Lignes qui citent une tâche : [n° de ligne, projet, tâche, état de la case (null : pas de case)].
	 *
	 * @return list<array{line: int, projectId: int, taskId: int, checked: ?bool}>
	 */
	public static function parse(string $content): array {
		$out = [];
		foreach (preg_split('/\r?\n/', $content) ?: [] as $i => $line) {
			if (!preg_match(self::LINK, $line, $m)) {
				continue;
			}
			$checked = preg_match(self::CHECKBOX, $line, $c) ? strtolower($c[2]) === 'x' : null;
			$out[] = ['line' => $i, 'projectId' => (int)$m[1], 'taskId' => (int)$m[2], 'checked' => $checked];
		}
		return $out;
	}

	/**
	 * Coche ou décoche les cases des lignes qui citent la tâche.
	 */
	public static function setChecked(string $content, int $taskId, bool $checked): string {
		$lines = preg_split('/(\r?\n)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
		foreach ($lines as $i => $line) {
			if ($i % 2 === 1 || !preg_match(self::LINK, $line, $m) || (int)$m[2] !== $taskId) {
				continue;
			}
			$lines[$i] = (string)preg_replace(self::CHECKBOX, '${1}' . ($checked ? 'x' : ' ') . '${3}', $line, 1);
		}
		return implode('', $lines);
	}

	private static function isText(File $file): bool {
		$mime = (string)$file->getMimetype();
		return ($mime === 'text/markdown' || $mime === 'text/plain' || str_ends_with(strtolower($file->getName()), '.md'))
			&& $file->getSize() <= self::MAX_SIZE;
	}

	/**
	 * Un texte a été enregistré : index des tâches citées, puis cases cochées → tâches terminées (et inversement).
	 */
	public function written(File $file): void {
		if (self::$writing || !$this->isEnabled() || !self::isText($file)) {
			return;
		}
		try {
			$content = (string)$file->getContent();
		} catch (\Throwable) {
			return;
		}
		$fileId = (int)$file->getId();
		$lines = self::parse($content);
		if ($lines === [] && $this->links->findBy('file_id', $fileId) === []) {
			return;
		}
		$this->index($fileId, $file->getOwner()?->getUID(), $lines);

		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return;
		}
		$changes = [];
		foreach ($lines as $l) {
			if ($l['checked'] !== null) {
				// Une même tâche citée deux fois : la dernière case l'emporte
				$changes[$l['taskId']] = $l;
			}
		}
		if ($changes === []) {
			return;
		}
		$tasks = \OCP\Server::get(TaskService::class);
		self::$source = $fileId;
		try {
			foreach ($this->taskMapper->findByIds(array_keys($changes)) as $task) {
				$l = $changes[(int)$task->getId()];
				if ((int)$task->getProjectId() !== $l['projectId']) {
					continue;
				}
				$status = (string)$task->getStatus();
				$target = null;
				if ($l['checked'] && !in_array($status, ['done', 'cancelled'], true)) {
					$target = 'done';
				} elseif (!$l['checked'] && $status === 'done') {
					$target = 'todo';
				}
				if ($target === null) {
					continue;
				}
				try {
					$tasks->update((int)$task->getId(), $uid, ['status' => $target]);
				} catch (\Throwable $e) {
					$this->logger->info('Case cochée sans effet sur la tâche ' . $task->getId() . ' : ' . $e->getMessage());
				}
			}
		} finally {
			self::$source = null;
		}
	}

	/**
	 * @param list<array{line: int, projectId: int, taskId: int, checked: ?bool}> $lines
	 */
	private function index(int $fileId, ?string $owner, array $lines): void {
		$wanted = array_flip(array_map(static fn ($l) => $l['taskId'], $lines));
		foreach ($this->links->findBy('file_id', $fileId) as $link) {
			if (isset($wanted[(int)$link->getTaskId()])) {
				unset($wanted[(int)$link->getTaskId()]);
			} else {
				$this->links->delete($link);
			}
		}
		foreach (array_keys($wanted) as $taskId) {
			$link = new NoteLink();
			$link->setTaskId((int)$taskId);
			$link->setFileId($fileId);
			$link->setOwner($owner);
			$link->setUpdatedAt($this->time->getTime());
			$this->links->insert($link);
		}
	}

	public function deleted(int $fileId): void {
		$this->links->deleteBy('file_id', $fileId);
	}

	/**
	 * Une tâche a été terminée ou rouverte : les textes qui la citent sont mis à jour.
	 */
	public function taskStatusChanged(Task $task, string $before): void {
		$wasDone = $before === 'done';
		$isDone = $task->getStatus() === 'done';
		if ($wasDone === $isDone || !$this->isEnabled()) {
			return;
		}
		foreach ($this->links->findBy('task_id', (int)$task->getId()) as $link) {
			if ((int)$link->getFileId() === self::$source) {
				continue;
			}
			try {
				$owner = $link->getOwner();
				$node = $owner
					? $this->rootFolder->getUserFolder($owner)->getFirstNodeById((int)$link->getFileId())
					: $this->rootFolder->getFirstNodeById((int)$link->getFileId());
				if (!$node instanceof File) {
					$this->links->delete($link);
					continue;
				}
				$content = (string)$node->getContent();
				$updated = self::setChecked($content, (int)$task->getId(), $isDone);
				if ($updated !== $content) {
					self::$writing = true;
					try {
						$node->putContent($updated);
					} finally {
						self::$writing = false;
					}
				}
			} catch (\Throwable $e) {
				$this->logger->info('Mise à jour du texte ' . $link->getFileId() . ' impossible : ' . $e->getMessage());
			}
		}
	}
}
