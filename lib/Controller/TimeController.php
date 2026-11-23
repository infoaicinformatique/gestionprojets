<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\TimeService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class TimeController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private TimeService $time,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id, ?string $from = null, ?string $to = null): JSONResponse {
		return $this->handle(fn () => $this->time->listForProject($id, $this->uid(), $from, $to));
	}

	#[NoAdminRequired]
	public function forTask(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->time->listForTask($taskId, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->time->create($taskId, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		return $this->handle(fn () => $this->time->update($id, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->time->delete($id, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
