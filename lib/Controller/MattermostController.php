<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\MattermostService;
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
 * Commande « /projet » de Mattermost (commande slash personnalisée, méthode POST) :
 * « /projet statut », « /projet tâche Titre @bob 05/12 », « /projet fait 12 »…
 *
 * Mattermost envoie le jeton de la commande, le canal et l'auteur. Le canal désigne le projet ; l'auteur est rapproché
 * de son compte Nextcloud (même identifiant, sinon même e-mail) et la commande s'exécute avec ses droits.
 */
class MattermostController extends Controller {
	/** Réponses visibles de tout le canal ; les autres ne sont montrées qu'à l'auteur de la commande */
	private const PUBLIC_COMMANDS = ['tâche', 'tache', 'task', 'statut', 'status', 'avancement', 'fait', 'terminé', 'termine',
		'terminée', 'done', 'échéances', 'echeances', 'échéance', 'echeance', 'planning', 'réunion', 'reunion', 'meeting'];

	public function __construct(
		string $appName,
		IRequest $request,
		private SettingsService $settings,
		private MattermostService $mattermost,
		private ProjectMapper $projectMapper,
		private TalkCommandService $commands,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function command(): JSONResponse {
		$expected = $this->settings->getSecret('mattermost_command_token');
		$token = (string)$this->request->getParam('token', '');
		if ($expected === '' || !hash_equals($expected, $token) || !$this->settings->get('mattermost_enabled')) {
			return new JSONResponse(['text' => 'Commande non autorisée : vérifiez le jeton de la commande dans Gestion de projets.'], Http::STATUS_UNAUTHORIZED);
		}
		$text = trim((string)$this->request->getParam('text', ''));
		[$command, $args] = array_pad(preg_split('/\s+/u', $text, 2) ?: [], 2, '');
		$command = mb_strtolower(ltrim((string)$command, '!'));
		if ($command === '' || in_array($command, ['aide', 'help', 'gp'], true)) {
			return self::reply(TalkCommandService::help('/projet '), false);
		}
		try {
			$project = $this->projectMapper->findByMattermostChannel((string)$this->request->getParam('channel_id', ''));
		} catch (DoesNotExistException) {
			return self::reply('Ce canal n\'est associé à aucun projet. Associez-le depuis le projet : menu ⋯ → « Associer un canal Mattermost existant… ».', false);
		}
		try {
			$userId = $this->mattermost->nextcloudUser((string)$this->request->getParam('user_id', ''));
		} catch (\Throwable $e) {
			$this->logger->warning('Commande Mattermost : compte introuvable : ' . $e->getMessage());
			$userId = null;
		}
		if ($userId === null) {
			return self::reply('Votre compte Mattermost n\'est relié à aucun compte Nextcloud (même identifiant ou même adresse e-mail).', false);
		}
		$answer = $this->commands->execute($project, $userId, $command, trim((string)$args));
		if ($answer === null) {
			return self::reply('Commande inconnue : `' . $command . "`.\n\n" . TalkCommandService::help('/projet '), false);
		}
		$ok = !str_starts_with($answer, '⛔') && !str_starts_with($answer, '⚠️');
		return self::reply($answer, $ok && in_array($command, self::PUBLIC_COMMANDS, true));
	}

	/**
	 * Clic sur un bouton d'action d'un message (Terminer, Je m'en occupe, Reporter) : Mattermost transmet le contexte
	 * signé du bouton, l'auteur du clic et le canal. La réponse n'est montrée qu'à l'auteur du clic.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function action(): JSONResponse {
		$context = (array)$this->request->getParam('context', []);
		$action = (string)($context['action'] ?? '');
		$taskId = (int)($context['taskId'] ?? 0);
		$command = ['done' => 'fait', 'take' => 'prendre', 'postpone' => 'reporter'][$action] ?? null;
		if ($command === null || !$this->settings->get('mattermost_enabled')
			|| !$this->mattermost->verifyAction($action, $taskId, (string)($context['sig'] ?? ''))) {
			return new JSONResponse(['ephemeral_text' => 'Action refusée.'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$project = $this->projectMapper->findByMattermostChannel((string)$this->request->getParam('channel_id', ''));
			$userId = $this->mattermost->nextcloudUser((string)$this->request->getParam('user_id', ''));
		} catch (\Throwable) {
			return new JSONResponse(['ephemeral_text' => 'Ce canal n\'est associé à aucun projet.']);
		}
		if ($userId === null) {
			return new JSONResponse(['ephemeral_text' => 'Votre compte Mattermost n\'est relié à aucun compte Nextcloud.']);
		}
		$answer = $this->commands->execute($project, $userId, $command, (string)$taskId);
		return new JSONResponse(['ephemeral_text' => $answer ?? 'Action impossible.']);
	}

	private static function reply(string $text, bool $inChannel): JSONResponse {
		return new JSONResponse(['response_type' => $inChannel ? 'in_channel' : 'ephemeral', 'text' => $text]);
	}
}
