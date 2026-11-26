<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Settings;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\ChatAccountService;
use OCA\GestionProjets\Service\SettingsService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * Paramètres personnels : comptes de messagerie de l'utilisateur (seulement les messageries activées).
 */
class Personal implements ISettings {
	public function __construct(
		private SettingsService $settings,
		private ChatAccountService $accounts,
		private IUserSession $userSession,
		private IInitialState $initialState,
	) {
	}

	public function getForm(): TemplateResponse {
		$uid = (string)$this->userSession->getUser()?->getUID();
		$this->initialState->provideInitialState('chat-accounts', [
			'services' => array_values(array_filter([
				$this->settings->get('matrix_enabled') ? 'matrix' : null,
				$this->settings->get('mattermost_enabled') ? 'mattermost' : null,
				$this->settings->get('rocketchat_enabled') ? 'rocketchat' : null,
			])),
			'accounts' => $this->accounts->forUser($uid),
			'matrixTemplate' => (string)$this->settings->get('matrix_user_template'),
			'uid' => $uid,
		]);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-personal');
		return new TemplateResponse(Application::APP_ID, 'personal');
	}

	public function getSection(): ?string {
		$enabled = $this->settings->get('matrix_enabled') || $this->settings->get('mattermost_enabled') || $this->settings->get('rocketchat_enabled');
		return $enabled ? Application::APP_ID : null;
	}

	public function getPriority(): int {
		return 20;
	}
}
