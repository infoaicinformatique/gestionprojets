<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;
use OCP\Talk\IBroker;
use Psr\Log\LoggerInterface;

/**
 * Intégration Nextcloud Talk : un bot « Gestion de projets » (bot d'application Talk, sans webhook)
 * publie les événements du projet dans la conversation associée.
 *
 * Le bot est déclaré auprès de Talk via l'événement public BotInstallEvent ; il doit être activé dans
 * chaque conversation par un modérateur (fait automatiquement par l'interface à la création).
 */
class TalkService {
	public const BOT_NAME = 'Gestion de projets';
	public const BOT_URL = 'nextcloudapp://gestionprojets';
	/** Bot appelé par Talk en HTTP (webhook) : Talk antérieur à la version 21, sans bots d'application */
	private const FEATURE_WEBHOOK = 1;
	private const FEATURE_RESPONSE = 2;
	/** Réception des messages des conversations (commandes « !tâche », « !statut »…) */
	private const FEATURE_EVENT = 4;
	/** Version de la déclaration du bot : à augmenter quand ses fonctions changent */
	private const BOT_VERSION = '2';

	public function __construct(
		private IBroker $broker,
		private IEventDispatcher $dispatcher,
		private IClientService $clientService,
		private IAppConfig $appConfig,
		private IURLGenerator $urlGenerator,
		private ISecureRandom $random,
		private SettingsService $settings,
		private MatrixService $formatter,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('enable_talk') && $this->broker->hasBackend();
	}

	private function secret(): string {
		$secret = $this->appConfig->getValueString(Application::APP_ID, 'talk_bot_secret', '');
		if ($secret === '') {
			$secret = $this->random->generate(64, ISecureRandom::CHAR_ALPHANUMERIC);
			$this->appConfig->setValueString(Application::APP_ID, 'talk_bot_secret', $secret, false, true);
		}
		return $secret;
	}

	/**
	 * Déclare (ou met à jour) le bot auprès de Talk. Sans effet si Talk n'est pas installé.
	 */
	public function ensureBot(bool $force = false): bool {
		$class = 'OCA\\Talk\\Events\\BotInstallEvent';
		if (!$this->isAvailable() || !class_exists($class)) {
			return false;
		}
		if (!$force && $this->appConfig->getValueString(Application::APP_ID, 'talk_bot_installed', '') === self::BOT_VERSION) {
			return true;
		}
		$description = 'Publie les événements des projets dans leur conversation et répond aux commandes !tâche, !statut, !mes-tâches et !aide.';
		try {
			$this->dispatcher->dispatchTyped(new $class(self::BOT_NAME, $this->secret(), self::BOT_URL, $description,
				self::FEATURE_RESPONSE | self::FEATURE_EVENT));
			$this->appConfig->setValueString(Application::APP_ID, 'talk_bot_url', self::BOT_URL);
		} catch (\Throwable $e) {
			// Talk 20 (Nextcloud 30) n'accepte que des bots joignables en HTTP : le bot reçoit alors les messages
			// par webhook (TalkController::webhook)
			$webhook = $this->webhookUrl();
			try {
				$this->dispatcher->dispatchTyped(new $class(self::BOT_NAME, $this->secret(), $webhook, $description,
					self::FEATURE_WEBHOOK | self::FEATURE_RESPONSE));
				$this->appConfig->setValueString(Application::APP_ID, 'talk_bot_url', $webhook);
			} catch (\Throwable $e2) {
				$this->logger->warning('Déclaration du bot Talk impossible : ' . $e2->getMessage(), ['exception' => $e2]);
				return false;
			}
		}
		$this->enableEvents();
		$this->appConfig->setValueString(Application::APP_ID, 'talk_bot_installed', self::BOT_VERSION);
		return true;
	}

	/** Adresse à laquelle Talk appelle le bot quand il ne prend pas en charge les bots d'application */
	public function webhookUrl(): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.talk.webhook');
	}

	/** Adresse sous laquelle le bot est déclaré auprès de Talk */
	public function botUrl(): string {
		return $this->appConfig->getValueString(Application::APP_ID, 'talk_bot_url', self::BOT_URL);
	}

	/**
	 * Signature d'un appel du webhook par Talk : HMAC-SHA256 (aléa + corps) avec le secret du bot.
	 */
	public function verifyWebhook(string $random, string $signature, string $body): bool {
		return $random !== '' && $signature !== ''
			&& hash_equals(hash_hmac('sha256', $random . $body, $this->secret()), strtolower($signature));
	}

	/**
	 * Talk ne met pas à jour les fonctions d'un bot déjà déclaré : on ajoute la réception des messages
	 * aux bots installés par une version précédente.
	 */
	private function enableEvents(): void {
		$class = 'OCA\\Talk\\Model\\BotServerMapper';
		if (!class_exists($class)) {
			return;
		}
		try {
			$mapper = \OCP\Server::get($class);
			$bot = $mapper->findByUrl($this->botUrl());
			if ($this->botUrl() === self::BOT_URL && ((int)$bot->getFeatures() & self::FEATURE_EVENT) === 0) {
				$bot->setFeatures((int)$bot->getFeatures() | self::FEATURE_EVENT);
				$mapper->update($bot);
			}
		} catch (\Throwable $e) {
			$this->logger->info('Fonctions du bot Talk non mises à jour : ' . $e->getMessage());
		}
	}

	/**
	 * Publie un événement dans la conversation Talk du projet. N'interrompt jamais l'action en cours.
	 */
	/** Conversation dont le bot répond déjà lui-même (commande en cours) : pas de doublon */
	private ?string $muted = null;

	public function mute(?string $token): void {
		$this->muted = $token;
	}

	public function publish(Project $project, ?Task $task, string $userId, string $action, array $details): void {
		$token = $project->getTalkToken();
		if (!$token || $token === $this->muted || !$this->isAvailable() || !$this->settings->get('talk_bot')
			|| !in_array($action, (array)$this->settings->get('talk_events'), true)) {
			return;
		}
		$message = $this->formatter->format($project, $task, $userId, $action, $details);
		if ($message === null) {
			return;
		}
		$link = $task !== null
			? $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()])
			: $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		// Le lien seul sur sa ligne est affiché par Talk sous forme de fiche (aperçu de lien de l'application)
		$this->send($token, $message['text'] . "\n" . $link);
	}

	public function send(string $token, string $message, ?int $replyTo = null): bool {
		$random = bin2hex(random_bytes(32));
		$signature = hash_hmac('sha256', $random . $message, $this->secret());
		try {
			$this->clientService->newClient()->post(
				$this->urlGenerator->getAbsoluteURL('/ocs/v2.php/apps/spreed/api/v1/bot/' . rawurlencode($token) . '/message'),
				[
					'timeout' => 8,
					'headers' => [
						'OCS-APIRequest' => 'true',
						'Accept' => 'application/json',
						'Content-Type' => 'application/json',
						'X-Nextcloud-Talk-Bot-Random' => $random,
						'X-Nextcloud-Talk-Bot-Signature' => $signature,
					],
					'body' => json_encode(['message' => $message, 'referenceId' => hash('sha256', $random)] + ($replyTo ? ['replyTo' => $replyTo] : []),
						JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
					'nextcloud' => ['allow_local_address' => true],
				],
			);
			return true;
		} catch (\Throwable $e) {
			// 401 : bot non activé dans la conversation
			$this->logger->info('Publication Talk impossible : ' . $e->getMessage());
			return false;
		}
	}
}
