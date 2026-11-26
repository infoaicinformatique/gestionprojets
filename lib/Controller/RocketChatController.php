<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\RocketChatService;
use OCA\GestionProjets\Service\SettingsService;
use OCA\GestionProjets\Service\TalkCommandService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Commande « !projet » de Rocket.Chat, reçue par un webhook sortant (Administration → Intégrations →
 * Nouvelle intégration → Webhook sortant, événement « Message envoyé », mot déclencheur « !projet ») :
 * « !projet statut », « !projet tâche Titre @bob 05/12 », « !projet fait 12 »…
 *
 * Le salon désigne le projet ; l'auteur est rapproché de son compte Nextcloud (même identifiant, sinon même e-mail)
 * et la commande s'exécute avec ses droits. La réponse est publiée dans le salon par Rocket.Chat.
 */
class RocketChatController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private SettingsService $settings,
		private RocketChatService $rocketchat,
		private ProjectMapper $projectMapper,
		private TalkCommandService $commands,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function webhook(): JSONResponse {
		$expected = $this->settings->getSecret('rocketchat_webhook_token');
		$token = (string)$this->request->getParam('token', '');
		if ($expected === '' || !hash_equals($expected, $token) || !$this->settings->get('rocketchat_enabled')) {
			return new JSONResponse(['text' => 'Commande non autorisée : vérifiez le jeton du webhook dans Gestion de projets.'], Http::STATUS_UNAUTHORIZED);
		}
		$authorId = (string)$this->request->getParam('user_id', '');
		// Messages des bots (dont celui de Gestion de projets) : jamais de réponse, pour éviter les boucles
		if ($this->request->getParam('bot') || $authorId === '' || $authorId === (string)$this->settings->get('rocketchat_user_id')) {
			return new JSONResponse([]);
		}
		$text = trim((string)$this->request->getParam('text', ''));
		$trigger = (string)$this->request->getParam('trigger_word', '!projet');
		if ($trigger !== '' && str_starts_with(mb_strtolower($text), mb_strtolower($trigger))) {
			$text = trim(mb_substr($text, mb_strlen($trigger)));
		}
		[$command, $args] = array_pad(preg_split('/\s+/u', $text, 2) ?: [], 2, '');
		$command = mb_strtolower(ltrim((string)$command, '!'));
		if ($command === '' || in_array($command, ['aide', 'help', 'gp'], true)) {
			return self::reply(TalkCommandService::help('!projet '));
		}
		try {
			$project = $this->projectMapper->findByRocketchatRoom((string)$this->request->getParam('channel_id', ''));
		} catch (DoesNotExistException) {
			return self::reply('Ce salon n\'est associé à aucun projet. Associez-le depuis le projet : menu ⋯ → « Associer un salon Rocket.Chat existant… ».');
		}
		try {
			$userId = $this->rocketchat->nextcloudUser($authorId);
		} catch (\Throwable $e) {
			$this->logger->warning('Commande Rocket.Chat : compte introuvable : ' . $e->getMessage());
			$userId = null;
		}
		if ($userId === null) {
			return self::reply('Votre compte Rocket.Chat n\'est relié à aucun compte Nextcloud (même identifiant ou même adresse e-mail).');
		}
		$answer = $this->commands->execute($project, $userId, $command, trim((string)$args));
		return self::reply($answer ?? 'Commande inconnue : `' . $command . "`.\n\n" . TalkCommandService::help('!projet '));
	}

	private static function reply(string $text): JSONResponse {
		return new JSONResponse(['text' => RocketChatService::markdown($text)]);
	}
}
