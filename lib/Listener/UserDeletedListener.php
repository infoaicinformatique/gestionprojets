<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * Nettoyage lors de la suppression d'un utilisateur : ses adhésions et sa ressource sont supprimées,
 * ses projets sont transférés à un autre gestionnaire si possible.
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private MemberMapper $memberMapper,
		private ProjectMapper $projectMapper,
		private ResourceMapper $resourceMapper,
		private AssignmentMapper $assignmentMapper,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof UserDeletedEvent) {
			return;
		}
		$uid = $event->getUser()->getUID();
		try {
			foreach ($this->projectMapper->findBy('owner_id', $uid) as $project) {
				$newOwner = null;
				foreach ($this->memberMapper->findByProject((int)$project->getId()) as $m) {
					if ($m->getType() === 'user' && $m->getPrincipal() !== $uid && $m->getRole() === PermissionService::ROLE_MANAGER) {
						$newOwner = $m->getPrincipal();
						break;
					}
				}
				if ($newOwner !== null) {
					$project->setOwnerId($newOwner);
					$this->projectMapper->update($project);
				} else {
					$this->logger->warning('Le projet « ' . $project->getName() . ' » n\'a plus de propriétaire');
				}
			}
			foreach ($this->memberMapper->findByPrincipal('user', $uid) as $m) {
				$this->memberMapper->delete($m);
			}
			$resource = $this->resourceMapper->findByUser($uid);
			if ($resource !== null) {
				// La ressource est conservée (historique) mais désactivée et détachée de l'utilisateur
				$resource->setActive(false);
				$resource->setUserId(null);
				$resource->setType('external');
				$this->resourceMapper->update($resource);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Nettoyage utilisateur supprimé : ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
