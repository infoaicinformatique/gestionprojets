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
		try {
			$this->dispatcher->dispatchTyped(new $class(
				self::BOT_NAME,
				$this->secret(),
				self::BOT_URL,
				'Publie les événements des projets dans leur conversation et répond aux commandes !tâche, !statut, !mes-tâches et !aide.',
				self::FEATURE_RESPONSE | self::FEATURE_EVENT,
			));
			$this->enableEvents();
			$this->appConfig->setValueString(Application::APP_ID, 'talk_bot_installed', self::BOT_VERSION);
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning('Déclaration du bot Talk impossible : ' . $e->getMessage(), ['exception' => $e]);
			return false;
		}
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
			$bot = $mapper->findByUrl(self::BOT_URL);
			if (((int)$bot->getFeatures() & self::FEATURE_EVENT) === 0) {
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

	public function send(string $token, string $message): bool {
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
					'body' => json_encode(['message' => $message, 'referenceId' => hash('sha256', $random)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
