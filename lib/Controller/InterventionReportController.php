<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\InterventionReportService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Rapports d'intervention signés par le client.
 */
class InterventionReportController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private InterventionReportService $reports,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->reports->forTask($taskId, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $taskId): JSONResponse {
		return $this->handle(fn () => $this->reports->create($taskId, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 600)]
	public function send(int $reportId, string $email = ''): JSONResponse {
		return $this->handle(fn () => $this->reports->send($reportId, $this->uid(), $email));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function pdf(int $reportId): Response {
		try {
			$r = $this->reports->get($reportId);
			return new DataDownloadResponse($this->reports->pdfContent($r, $this->uid()), $this->reports->fileName($r), 'application/pdf');
		} catch (\Throwable $e) {
			return $this->handle(fn () => throw $e);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $reportId): JSONResponse {
		return $this->handle(function () use ($reportId) {
			$this->reports->delete($reportId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
