<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ContractService;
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
 * Contrats de maintenance d'un projet et respect des délais (SLA).
 */
class ContractController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ContractService $contracts,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->contracts->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->contracts->save($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id, int $contractId): JSONResponse {
		return $this->handle(fn () => $this->contracts->save($id, $this->uid(), $this->input(), $contractId));
	}

	#[NoAdminRequired]
	public function destroy(int $id, int $contractId): JSONResponse {
		return $this->handle(function () use ($id, $contractId) {
			$this->contracts->delete($id, $contractId, $this->uid());
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function compliance(int $id, string $month = ''): JSONResponse {
		return $this->handle(fn () => $this->contracts->compliance($id, $this->uid(), $month ?: null));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(int $id, string $month = ''): Response {
		try {
			$csv = $this->contracts->complianceCsv($id, $this->uid(), $month ?: null);
			return new DataDownloadResponse($csv, 'delais-' . ($month ?: date('Y-m')) . '.csv', 'text/csv; charset=utf-8');
		} catch (\Throwable $e) {
			return $this->handle(static function () use ($e) {
				throw $e;
			});
		}
	}
}
