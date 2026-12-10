<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ProjectLayoutService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Classement personnel des projets (dossiers et ordre dans la barre latérale).
 */
class ProjectLayoutController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ProjectLayoutService $layout,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function show(): JSONResponse {
		return $this->handle(fn () => $this->layout->get($this->uid()));
	}

	#[NoAdminRequired]
	public function update(array $items = []): JSONResponse {
		return $this->handle(fn () => $this->layout->save($this->uid(), $items));
	}
}
