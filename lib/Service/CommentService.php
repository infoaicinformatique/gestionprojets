<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;

/**
 * Commentaires des tâches, stockés via le gestionnaire de commentaires de Nextcloud
 * (mentions @utilisateur prises en charge et notifiées par Nextcloud).
 */
class CommentService {
	public function __construct(
		private ICommentsManager $commentsManager,
		private TaskService $tasks,
		private AssignmentMapper $assignmentMapper,
		private ResourceMapper $resourceMapper,
		private PrincipalService $principals,
		private EventService $events,
		private NotificationService $notifications,
	) {
	}

	public function serialize(IComment $c): array {
		$mentions = [];
		foreach ($c->getMentions() as $m) {
			$mentions[] = ['type' => $m['type'], 'id' => $m['id'],
				'displayName' => $m['type'] === 'user' ? $this->principals->getUserDisplayName($m['id']) : $m['id']];
		}
		return [
			'id' => (int)$c->getId(),
			'message' => $c->getMessage(),
			'actorId' => $c->getActorId(),
			'actorType' => $c->getActorType(),
			'actorDisplayName' => $c->getActorType() === 'users' ? $this->principals->getUserDisplayName($c->getActorId()) : $c->getActorId(),
			'creationDateTime' => $c->getCreationDateTime()->getTimestamp(),
			'mentions' => $mentions,
			'parentId' => $c->getParentId() !== '0' ? (int)$c->getParentId() : null,
		];
	}

	public function list(int $taskId, string $userId, int $limit = 50, int $offset = 0): array {
		$this->tasks->requireTask($taskId, $userId);
		$comments = $this->commentsManager->getForObject(Application::COMMENT_OBJECT_TYPE, (string)$taskId, $limit, $offset);
		return array_map(fn (IComment $c) => $this->serialize($c), $comments);
	}

	public function create(int $taskId, string $userId, string $message): array {
		[$task, $project] = $this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_VIEWER);
		$message = trim($message);
		if ($message === '') {
			throw new ValidationException('Le commentaire est vide');
		}
		if (mb_strlen($message) > IComment::MAX_MESSAGE_LENGTH) {
			throw new ValidationException('Commentaire trop long');
		}
		$comment = $this->commentsManager->create('users', $userId, Application::COMMENT_OBJECT_TYPE, (string)$taskId);
		$comment->setMessage($message, IComment::MAX_MESSAGE_LENGTH);
		$comment->setVerb('comment');
		$this->commentsManager->save($comment);

		$this->events->log($project, $task, $userId, 'comment_added', [
			'excerpt' => mb_substr($message, 0, 140),
		]);
		\OCP\Server::get(ContractService::class)->onComment($task, $project, $userId);
		// Notification des personnes affectées à la tâche
		$userIds = [];
		$resIds = array_map(static fn ($a) => (int)$a->getResourceId(), $this->assignmentMapper->findBy('task_id', $taskId));
		foreach ($this->resourceMapper->findByIn('id', $resIds) as $r) {
			if ($r->getUserId()) {
				$userIds[] = (string)$r->getUserId();
			}
		}
		foreach ($comment->getMentions() as $m) {
			if ($m['type'] === 'user') {
				$userIds[] = $m['id'];
			}
		}
		$this->notifications->notify(array_unique($userIds), 'comment_added', $project, $task, $userId, [
			'excerpt' => mb_substr($message, 0, 140),
		]);
		return $this->serialize($comment);
	}

	public function update(int $taskId, int $commentId, string $userId, string $message): array {
		$this->tasks->requireTask($taskId, $userId);
		$comment = $this->getOwned($taskId, $commentId, $userId);
		$message = trim($message);
		if ($message === '') {
			throw new ValidationException('Le commentaire est vide');
		}
		$comment->setMessage($message, IComment::MAX_MESSAGE_LENGTH);
		$this->commentsManager->save($comment);
		return $this->serialize($comment);
	}

	public function delete(int $taskId, int $commentId, string $userId): void {
		$this->tasks->requireTask($taskId, $userId);
		$comment = $this->getOwned($taskId, $commentId, $userId);
		$this->commentsManager->delete((string)$comment->getId());
	}

	private function getOwned(int $taskId, int $commentId, string $userId): IComment {
		try {
			$comment = $this->commentsManager->get((string)$commentId);
		} catch (\Throwable) {
			throw new NotFoundException('Commentaire introuvable');
		}
		if ($comment->getObjectType() !== Application::COMMENT_OBJECT_TYPE || $comment->getObjectId() !== (string)$taskId) {
			throw new NotFoundException('Commentaire introuvable');
		}
		if ($comment->getActorType() !== 'users' || $comment->getActorId() !== $userId) {
			throw new ForbiddenException('Vous ne pouvez modifier que vos propres commentaires');
		}
		return $comment;
	}
}
