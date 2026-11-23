<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Search;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

class TaskSearchProvider implements IProvider {
	public function __construct(
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private PermissionService $permissions,
		private IURLGenerator $urlGenerator,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return 'gestionprojets-tasks';
	}

	public function getName(): string {
		return $this->l->t('Tâches de projet');
	}

	public function getOrder(string $route, array $routeParameters): ?int {
		return str_starts_with($route, Application::APP_ID . '.') ? 0 : 36;
	}

	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = trim($query->getTerm());
		$projectIds = $this->permissions->accessibleProjectIds($user->getUID());
		if ($term === '' || $projectIds === []) {
			return SearchResult::complete($this->getName(), []);
		}
		$offset = (int)($query->getCursor() ?? 0);
		$tasks = $this->taskMapper->search($projectIds, $term, $query->getLimit(), $offset);
		$names = [];
		foreach ($this->projectMapper->findByIds(array_map(static fn ($t) => (int)$t->getProjectId(), $tasks)) as $p) {
			$names[(int)$p->getId()] = $p->getName();
		}
		$icon = $this->urlGenerator->imagePath('core', 'actions/checkmark.svg');
		$entries = array_map(fn ($t) => new SearchResultEntry(
			'',
			(string)$t->getTitle(),
			($names[(int)$t->getProjectId()] ?? '') . ($t->getEndDate() ? ' · échéance ' . date('d/m/Y', strtotime($t->getEndDate())) : ''),
			$this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $t->getProjectId(), 'taskId' => $t->getId()]),
			$icon,
		), $tasks);
		return SearchResult::paginated($this->getName(), $entries, $offset + count($entries));
	}
}
