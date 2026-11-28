<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\EquipmentService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class EquipmentController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private EquipmentService $equipments,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id, bool $archived = false): JSONResponse {
		return $this->handle(fn () => $this->equipments->list($id, $this->uid(), $archived));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->equipments->create($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function show(int $equipmentId): JSONResponse {
		return $this->handle(fn () => $this->equipments->get($equipmentId, $this->uid()));
	}

	#[NoAdminRequired]
	public function byToken(string $token): JSONResponse {
		return $this->handle(fn () => $this->equipments->byToken($token, $this->uid()));
	}

	#[NoAdminRequired]
	public function update(int $equipmentId): JSONResponse {
		return $this->handle(fn () => $this->equipments->update($equipmentId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $equipmentId): JSONResponse {
		return $this->handle(function () use ($equipmentId) {
			$this->equipments->delete($equipmentId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function createPlan(int $equipmentId): JSONResponse {
		return $this->handle(fn () => $this->equipments->savePlan($equipmentId, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function updatePlan(int $equipmentId, int $planId): JSONResponse {
		return $this->handle(fn () => $this->equipments->savePlan($equipmentId, $this->uid(), $this->input(), $planId));
	}

	#[NoAdminRequired]
	public function destroyPlan(int $equipmentId, int $planId): JSONResponse {
		return $this->handle(function () use ($equipmentId, $planId) {
			$this->equipments->deletePlan($equipmentId, $planId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function intervention(int $equipmentId): JSONResponse {
		return $this->handle(fn () => $this->equipments->intervention($equipmentId, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}
}
