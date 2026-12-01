<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\PortalService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Gestion du portail client d'un projet par l'équipe : liens d'accès, options, messages.
 */
class PortalAdminController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private PortalService $portal,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->portal->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->portal->create($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id, int $linkId): JSONResponse {
		return $this->handle(fn () => $this->portal->update($id, $linkId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $id, int $linkId): JSONResponse {
		return $this->handle(function () use ($id, $linkId) {
			$this->portal->delete($id, $linkId, $this->uid());
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function reply(int $id): JSONResponse {
		return $this->handle(fn () => $this->portal->reply($id, $this->uid(), $this->request->getParams()), Http::STATUS_CREATED);
	}
}
