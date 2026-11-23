<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Activity;

use OCA\GestionProjets\AppInfo\Application;
use OCP\Activity\IFilter;
use OCP\IL10N;
use OCP\IURLGenerator;

class Filter implements IFilter {
	public function __construct(
		private IL10N $l,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getIdentifier(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l->t('Projets');
	}

	public function getPriority(): int {
		return 40;
	}

	public function getIcon(): string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function filterTypes(array $types): array {
		return array_intersect(['gestionprojets_project', 'gestionprojets_task'], $types);
	}

	public function allowedApps(): array {
		return [Application::APP_ID];
	}
}
