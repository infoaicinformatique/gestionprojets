<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\DigestService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class DigestController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private DigestService $digest,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function show(): JSONResponse {
		return $this->handle(fn () => $this->digest->preferences($this->uid()));
	}

	#[NoAdminRequired]
	public function save(): JSONResponse {
		return $this->handle(fn () => $this->digest->savePreferences($this->uid(), $this->input()));
	}

	/** Aperçu : envoie le récapitulatif tout de suite, même vide */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 5, period: 600)]
	public function preview(string $channel = ''): JSONResponse {
		return $this->handle(fn () => [
			'sent' => $this->digest->send($this->uid(), true, in_array($channel, DigestService::CHANNELS, true) ? $channel : null),
			'content' => $this->digest->build($this->uid()),
		]);
	}
}
