<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Dashboard;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\TaskService;
use OCP\Dashboard\IAPIWidget;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Util;

/**
 * Widget « Mes tâches » du Tableau de bord Nextcloud.
 */
class MyTasksWidget implements IAPIWidget, IIconWidget, IButtonWidget {
	public function __construct(
		private IL10N $l,
		private IURLGenerator $urlGenerator,
		private TaskService $tasks,
	) {
	}

	public function getId(): string {
		return 'gestionprojets-my-tasks';
	}

	public function getTitle(): string {
		return $this->l->t('Mes tâches de projet');
	}

	public function getOrder(): int {
		return 20;
	}

	public function getIconClass(): string {
		return 'icon-gestionprojets';
	}

	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function getUrl(): ?string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.section', ['section' => 'my-tasks']);
	}

	public function load(): void {
		Util::addStyle(Application::APP_ID, 'dashboard');
	}

	public function getItems(string $userId, ?string $since = null, int $limit = 7): array {
		$today = date('Y-m-d');
		$items = [];
		foreach (array_slice($this->tasks->mine($userId), 0, $limit) as $t) {
			$sub = (string)($t['projectName'] ?? '');
			if (!empty($t['endDate'])) {
				$late = $t['endDate'] < $today;
				$sub .= ' · ' . ($late ? '⚠ en retard, ' : '') . 'échéance ' . date('d/m/Y', strtotime($t['endDate']));
			}
			$items[] = new WidgetItem(
				(string)$t['title'],
				$sub,
				$this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $t['projectId'], 'taskId' => $t['id']]),
				$this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')),
				(string)$t['id'],
			);
		}
		return $items;
	}

	public function getWidgetButtons(string $userId): array {
		return [
			new WidgetButton(WidgetButton::TYPE_MORE, $this->getUrl() ?? '', $this->l->t('Toutes mes tâches')),
		];
	}
}
