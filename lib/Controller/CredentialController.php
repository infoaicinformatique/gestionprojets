<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\CredentialService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Accès du projet enregistrés dans Passwords (aucun secret ne transite ici).
 */
class CredentialController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private CredentialService $credentials,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->credentials->list($id, $this->uid()));
	}

	/**
	 * @param array<string, string> $shares
	 */
	#[NoAdminRequired]
	public function create(int $id, string $passwordId = '', string $label = '', ?string $url = null, array $shares = []): JSONResponse {
		return $this->handle(fn () => $this->credentials->create($id, $this->uid(), $passwordId, $label, $url, $shares), Http::STATUS_CREATED);
	}

	/**
	 * @param array<string, string> $shares
	 */
	#[NoAdminRequired]
	public function shares(int $credentialId, array $shares = []): JSONResponse {
		return $this->handle(fn () => $this->credentials->addShares($credentialId, $this->uid(), $shares));
	}

	#[NoAdminRequired]
	public function destroy(int $credentialId): JSONResponse {
		return $this->handle(function () use ($credentialId) {
			$this->credentials->delete($credentialId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
