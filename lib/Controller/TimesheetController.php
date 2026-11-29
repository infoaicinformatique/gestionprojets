<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\TimesheetService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Feuilles de temps hebdomadaires : consultation, soumission, validation, export.
 */
class TimesheetController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private TimesheetService $timesheets,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function week(string $week = '', string $userId = ''): JSONResponse {
		return $this->handle(fn () => $this->timesheets->week($this->uid(), $userId ?: null, $week ?: $this->timesheets->currentWeek()));
	}

	#[NoAdminRequired]
	public function history(): JSONResponse {
		return $this->handle(fn () => $this->timesheets->history($this->uid()));
	}

	#[NoAdminRequired]
	public function submit(string $week = '', string $comment = ''): JSONResponse {
		return $this->handle(fn () => $this->timesheets->submit($this->uid(), $week, $comment));
	}

	#[NoAdminRequired]
	public function recall(string $week = ''): JSONResponse {
		return $this->handle(fn () => $this->timesheets->recall($this->uid(), $week));
	}

	#[NoAdminRequired]
	public function approvals(string $week = ''): JSONResponse {
		return $this->handle(fn () => $this->timesheets->approvals($this->uid(), $week ?: null));
	}

	#[NoAdminRequired]
	public function decide(int $sheetId, string $decision = '', string $comment = ''): JSONResponse {
		return $this->handle(fn () => $this->timesheets->decide($this->uid(), $sheetId, $decision, $comment));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(string $from = '', string $to = '', bool $approvedOnly = true): Response {
		try {
			$csv = $this->timesheets->exportCsv($this->uid(), $from, $to, $approvedOnly);
			return new DataDownloadResponse($csv, 'feuilles-de-temps-' . $from . '-' . $to . '.csv', 'text/csv; charset=utf-8');
		} catch (\Throwable $e) {
			return $this->handle(fn () => throw $e);
		}
	}
}
