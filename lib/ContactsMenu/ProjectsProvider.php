<?php

declare(strict_types=1);

namespace OCA\GestionProjets\ContactsMenu;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCP\Contacts\ContactsMenu\IActionFactory;
use OCP\Contacts\ContactsMenu\IEntry;
use OCP\Contacts\ContactsMenu\IProvider;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * Menu contact de Nextcloud (clic sur un avatar) : projets en commun avec cette personne.
 */
class ProjectsProvider implements IProvider {
	private const MAX = 3;

	public function __construct(
		private IActionFactory $actionFactory,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
		private PermissionService $permissions,
		private ProjectMapper $projectMapper,
	) {
	}

	public function process(IEntry $entry): void {
		$me = $this->userSession->getUser()?->getUID();
		$uid = $entry->getProperty('UID');
		if ($me === null || !is_string($uid) || $uid === '' || $uid === $me || !$entry->getProperty('isLocalSystemBook')) {
			return;
		}
		$common = array_intersect($this->permissions->accessibleProjectIds($me), $this->permissions->accessibleProjectIds($uid));
		if ($common === []) {
			return;
		}
		$projects = array_filter($this->projectMapper->findByIds($common), static fn ($p) => !$p->getArchived());
		usort($projects, static fn ($a, $b) => (int)$b->getUpdatedAt() <=> (int)$a->getUpdatedAt());
		$icon = $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'));
		foreach (array_slice($projects, 0, self::MAX) as $p) {
			$entry->addAction($this->actionFactory->newLinkAction(
				$icon,
				'Projet : ' . $p->getName(),
				$this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $p->getId()]),
				Application::APP_ID,
			));
		}
	}
}
