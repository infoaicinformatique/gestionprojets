<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\TimerService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class TimerController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private TimerService $timer,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function show(): JSONResponse {
		return $this->handle(fn () => ['timer' => $this->timer->current($this->uid())]);
	}

	#[NoAdminRequired]
	public function start(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->timer->start($taskId, $this->uid()));
	}

	#[NoAdminRequired]
	public function stop(?float $hours = null, string $comment = '', bool $discard = false): JSONResponse {
		return $this->handle(fn () => $this->timer->stop($this->uid(), $hours, $comment, $discard));
	}
}
