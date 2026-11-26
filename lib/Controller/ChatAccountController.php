<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ChatAccountService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Comptes de messagerie : les siens (tout utilisateur), ceux de tous (administrateurs).
 */
class ChatAccountController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ChatAccountService $accounts,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function mine(): JSONResponse {
		return $this->handle(fn () => $this->accounts->forUser($this->uid()));
	}

	#[NoAdminRequired]
	public function saveMine(): JSONResponse {
		return $this->handle(fn () => $this->accounts->setForUser($this->uid(), $this->input(), $this->uid()));
	}

	/** Administrateurs (pas de NoAdminRequired) */
	public function index(): JSONResponse {
		return $this->handle(fn () => $this->accounts->all());
	}

	public function save(string $userId): JSONResponse {
		return $this->handle(fn () => $this->accounts->setForUser($userId, array_diff_key($this->input(), ['userId' => 1]), $this->uid()));
	}
}
