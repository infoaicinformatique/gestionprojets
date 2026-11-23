<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Analytics\ProjectsDatasource;
use OCA\GestionProjets\Service\SettingsService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Déclare la source de données « Gestion de projets » auprès de l'application Analytics.
 *
 * @template-implements IEventListener<Event>
 */
class AnalyticsDatasourceListener implements IEventListener {
	public function __construct(
		private SettingsService $settings,
	) {
	}

	public function handle(Event $event): void {
		if (!method_exists($event, 'registerDatasource') || !$this->settings->get('analytics_integration')) {
			return;
		}
		$event->registerDatasource(ProjectsDatasource::class);
	}
}
