<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Search;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

class ProjectSearchProvider implements IProvider {
	public function __construct(
		private ProjectMapper $projectMapper,
		private PermissionService $permissions,
		private IURLGenerator $urlGenerator,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return 'gestionprojets-projects';
	}

	public function getName(): string {
		return $this->l->t('Projets');
	}

	public function getOrder(string $route, array $routeParameters): ?int {
		return str_starts_with($route, Application::APP_ID . '.') ? -1 : 35;
	}

	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = mb_strtolower(trim($query->getTerm()));
		$projects = $this->projectMapper->findByIds($this->permissions->accessibleProjectIds($user->getUID()));
		$icon = $this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg');
		$entries = [];
		foreach ($projects as $p) {
			$haystack = mb_strtolower($p->getName() . ' ' . $p->getCode() . ' ' . $p->getDescription());
			if ($term !== '' && !str_contains($haystack, $term)) {
				continue;
			}
			$sub = trim(($p->getCode() ? $p->getCode() . ' · ' : '') . mb_substr(strip_tags((string)$p->getDescription()), 0, 80));
			$entries[] = new SearchResultEntry(
				'',
				(string)$p->getName(),
				$sub,
				$this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $p->getId()]),
				$icon,
			);
		}
		return SearchResult::complete($this->getName(), array_slice($entries, 0, $query->getLimit()));
	}
}
