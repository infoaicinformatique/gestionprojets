<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use Closure;
use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Exception\ExternalServiceException;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

abstract class BaseController extends Controller {
	public function __construct(
		IRequest $request,
		protected IUserSession $userSession,
		protected LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	protected function uid(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new ForbiddenException('Authentification requise');
		}
		return $user->getUID();
	}

	/**
	 * Exécute l'action et convertit les exceptions métier en réponses HTTP.
	 */
	protected function handle(Closure $callback, int $status = Http::STATUS_OK): JSONResponse {
		try {
			return new JSONResponse($callback(), $status);
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (ValidationException|\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (ExternalServiceException $e) {
			$this->logger->warning($e->getMessage(), ['exception' => $e, 'app' => Application::APP_ID]);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		} catch (\Throwable $e) {
			$this->logger->error($e->getMessage(), ['exception' => $e, 'app' => Application::APP_ID]);
			return new JSONResponse(['message' => 'Erreur interne du serveur'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Paramètres JSON de la requête (corps complet).
	 */
	protected function input(): array {
		$params = $this->request->getParams();
		unset($params['_route'], $params['id'], $params['taskId'], $params['projectId'], $params['memberId'],
			$params['labelId'], $params['itemId'], $params['stakeholderId'], $params['depId'], $params['commentId'], $params['contractId'], $params['linkId']);
		return $params;
	}
}
