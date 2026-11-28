<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\SavedViewService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class SavedViewController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private SavedViewService $views,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->views->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id, string $name = '', array $config = [], bool $shared = false): JSONResponse {
		return $this->handle(fn () => $this->views->create($id, $this->uid(), $name, $config, $shared), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $viewId): JSONResponse {
		return $this->handle(fn () => $this->views->update($viewId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $viewId): JSONResponse {
		return $this->handle(function () use ($viewId) {
			$this->views->delete($viewId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
