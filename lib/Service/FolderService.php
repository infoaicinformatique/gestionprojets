<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Member;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;

/**
 * Intégration avec Nextcloud Files : dossier de projet, sous-dossiers de tâches
 * et partage automatique avec les membres du projet.
 */
class FolderService {
	public function __construct(
		private IRootFolder $rootFolder,
		private IShareManager $shareManager,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	public static function sanitizeName(string $name): string {
		$name = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]+/u', '-', $name) ?? '';
		$name = trim($name, " .-\t\n\r");
		if (mb_strlen($name) > 120) {
			$name = mb_substr($name, 0, 120);
		}
		return $name !== '' ? $name : 'Projet';
	}

	/**
	 * Crée le dossier du projet dans l'espace de son propriétaire.
	 */
	public function createProjectFolder(Project $project): void {
		if (!$this->settings->get('create_folder')) {
			return;
		}
		try {
			$owner = (string)$project->getOwnerId();
			$userFolder = $this->rootFolder->getUserFolder($owner);
			$rootName = (string)$this->settings->get('folder_root');
			$root = $userFolder->nodeExists($rootName) ? $userFolder->get($rootName) : $userFolder->newFolder($rootName);
			if (!$root instanceof Folder) {
				return;
			}
			$name = $root->getNonExistingName(self::sanitizeName((string)$project->getName()));
			$folder = $root->newFolder($name);
			$project->setFolderId($folder->getId());
			$project->setFolderOwner($owner);
		} catch (\Throwable $e) {
			$this->logger->error('Création du dossier de projet impossible : ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	public function getProjectFolder(Project $project): ?Folder {
		if (!$project->getFolderId() || !$project->getFolderOwner()) {
			return null;
		}
		try {
			$node = $this->rootFolder->getUserFolder((string)$project->getFolderOwner())
				->getFirstNodeById((int)$project->getFolderId());
			return $node instanceof Folder ? $node : null;
		} catch (\Throwable $e) {
			$this->logger->warning('Dossier de projet introuvable : ' . $e->getMessage());
			return null;
		}
	}

	/**
	 * Chemin du dossier de projet relatif à l'espace de l'utilisateur donné (s'il y a accès).
	 */
	public function getFolderPathFor(Project $project, string $userId): ?string {
		if (!$project->getFolderId()) {
			return null;
		}
		try {
			$userFolder = $this->rootFolder->getUserFolder($userId);
			$node = $userFolder->getFirstNodeById((int)$project->getFolderId());
			return $node !== null ? $userFolder->getRelativePath($node->getPath()) : null;
		} catch (\Throwable) {
			return null;
		}
	}

	/**
	 * Dossier de destination des pièces jointes (créé si nécessaire).
	 */
	public function getAttachmentFolder(Project $project, ?Task $task): Folder {
		$folder = $this->getProjectFolder($project);
		if ($folder === null) {
			// Le dossier a été supprimé ou n'a jamais été créé : on le (re)crée.
			$this->createProjectFolder($project);
			$folder = $this->getProjectFolder($project);
			if ($folder === null) {
				throw new \RuntimeException('Aucun dossier de projet disponible');
			}
		}
		if ($task === null) {
			return $folder;
		}
		$name = self::sanitizeName('#' . $task->getId() . ' ' . $task->getTitle());
		// Recherche d'un dossier existant pour cette tâche, même si le titre a changé
		foreach ($folder->getDirectoryListing() as $child) {
			if ($child instanceof Folder && str_starts_with($child->getName(), '#' . $task->getId() . ' ')) {
				return $child;
			}
		}
		return $folder->newFolder($name);
	}

	public function renameProjectFolder(Project $project): void {
		$folder = $this->getProjectFolder($project);
		if ($folder === null) {
			return;
		}
		try {
			$parent = $folder->getParent();
			$target = self::sanitizeName((string)$project->getName());
			if ($folder->getName() !== $target) {
				$folder->move($parent->getPath() . '/' . $parent->getNonExistingName($target));
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Renommage du dossier impossible : ' . $e->getMessage());
		}
	}

	/**
	 * Partage le dossier du projet avec un membre. Renvoie l'identifiant du partage.
	 */
	public function shareWithMember(Project $project, Member $member): ?int {
		if (!$this->settings->get('share_folder')) {
			return null;
		}
		$folder = $this->getProjectFolder($project);
		if ($folder === null) {
			return null;
		}
		$owner = (string)$project->getFolderOwner();
		if ($member->getType() === 'user' && $member->getPrincipal() === $owner) {
			return null;
		}
		try {
			$share = $this->shareManager->newShare();
			$share->setNode($folder)
				->setShareType($member->getType() === 'group' ? IShare::TYPE_GROUP : IShare::TYPE_USER)
				->setSharedWith((string)$member->getPrincipal())
				->setSharedBy($owner)
				->setShareOwner($owner)
				->setPermissions($this->permissionsForRole((string)$member->getRole()));
			$share = $this->shareManager->createShare($share);
			return (int)$share->getId();
		} catch (\Throwable $e) {
			$this->logger->warning('Partage du dossier de projet impossible : ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
	}

	public function updateSharePermissions(Member $member): void {
		if (!$member->getShareId()) {
			return;
		}
		try {
			$share = $this->shareManager->getShareById('ocinternal:' . $member->getShareId());
			$share->setPermissions($this->permissionsForRole((string)$member->getRole()));
			$this->shareManager->updateShare($share);
		} catch (\Throwable $e) {
			$this->logger->warning('Mise à jour du partage impossible : ' . $e->getMessage());
		}
	}

	public function unshare(Member $member): void {
		if (!$member->getShareId()) {
			return;
		}
		try {
			$share = $this->shareManager->getShareById('ocinternal:' . $member->getShareId());
			$this->shareManager->deleteShare($share);
		} catch (\Throwable $e) {
			$this->logger->info('Suppression du partage impossible : ' . $e->getMessage());
		}
	}

	private function permissionsForRole(string $role): int {
		return $role === PermissionService::ROLE_VIEWER
			? Constants::PERMISSION_READ
			: Constants::PERMISSION_ALL;
	}

	/**
	 * Récupère un nœud de fichier à partir de son identifiant dans l'espace d'un utilisateur.
	 */
	public function getNodeForUser(string $userId, int $fileId): ?Node {
		try {
			return $this->rootFolder->getUserFolder($userId)->getFirstNodeById($fileId);
		} catch (\Throwable) {
			return null;
		}
	}

	public function getNodeByPath(string $userId, string $path): ?Node {
		try {
			return $this->rootFolder->getUserFolder($userId)->get($path);
		} catch (\Throwable) {
			return null;
		}
	}
}
