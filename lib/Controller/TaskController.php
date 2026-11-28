<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\TaskService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class TaskController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private TaskService $tasks,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->tasks->listForProject($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function mine(bool $includeDone = false): JSONResponse {
		return $this->handle(fn () => $this->tasks->mine($this->uid(), $includeDone));
	}

	#[NoAdminRequired]
	public function show(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->tasks->getDetail($taskId, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->tasks->create($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->tasks->update($taskId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $taskId): JSONResponse {
		return $this->handle(function () use ($taskId) {
			$this->tasks->delete($taskId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function reorder(int $id, array $items = []): JSONResponse {
		return $this->handle(function () use ($id, $items) {
			$this->tasks->reorder($id, $this->uid(), $items);
			return $this->tasks->listForProject($id, $this->uid());
		});
	}

	#[NoAdminRequired]
	public function bulk(int $id, array $taskIds = [], string $action = '', array $value = []): JSONResponse {
		return $this->handle(fn () => $this->tasks->bulk($id, $this->uid(), $taskIds, $action, $value));
	}

	#[NoAdminRequired]
	public function import(int $id, array $tasks = [], string $source = 'deck'): JSONResponse {
		$source = in_array($source, ['deck', 'notes'], true) ? $source : 'deck';
		return $this->handle(fn () => $this->tasks->import($id, $this->uid(), $tasks, $source), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function deckCards(int $id, array $cards = []): JSONResponse {
		return $this->handle(function () use ($id, $cards) {
			$this->tasks->setDeckCards($id, $this->uid(), $cards);
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function tableRows(int $id, array $rows = []): JSONResponse {
		return $this->handle(function () use ($id, $rows) {
			$this->tasks->setTableRows($id, $this->uid(), $rows);
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function createDependency(int $id, int $predecessorId, int $successorId, string $type = 'FS', int $lagDays = 0): JSONResponse {
		return $this->handle(fn () => $this->tasks->addDependency($id, $this->uid(), $predecessorId, $successorId, $type, $lagDays), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function updateDependency(int $depId): JSONResponse {
		return $this->handle(fn () => $this->tasks->updateDependency($depId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroyDependency(int $depId): JSONResponse {
		return $this->handle(function () use ($depId) {
			$this->tasks->deleteDependency($depId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function createChecklistItem(int $taskId, string $title): JSONResponse {
		return $this->handle(fn () => $this->tasks->addChecklistItem($taskId, $this->uid(), $title)->jsonSerialize(), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function updateChecklistItem(int $itemId): JSONResponse {
		return $this->handle(fn () => $this->tasks->updateChecklistItem($itemId, $this->uid(), $this->input())->jsonSerialize());
	}

	#[NoAdminRequired]
	public function destroyChecklistItem(int $itemId): JSONResponse {
		return $this->handle(function () use ($itemId) {
			$this->tasks->deleteChecklistItem($itemId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
