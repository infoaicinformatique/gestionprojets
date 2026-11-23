<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCP\Comments\CommentsEntityEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;

/**
 * Déclare le type d'objet « tâche » auprès du système de commentaires Nextcloud.
 *
 * @template-implements IEventListener<CommentsEntityEvent>
 */
class CommentsEntityListener implements IEventListener {
	public function __construct(
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private IUserSession $userSession,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof CommentsEntityEvent) {
			return;
		}
		$event->addEntityCollection(Application::COMMENT_OBJECT_TYPE, function (string $id): bool {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return false;
			}
			try {
				$task = $this->taskMapper->find((int)$id);
				$this->permissions->requireRole((int)$task->getProjectId(), $user->getUID());
				return true;
			} catch (\Throwable) {
				return false;
			}
		});
	}
}
