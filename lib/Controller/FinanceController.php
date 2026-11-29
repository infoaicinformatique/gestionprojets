<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\FinanceService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Suivi financier d'un projet (valeur acquise, prévision à terminaison, refacturation).
 */
class FinanceController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private FinanceService $finance,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function show(int $id, string $from = '', string $to = ''): JSONResponse {
		return $this->handle(fn () => $this->finance->forProject($id, $this->uid(), $from ?: null, $to ?: null));
	}

	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		return $this->handle(fn () => $this->finance->update($id, $this->uid(), $this->input()));
	}
}
