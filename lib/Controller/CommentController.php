<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\CommentService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class CommentController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private CommentService $comments,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $taskId, int $limit = 50, int $offset = 0): JSONResponse {
		return $this->handle(fn () => $this->comments->list($taskId, $this->uid(), min($limit, 200), $offset));
	}

	#[NoAdminRequired]
	public function create(int $taskId, string $message): JSONResponse {
		return $this->handle(fn () => $this->comments->create($taskId, $this->uid(), $message), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $taskId, int $commentId, string $message): JSONResponse {
		return $this->handle(fn () => $this->comments->update($taskId, $commentId, $this->uid(), $message));
	}

	#[NoAdminRequired]
	public function destroy(int $taskId, int $commentId): JSONResponse {
		return $this->handle(function () use ($taskId, $commentId) {
			$this->comments->delete($taskId, $commentId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
