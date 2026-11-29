<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\CrossDependencyService;
use OCA\GestionProjets\Service\LevelingService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Nivellement de la charge et dépendances entre projets.
 */
class PlanningController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private LevelingService $leveling,
		private CrossDependencyService $xdeps,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function leveling(?int $projectId = null, int $days = 56): JSONResponse {
		return $this->handle(fn () => $this->leveling->suggest($this->uid(), $projectId ?: null, $days));
	}

	#[NoAdminRequired]
	public function crossDependencies(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->xdeps->forTask($taskId, $this->uid()));
	}

	#[NoAdminRequired]
	public function searchTasks(int $taskId, string $q = ''): JSONResponse {
		return $this->handle(fn () => $this->xdeps->search($taskId, $this->uid(), $q));
	}

	#[NoAdminRequired]
	public function addCrossDependency(int $taskId, int $predecessorId = 0, int $lag = 0): JSONResponse {
		return $this->handle(fn () => $this->xdeps->add($taskId, $predecessorId, $lag, $this->uid()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function removeCrossDependency(int $depId): JSONResponse {
		return $this->handle(function () use ($depId) {
			$this->xdeps->delete($depId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
