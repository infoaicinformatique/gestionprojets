<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\RiskService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Registre des risques et problèmes d'un projet.
 */
class RiskController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private RiskService $risks,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->risks->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->risks->create($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $riskId): JSONResponse {
		return $this->handle(fn () => $this->risks->update($riskId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $riskId): JSONResponse {
		return $this->handle(function () use ($riskId) {
			$this->risks->delete($riskId, $this->uid());
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function mitigationTask(int $riskId): JSONResponse {
		return $this->handle(fn () => $this->risks->createMitigationTask($riskId, $this->uid()), Http::STATUS_CREATED);
	}
}
