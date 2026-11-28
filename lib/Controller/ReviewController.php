<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ReviewService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class ReviewController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ReviewService $reviews,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function state(int $id): JSONResponse {
		return $this->handle(fn () => $this->reviews->state($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function start(int $id, ?string $nextDate = null, array $attendees = []): JSONResponse {
		return $this->handle(fn () => $this->reviews->start($id, $this->uid(), $nextDate, $attendees), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $reviewId): JSONResponse {
		return $this->handle(fn () => $this->reviews->update($reviewId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function note(int $reviewId, int $taskId, string $text = ''): JSONResponse {
		return $this->handle(fn () => $this->reviews->note($reviewId, $this->uid(), $taskId, $text));
	}

	#[NoAdminRequired]
	public function addItem(int $reviewId, string $type = 'decision', string $text = '', ?string $assignee = null, ?string $due = null): JSONResponse {
		return $this->handle(fn () => $this->reviews->addItem($reviewId, $this->uid(), $type, $text, $assignee, $due), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function removeItem(int $reviewId, int $index): JSONResponse {
		return $this->handle(fn () => $this->reviews->removeItem($reviewId, $this->uid(), $index));
	}

	#[NoAdminRequired]
	public function sync(int $reviewId): JSONResponse {
		return $this->handle(fn () => $this->reviews->sync($reviewId, $this->uid()));
	}

	#[NoAdminRequired]
	public function end(int $reviewId, bool $sendEmail = false): JSONResponse {
		return $this->handle(fn () => $this->reviews->end($reviewId, $this->uid(), $sendEmail));
	}

	#[NoAdminRequired]
	public function cancel(int $reviewId): JSONResponse {
		return $this->handle(function () use ($reviewId) {
			$this->reviews->cancel($reviewId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
