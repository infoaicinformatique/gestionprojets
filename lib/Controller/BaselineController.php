<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\BaselineService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Plannings de référence d'un projet et écarts du planning courant.
 */
class BaselineController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private BaselineService $baselines,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->baselines->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id, string $name = ''): JSONResponse {
		return $this->handle(fn () => $this->baselines->create($id, $this->uid(), $name), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function reference(int $id, ?int $baselineId = null): JSONResponse {
		return $this->handle(fn () => $this->baselines->setReference($id, $this->uid(), $baselineId));
	}

	#[NoAdminRequired]
	public function destroy(int $id, int $baselineId): JSONResponse {
		return $this->handle(fn () => $this->baselines->delete($id, $this->uid(), $baselineId));
	}

	#[NoAdminRequired]
	public function variance(int $id): JSONResponse {
		return $this->handle(fn () => $this->baselines->variance($id, $this->uid()));
	}
}
