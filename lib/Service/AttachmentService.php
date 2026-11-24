<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Attachment;
use OCA\GestionProjets\Db\AttachmentMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IURLGenerator;

/**
 * Pièces jointes : fichiers téléversés dans le dossier du projet ou fichiers Nextcloud existants liés.
 */
class AttachmentService {
	public function __construct(
		private AttachmentMapper $attachmentMapper,
		private TaskService $tasks,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private FolderService $folders,
		private EventService $events,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private TagService $tags,
		private \OCA\GestionProjets\Db\ProjectMapper $projectMapper,
		private \OCA\GestionProjets\Db\TaskMapper $taskMapper,
	) {
	}

	public function serialize(Attachment $a, string $userId): array {
		$data = $a->jsonSerialize();
		$data['addedByDisplayName'] = $this->principals->getUserDisplayName($a->getAddedBy());
		$data['downloadUrl'] = $this->urlGenerator->linkToRoute('gestionprojets.attachment.download', ['id' => $a->getId()]);
		// Lien vers Files uniquement si l'utilisateur a accès au fichier dans son espace
		$node = $this->folders->getNodeForUser($userId, (int)$a->getFileId());
		$data['accessible'] = $node !== null;
		$data['filesUrl'] = $node !== null ? $this->urlGenerator->linkToRoute('files.View.showFile', ['fileid' => $a->getFileId()]) : null;
		// Aperçu seulement pour les fichiers qui en ont un (images, PDF…) : pas de requêtes en échec
		$data['previewUrl'] = $node !== null && \OCP\Server::get(\OCP\IPreview::class)->isAvailable($node)
			? $this->urlGenerator->linkToRoute('core.Preview.getPreviewByFileId', ['fileId' => $a->getFileId(), 'x' => 128, 'y' => 128, 'a' => 1])
			: null;
		$data['path'] = $node !== null ? $this->principalPath($userId, $node->getPath()) : null;
		return $data;
	}

	private function principalPath(string $userId, string $absolute): string {
		$prefix = '/' . $userId . '/files';
		return str_starts_with($absolute, $prefix) ? substr($absolute, strlen($prefix)) : $absolute;
	}

	/**
	 * @return array[]
	 */
	public function list(int $projectId, ?int $taskId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		$list = $taskId !== null
			? array_filter($this->attachmentMapper->findBy('task_id', $taskId, 'created_at', 'DESC'),
				static fn (Attachment $a) => (int)$a->getProjectId() === $projectId)
			: $this->attachmentMapper->findBy('project_id', $projectId, 'created_at', 'DESC');
		$items = array_values(array_map(fn (Attachment $a) => $this->serialize($a, $userId), $list));
		// Étiquettes collaboratives (dont celles de Recognize) des fichiers accessibles
		$tags = $this->tags->forFiles(array_map(static fn ($i) => $i['accessible'] ? (int)$i['fileId'] : 0, $items));
		foreach ($items as &$item) {
			$item['tags'] = $tags[(int)$item['fileId']]['tags'] ?? [];
			$item['analysed'] = $tags[(int)$item['fileId']]['analysed'] ?? false;
		}
		return $items;
	}

	/**
	 * Projets et tâches auxquels un fichier est joint (seulement ceux accessibles à l'utilisateur).
	 *
	 * @return list<array<string, mixed>>
	 */
	public function listByFile(int $fileId, string $userId): array {
		$roles = $this->permissions->getRoles($userId);
		$out = [];
		foreach ($this->attachmentMapper->findBy('file_id', $fileId, 'created_at', 'DESC') as $a) {
			$pid = (int)$a->getProjectId();
			if (!isset($roles[$pid])) {
				continue;
			}
			try {
				$project = $this->projectMapper->find($pid);
			} catch (\Throwable) {
				continue;
			}
			$task = null;
			if ($a->getTaskId()) {
				try {
					$task = $this->taskMapper->find((int)$a->getTaskId());
				} catch (\Throwable) {
				}
			}
			$out[] = [
				'id' => (int)$a->getId(),
				'projectId' => $pid,
				'projectName' => $project->getName(),
				'projectCode' => $project->getCode(),
				'projectColor' => $project->getColor(),
				'taskId' => $task?->getId(),
				'taskTitle' => $task?->getTitle(),
				'addedByDisplayName' => $this->principals->getUserDisplayName($a->getAddedBy()),
				'createdAt' => $a->getCreatedAt(),
				'url' => $task !== null
					? $this->urlGenerator->linkToRoute('gestionprojets.page.task', ['id' => $pid, 'taskId' => $task->getId()])
					: $this->urlGenerator->linkToRoute('gestionprojets.page.projectView', ['id' => $pid, 'view' => 'files']),
				'canRemove' => in_array($roles[$pid], [PermissionService::ROLE_MANAGER, PermissionService::ROLE_MEMBER], true) && !$project->getArchived(),
			];
		}
		return $out;
	}

	/**
	 * @return array{0: Project, 1: ?Task}
	 */
	private function resolveTarget(int $projectId, ?int $taskId, string $userId): array {
		if ($taskId !== null) {
			[$task, $project] = $this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
			if ((int)$project->getId() !== $projectId) {
				throw new NotFoundException('Tâche introuvable');
			}
			return [$project, $task];
		}
		return [$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER), null];
	}

	/**
	 * Téléversement d'un fichier dans le dossier du projet (sous-dossier de la tâche).
	 *
	 * @param array{name: string, tmp_name: string, error: int, size: int} $upload
	 */
	public function upload(int $projectId, ?int $taskId, string $userId, array $upload): array {
		[$project, $task] = $this->resolveTarget($projectId, $taskId, $userId);
		if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
			throw new ValidationException('Échec du téléversement');
		}
		$name = FolderService::sanitizeName(basename((string)$upload['name']));
		$folder = $this->folders->getAttachmentFolder($project, $task);
		$name = $folder->getNonExistingName($name);
		$handle = fopen($upload['tmp_name'], 'rb');
		if ($handle === false) {
			throw new ValidationException('Fichier illisible');
		}
		try {
			$file = $folder->newFile($name, $handle);
		} finally {
			if (is_resource($handle)) {
				fclose($handle);
			}
		}
		return $this->record($project, $task, $userId, $file, (string)$project->getFolderOwner(), 'upload');
	}

	/**
	 * Lie un fichier existant de l'espace de l'utilisateur (sélecteur de fichiers Nextcloud).
	 */
	public function link(int $projectId, ?int $taskId, string $userId, ?int $fileId, ?string $path): array {
		[$project, $task] = $this->resolveTarget($projectId, $taskId, $userId);
		$node = null;
		if ($fileId) {
			$node = $this->folders->getNodeForUser($userId, $fileId);
		} elseif ($path) {
			$node = $this->folders->getNodeByPath($userId, $path);
		}
		if ($node === null) {
			throw new NotFoundException('Fichier introuvable');
		}
		if ($node instanceof Folder) {
			throw new ValidationException('Seuls les fichiers peuvent être joints');
		}
		foreach ($this->attachmentMapper->findBy('project_id', $projectId) as $a) {
			if ((int)$a->getFileId() === (int)$node->getId() && $a->getTaskId() === $task?->getId()) {
				throw new ValidationException('Ce fichier est déjà joint');
			}
		}
		return $this->record($project, $task, $userId, $node, $userId, 'link');
	}

	/**
	 * Enregistre comme pièce jointe un fichier créé dans le dossier du projet.
	 */
	public function recordNode(Project $project, ?Task $task, string $userId, \OCP\Files\Node $node, string $owner): array {
		return $this->record($project, $task, $userId, $node, $owner, 'upload');
	}

	private function record(Project $project, ?Task $task, string $userId, \OCP\Files\Node $node, string $owner, string $mode): array {
		// Déjà enregistré (par exemple par le dépôt dans le dossier du projet, voir FileSyncService)
		$existing = $this->findInProject((int)$project->getId(), (int)$node->getId());
		if ($existing !== null) {
			if ($task !== null && !$existing->getTaskId()) {
				$existing->setTaskId($task->getId());
				$existing = $this->attachmentMapper->update($existing);
			}
			return $this->serialize($existing, $userId);
		}
		$a = new Attachment();
		$a->setProjectId((int)$project->getId());
		$a->setTaskId($task?->getId());
		$a->setFileId((int)$node->getId());
		$a->setFileOwner($owner);
		$a->setFileName($node->getName());
		$a->setMimetype($node->getMimetype());
		$a->setSize((int)$node->getSize());
		$a->setMode($mode);
		$a->setAddedBy($userId);
		$a->setCreatedAt($this->time->getTime());
		$a = $this->attachmentMapper->insert($a);
		$this->events->log($project, $task, $userId, 'attachment_added', ['fileName' => $node->getName()]);
		return $this->serialize($a, $userId);
	}

	/**
	 * Résumé du projet d'un dossier de Fichiers (bandeau affiché en tête de la liste des fichiers).
	 */
	public function projectOfFolder(int $fileId, string $userId): ?array {
		$node = $this->folders->getNodeForUser($userId, $fileId);
		if ($node === null) {
			return null;
		}
		$found = \OCP\Server::get(FileSyncService::class)->locateFolder($node);
		if ($found === null) {
			return null;
		}
		[$project, $task] = $found;
		$role = $this->permissions->getRoles($userId)[(int)$project->getId()] ?? null;
		if ($role === null) {
			return null;
		}
		$open = 0;
		$overdue = 0;
		$done = 0;
		$total = 0;
		$today = date('Y-m-d', $this->time->getTime());
		foreach ($this->taskMapper->findByProject((int)$project->getId()) as $t) {
			if ($t->getType() === 'phase' || $t->getStatus() === 'cancelled') {
				continue;
			}
			$total++;
			if ($t->getStatus() === 'done') {
				$done++;
				continue;
			}
			$open++;
			if ($t->getEndDate() && $t->getEndDate() < $today) {
				$overdue++;
			}
		}
		$pid = (int)$project->getId();
		return [
			'id' => $pid,
			'name' => $project->getName(),
			'code' => $project->getCode(),
			'color' => $project->getColor(),
			'archived' => (bool)$project->getArchived(),
			'progress' => $total > 0 ? (int)round($done / $total * 100) : 0,
			'open' => $open,
			'overdue' => $overdue,
			'url' => $this->urlGenerator->linkToRoute('gestionprojets.page.project', ['id' => $pid]),
			'filesUrl' => $this->urlGenerator->linkToRoute('gestionprojets.page.projectView', ['id' => $pid, 'view' => 'files']),
			'talkToken' => $project->getTalkToken() ?: null,
			'autoAttach' => (bool)\OCP\Server::get(SettingsService::class)->get('files_auto_attach'),
			'task' => $task === null ? null : [
				'id' => (int)$task->getId(),
				'title' => $task->getTitle(),
				'status' => $task->getStatus(),
				'endDate' => $task->getEndDate(),
				'url' => $this->urlGenerator->linkToRoute('gestionprojets.page.task', ['id' => $pid, 'taskId' => $task->getId()]),
			],
		];
	}

	public function findInProject(int $projectId, int $fileId): ?Attachment {
		foreach ($this->attachmentMapper->findBy('file_id', $fileId) as $a) {
			if ((int)$a->getProjectId() === $projectId) {
				return $a;
			}
		}
		return null;
	}

	/**
	 * Pièce jointe créée automatiquement pour un fichier déposé dans le dossier du projet (Fichiers,
	 * client de synchronisation, WebDAV…). Pas de vérification de droits : le dépôt a déjà été autorisé
	 * par le partage du dossier.
	 */
	public function recordDropped(Project $project, ?Task $task, string $userId, \OCP\Files\Node $node, string $owner): void {
		if ($this->findInProject((int)$project->getId(), (int)$node->getId()) === null) {
			$this->record($project, $task, $userId, $node, $owner, 'upload');
		}
	}

	public function retarget(int $projectId, int $fileId, ?int $taskId): void {
		$a = $this->findInProject($projectId, $fileId);
		if ($a !== null && ($a->getTaskId() ? (int)$a->getTaskId() : null) !== $taskId) {
			$a->setTaskId($taskId);
			$this->attachmentMapper->update($a);
		}
	}

	public function renamed(int $fileId, string $name): void {
		foreach ($this->attachmentMapper->findBy('file_id', $fileId) as $a) {
			if ($a->getFileName() !== $name) {
				$a->setFileName($name);
				$this->attachmentMapper->update($a);
			}
		}
	}

	/**
	 * Fichier supprimé ou sorti du dossier du projet : ses pièces jointes (dans ce projet, ou partout) disparaissent.
	 */
	public function forgetFile(int $fileId, ?int $projectId = null): void {
		foreach ($this->attachmentMapper->findBy('file_id', $fileId) as $a) {
			if ($projectId === null || (int)$a->getProjectId() === $projectId) {
				$this->attachmentMapper->delete($a);
			}
		}
	}

	public function get(int $id): Attachment {
		try {
			return $this->attachmentMapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Pièce jointe introuvable');
		}
	}

	/**
	 * Fichier à télécharger (accès contrôlé par l'appartenance au projet).
	 */
	public function getFileForDownload(int $id, string $userId): File {
		$a = $this->get($id);
		$this->permissions->requireRole((int)$a->getProjectId(), $userId);
		$node = $this->folders->getNodeForUser($userId, (int)$a->getFileId())
			?? $this->folders->getNodeForUser((string)$a->getFileOwner(), (int)$a->getFileId());
		if (!$node instanceof File) {
			throw new NotFoundException('Le fichier n\'existe plus');
		}
		return $node;
	}

	/**
	 * Retire la pièce jointe. Le fichier téléversé peut être supprimé de Files si demandé.
	 */
	public function delete(int $id, string $userId, bool $deleteFile): void {
		$a = $this->get($id);
		$project = $this->permissions->requireRole((int)$a->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if ($deleteFile && $a->getMode() === 'upload') {
			$node = $this->folders->getNodeForUser((string)$a->getFileOwner(), (int)$a->getFileId());
			if ($node !== null && $node->isDeletable()) {
				$node->delete();
			}
		}
		$this->attachmentMapper->delete($a);
		$task = null;
		if ($a->getTaskId()) {
			try {
				[$task] = $this->tasks->requireTask((int)$a->getTaskId(), $userId);
			} catch (\Throwable) {
			}
		}
		$this->events->log($project, $task, $userId, 'attachment_removed', ['fileName' => $a->getFileName()], false);
	}
}
