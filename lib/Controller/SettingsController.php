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

	public function update(): JSONResponse {
		return $this->handle(fn () => $this->settings->update($this->input()));
	}
}
