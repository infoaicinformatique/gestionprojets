<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\AppInfo\Application;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IRequest;
use OCP\Util;

/**
 * Scripts d'intégration chargés dans les autres applications :
 * - Talk : « Créer une tâche de projet » dans le menu d'un message ;
 * - Files : action « Joindre à un projet… » et onglet « Projets » de la barre latérale.
 *
 * @template-implements IEventListener<Event>
 */
class IntegrationScriptsListener implements IEventListener {
	public function __construct(
		private IRequest $request,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof BeforeTemplateRenderedEvent) {
			if (!$event->isLoggedIn()) {
				return;
			}
			$path = $this->request->getPathInfo() ?: '';
			if (str_starts_with($path, '/call/') || str_starts_with($path, '/apps/spreed')) {
				Util::addScript(Application::APP_ID, Application::APP_ID . '-talk');
			}
			return;
		}
		// Files : LoadAdditionalScriptsEvent (liste des fichiers) et LoadSidebar (barre latérale)
		Util::addScript(Application::APP_ID, Application::APP_ID . '-files');
	}
}
