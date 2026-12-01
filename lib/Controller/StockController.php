<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\StockService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Stock de pièces et fournitures.
 */
class StockController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private StockService $stock,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(bool $archived = false): JSONResponse {
		return $this->handle(fn () => $this->stock->list($this->uid(), $archived));
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		return $this->handle(fn () => $this->stock->create($this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $itemId): JSONResponse {
		return $this->handle(fn () => $this->stock->update($itemId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function moves(int $itemId): JSONResponse {
		return $this->handle(fn () => $this->stock->history($itemId, $this->uid()));
	}

	#[NoAdminRequired]
	public function move(int $itemId): JSONResponse {
		return $this->handle(fn () => $this->stock->move($itemId, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function toOrder(): JSONResponse {
		return $this->handle(fn () => $this->stock->toOrder($this->uid()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(): Response {
		try {
			return new DataDownloadResponse($this->stock->exportCsv($this->uid()), 'stock.csv', 'text/csv; charset=utf-8');
		} catch (\Throwable $e) {
			return $this->handle(fn () => throw $e);
		}
	}
}
