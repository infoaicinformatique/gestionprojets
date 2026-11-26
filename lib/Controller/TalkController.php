<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\TalkCommandService;
use OCA\GestionProjets\Service\TalkService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Messages des conversations Talk transmis au bot par webhook. Utilisé quand Talk ne prend pas en charge les bots
 * d'application (Talk 20, Nextcloud 30) ; à partir de Talk 21, les messages arrivent par l'événement BotInvokeEvent.
 * Chaque appel est signé par Talk avec le secret du bot.
 */
class TalkController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private TalkService $talk,
		private TalkCommandService $commands,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function webhook(): JSONResponse {
		$body = (string)file_get_contents('php://input');
		if (!$this->talk->verifyWebhook((string)$this->request->getHeader('X-Nextcloud-Talk-Random'),
			(string)$this->request->getHeader('X-Nextcloud-Talk-Signature'), $body)) {
			return new JSONResponse(['message' => 'Signature invalide'], Http::STATUS_UNAUTHORIZED);
		}
		$invocation = json_decode($body, true);
		if (!is_array($invocation)) {
			return new JSONResponse([], Http::STATUS_BAD_REQUEST);
		}
		$answer = $this->commands->handle($invocation);
		$token = (string)($invocation['target']['id'] ?? '');
		if ($answer !== null && $token !== '') {
			$this->talk->send($token, $answer, (int)($invocation['object']['id'] ?? 0) ?: null);
		}
		return new JSONResponse([]);
	}
}
