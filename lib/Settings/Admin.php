<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Settings;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\SettingsService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private SettingsService $settings,
		private IInitialState $initialState,
		private IGroupManager $groupManager,
	) {
	}

	public function getForm(): TemplateResponse {
		$groups = [];
		foreach ($this->groupManager->search('', 200) as $g) {
			$groups[] = ['id' => $g->getGID(), 'displayName' => $g->getDisplayName()];
		}
		$this->initialState->provideInitialState('admin-settings', $this->settings->getPublic());
		$this->initialState->provideInitialState('groups', $groups);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-admin');
		return new TemplateResponse(Application::APP_ID, 'admin');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}
}
