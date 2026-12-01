<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Service\PortalService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Portail client public : accès par un lien secret, sans compte Nextcloud.
 */
class PortalController extends Controller {
	public function __construct(
		IRequest $request,
		private PortalService $portal,
		private IInitialState $initialState,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function show(string $token): TemplateResponse {
		try {
			$data = $this->portal->view($token);
			$status = Http::STATUS_OK;
		} catch (NotFoundException $e) {
			$data = ['error' => $e->getMessage()];
			$status = Http::STATUS_NOT_FOUND;
		}
		$this->initialState->provideInitialState('portal', ['token' => $token] + $data);
		Util::addHeader('meta', ['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1']);
		Util::addHeader('meta', ['name' => 'robots', 'content' => 'noindex, nofollow']);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-portal');
		$response = new TemplateResponse(Application::APP_ID, 'portal', [], TemplateResponse::RENDER_AS_BASE, $status);
		$response->addHeader('Cache-Control', 'no-store');
		$response->addHeader('Referrer-Policy', 'no-referrer');
		return $response;
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function data(string $token): JSONResponse {
		return $this->handle(fn () => $this->portal->view($token));
	}

	#[PublicPage]
	#[AnonRateLimit(limit: 20, period: 300)]
	public function message(string $token): JSONResponse {
		return $this->handle(fn () => $this->portal->message($token, $this->request->getParams()), Http::STATUS_CREATED);
	}

	#[PublicPage]
	#[AnonRateLimit(limit: 20, period: 300)]
	public function decide(string $token, int $taskId): JSONResponse {
		return $this->handle(fn () => $this->portal->decide($token, $taskId, $this->request->getParams()));
	}

	#[PublicPage]
	#[AnonRateLimit(limit: 20, period: 300)]
	public function upload(string $token): JSONResponse {
		return $this->handle(fn () => $this->portal->upload($token, (array)($this->request->getUploadedFile('file') ?? []), $this->request->getParams()), Http::STATUS_CREATED);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function report(string $token, int $reportId): Response {
		try {
			[$name, $pdf] = $this->portal->reportPdf($token, $reportId);
			$response = new DataDownloadResponse($pdf, $name, 'application/pdf');
			$response->addHeader('Content-Disposition', 'inline; filename="' . rawurlencode($name) . '"');
			return $response;
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	private function handle(\Closure $callback, int $status = Http::STATUS_OK): JSONResponse {
		try {
			return new JSONResponse($callback(), $status);
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Portail client : ' . $e->getMessage(), ['exception' => $e]);
			return new JSONResponse(['message' => 'Erreur interne'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
