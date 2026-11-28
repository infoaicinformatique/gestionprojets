<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\WeatherService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class WeatherController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private WeatherService $weather,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function project(int $id): JSONResponse {
		return $this->handle(fn () => $this->weather->forProject($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function set(int $id, string $weather = '', string $comment = ''): JSONResponse {
		return $this->handle(fn () => $this->weather->set($id, $this->uid(), $weather, $comment));
	}

	#[NoAdminRequired]
	public function report(): JSONResponse {
		return $this->handle(fn () => $this->weather->report($this->uid()));
	}

	/** Administrateurs : envoyer la synthèse maintenant */
	public function send(): JSONResponse {
		return $this->handle(fn () => ['sent' => $this->weather->send()]);
	}
}
