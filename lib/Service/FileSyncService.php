<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Dossier du projet ↔ pièces jointes : un fichier déposé dans le dossier du projet par n'importe quel moyen
 * (Fichiers, client de synchronisation, WebDAV, application mobile…) devient une pièce jointe du projet, ou de
 * la tâche si le fichier est dans son sous-dossier « #<n°> … ». Renommage, déplacement hors du dossier et
 * suppression sont suivis. Les nouvelles images rejoignent l'album Photos du projet.
 */
class FileSyncService {
	/** Fichiers temporaires ou cachés ignorés */
	private const IGNORED = '/^(\.|~\$|.*\.(part|tmp|crdownload|swp)$)/i';

	public function __construct(
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private AttachmentService $attachments,
		private PermissionService $permissions,
		private SettingsService $settings,
		private PhotosService $photos,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return (bool)$this->settings->get('files_auto_attach');
	}

	public static function isIgnored(string $name): bool {
		return preg_match(self::IGNORED, $name) === 1;
	}

	/**
	 * Numéro de la tâche d'un sous-dossier « #12 Titre ».
	 */
	public static function taskIdFromFolderName(string $name): ?int {
		return preg_match('/^#(\d+) /', $name, $m) ? (int)$m[1] : null;
	}

	/**
	 * Projet (et tâche) dont le dossier contient le nœud.
	 *
	 * @return array{0: Project, 1: ?Task}|null
	 */
	public function locate(Node $node): ?array {
		$ancestors = [];
		try {
			$parent = $node->getParent();
			// Jusqu'au dossier de l'utilisateur (/<uid>/files)
			while (substr_count(rtrim($parent->getPath(), '/'), '/') >= 3) {
				$ancestors[] = $parent;
				$parent = $parent->getParent();
			}
		} catch (\Throwable) {
		}
		if ($ancestors === []) {
			return null;
		}
		$byFolder = [];
		foreach ($this->projectMapper->findByFolderIds(array_map(static fn (Node $n) => (int)$n->getId(), $ancestors)) as $p) {
			$byFolder[(int)$p->getFolderId()] = $p;
		}
		foreach ($ancestors as $i => $folder) {
			$project = $byFolder[(int)$folder->getId()] ?? null;
			if ($project === null) {
				continue;
			}
			$task = null;
			$taskId = $i > 0 ? self::taskIdFromFolderName($ancestors[$i - 1]->getName()) : null;
			if ($taskId !== null) {
				try {
					$t = $this->taskMapper->find($taskId);
					$task = (int)$t->getProjectId() === (int)$project->getId() ? $t : null;
				} catch (\Throwable) {
				}
			}
			return [$project, $task];
		}
		return null;
	}

	/**
	 * Projet (et tâche) d'un dossier ouvert dans Fichiers : le dossier du projet lui-même ou un de ses sous-dossiers.
	 *
	 * @return array{0: Project, 1: ?Task}|null
	 */
	public function locateFolder(Node $folder): ?array {
		$own = $this->projectMapper->findByFolderIds([(int)$folder->getId()]);
		if ($own !== []) {
			return [$own[0], null];
		}
		$found = $this->locate($folder);
		if ($found !== null && $found[1] === null) {
			// Le dossier ouvert est peut-être lui-même le sous-dossier d'une tâche
			$taskId = self::taskIdFromFolderName($folder->getName());
			if ($taskId !== null) {
				try {
					$t = $this->taskMapper->find($taskId);
					if ((int)$t->getProjectId() === (int)$found[0]->getId()) {
						$found[1] = $t;
					}
				} catch (\Throwable) {
				}
			}
		}
		return $found;
	}

	private function actor(Node $node, Project $project): string {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid !== null && $this->permissions->can($project, $uid, PermissionService::ROLE_MEMBER)) {
			return $uid;
		}
		return (string)($node->getOwner()?->getUID() ?? $project->getFolderOwner());
	}

	public function created(Node $node): void {
		if (!$this->isEnabled() || !$node instanceof File || self::isIgnored($node->getName())) {
			return;
		}
		try {
			$found = $this->locate($node);
			if ($found === null) {
				return;
			}
			[$project, $task] = $found;
			if ($project->getArchived()) {
				return;
			}
			$owner = (string)($node->getOwner()?->getUID() ?? $project->getFolderOwner());
			$this->attachments->recordDropped($project, $task, $this->actor($node, $project), $node, $owner);
			$this->photos->addToAlbum($project, $node, $owner);
		} catch (\Throwable $e) {
			$this->logger->info('Rattachement automatique du fichier impossible : ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	/**
	 * Renommage ou déplacement : nom mis à jour, rattachement au nouveau projet ou à la nouvelle tâche,
	 * pièce jointe retirée si le fichier sort du dossier du projet.
	 */
	public function moved(Node $source, Node $target): void {
		if (!$this->isEnabled() || !$target instanceof File) {
			return;
		}
		try {
			$this->attachments->renamed((int)$target->getId(), $target->getName());
			$before = $this->locateByPath($source);
			$after = $this->locate($target);
			if ($before !== null && ($after === null || (int)$after[0]->getId() !== (int)$before->getId())) {
				$this->attachments->forgetFile((int)$target->getId(), (int)$before->getId());
			}
			if ($after !== null) {
				if ($before !== null && (int)$after[0]->getId() === (int)$before->getId()) {
					// Même projet : la tâche suit le sous-dossier de destination
					$this->attachments->retarget((int)$before->getId(), (int)$target->getId(), $after[1]?->getId());
				} else {
					$this->created($target);
				}
			}
		} catch (\Throwable $e) {
			$this->logger->info('Suivi du déplacement impossible : ' . $e->getMessage());
		}
	}

	/**
	 * Projet de la source d'un déplacement (le nœud n'existe plus : on remonte par le chemin).
	 */
	private function locateByPath(Node $source): ?Project {
		try {
			$parent = $source->getParent();
			$found = $this->locate($parent instanceof Folder ? $parent : $source);
			if ($found === null && $parent instanceof Folder) {
				$byFolder = $this->projectMapper->findByFolderIds([(int)$parent->getId()]);
				return $byFolder[0] ?? null;
			}
			return $found[0] ?? null;
		} catch (\Throwable) {
			return null;
		}
	}

	public function deleted(Node $node): void {
		if (!$this->isEnabled() || !$node instanceof File) {
			return;
		}
		try {
			$this->attachments->forgetFile((int)$node->getId());
		} catch (\Throwable $e) {
			$this->logger->info('Suppression de la pièce jointe impossible : ' . $e->getMessage());
		}
	}
}
