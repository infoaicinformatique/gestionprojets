<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\SettingsService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Paramètres d'administration (réservé aux administrateurs : pas d'attribut NoAdminRequired).
 */
class SettingsController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private SettingsService $settings,
		private \OCA\GestionProjets\Service\MatrixService $matrix,
		private \OCA\GestionProjets\Service\MattermostService $mattermost,
		private \OCA\GestionProjets\Service\RocketChatService $rocketchat,
		private \OCP\IURLGenerator $urlGenerator,
		private \OCA\GestionProjets\Service\MailInboxService $inbox,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	public function get(): JSONResponse {
		return $this->handle(fn () => $this->settings->getPublic());
	}

	/**
	 * Teste la connexion au serveur Matrix avec les paramètres enregistrés.
	 */
	public function testMatrix(): JSONResponse {
		return $this->handle(fn () => ['userId' => $this->matrix->whoami()]);
	}

	/**
	 * Teste la connexion à Rocket.Chat : compte du bot.
	 */
	public function testRocketchat(): JSONResponse {
		return $this->handle(fn () => $this->rocketchat->test() + [
			'webhookUrl' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.rocket_chat.webhook'),
		]);
	}

	/**
	 * Teste la connexion à Mattermost : compte du bot et équipe.
	 */
	public function testMattermost(): JSONResponse {
		return $this->handle(fn () => $this->mattermost->test() + [
			'commandUrl' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.mattermost.command'),
		]);
	}

	/**
	 * E-mail → tâche : test de la connexion IMAP, relève immédiate, derniers messages traités.
	 */
	public function testInbox(): JSONResponse {
		return $this->handle(fn () => $this->inbox->test());
	}

	public function runInbox(): JSONResponse {
		return $this->handle(fn () => $this->inbox->run());
	}

	public function inboxLog(): JSONResponse {
		return $this->handle(fn () => $this->inbox->recent(30));
	}

	public function update(): JSONResponse {
		return $this->handle(fn () => $this->settings->update($this->input()));
	}
}
