<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\ExternalServiceException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\Http\Client\IClientService;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Intégration Rocket.Chat via l'API REST d'un compte bot (jeton d'accès personnel + identifiant du compte) :
 * un salon privé par projet, membres du projet invités, publication des événements et du point du matin.
 *
 * Les comptes sont rapprochés par identifiant (nom d'utilisateur Rocket.Chat = identifiant Nextcloud),
 * sinon par adresse e-mail.
 */
class RocketChatService {
	private ?array $me = null;
	/** @var array<string, ?string> identifiant Nextcloud → identifiant Rocket.Chat */
	private array $users = [];

	public function __construct(
		private IClientService $clientService,
		private SettingsService $settings,
		private ProjectMapper $projectMapper,
		private MemberMapper $memberMapper,
		private PrincipalService $principals,
		private MatrixService $formatter,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private LoggerInterface $logger,
		private ChatAccountService $accounts,
	) {
	}

	public function isConfigured(): bool {
		return (bool)$this->settings->get('rocketchat_enabled')
			&& $this->settings->get('rocketchat_url') !== ''
			&& $this->settings->get('rocketchat_user_id') !== ''
			&& $this->settings->getSecret('rocketchat_token') !== '';
	}

	/**
	 * Appel à l'API Rocket.Chat (GET : paramètres dans l'adresse ; POST : corps JSON).
	 *
	 * @throws ExternalServiceException
	 */
	private function call(string $method, string $endpoint, array $params = []): array {
		$url = $this->settings->get('rocketchat_url') . '/api/v1/' . $endpoint;
		$options = [
			'timeout' => 8,
			'headers' => [
				'X-Auth-Token' => $this->settings->getSecret('rocketchat_token'),
				'X-User-Id' => (string)$this->settings->get('rocketchat_user_id'),
				'Accept' => 'application/json',
			],
			'nextcloud' => ['allow_local_address' => true],
		];
		if ($method === 'GET') {
			$url .= $params !== [] ? '?' . http_build_query($params) : '';
		} else {
			$options['body'] = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$options['headers']['Content-Type'] = 'application/json';
		}
		$client = $this->clientService->newClient();
		try {
			$response = $client->request($method, $url, $options);
		} catch (\Throwable $e) {
			$detail = '';
			$status = 0;
			try {
				$r = $client->getResponseFromThrowable($e);
				$status = $r->getStatusCode();
				$json = json_decode((string)$r->getBody(), true);
				$detail = is_array($json) ? (string)($json['error'] ?? $json['message'] ?? '') : '';
			} catch (\Throwable) {
			}
			throw new ExternalServiceException('Erreur Rocket.Chat' . ($detail !== '' ? ' : ' . $detail : ' : ' . $e->getMessage()), $status, $e);
		}
		$data = json_decode((string)$response->getBody(), true);
		if (!is_array($data) || ($data['success'] ?? true) === false) {
			throw new ExternalServiceException('Erreur Rocket.Chat : ' . (is_array($data) ? (string)($data['error'] ?? 'réponse refusée') : 'réponse illisible'));
		}
		return $data;
	}

	/**
	 * Compte du bot (vérifie au passage l'adresse du serveur, l'identifiant et le jeton).
	 *
	 * @return array{id: string, username: string}
	 */
	public function me(): array {
		if ($this->me === null) {
			if ($this->settings->get('rocketchat_url') === '' || $this->settings->get('rocketchat_user_id') === ''
				|| $this->settings->getSecret('rocketchat_token') === '') {
				throw new ValidationException('Adresse du serveur Rocket.Chat, identifiant et jeton d\'accès du bot requis');
			}
			$data = $this->call('GET', 'me');
			$this->me = ['id' => (string)($data['_id'] ?? ''), 'username' => (string)($data['username'] ?? '')];
		}
		return $this->me;
	}

	/**
	 * Nom de salon Rocket.Chat pour un projet : « projet-12-refonte-site-web ».
	 */
	public static function roomName(int $projectId, string $projectName): string {
		return MattermostService::channelName($projectId, $projectName);
	}

	/**
	 * Salon désigné par son adresse (https://…/group/nom ou /channel/nom), « #nom » ou « nom ».
	 *
	 * @return array{name: string, private: ?bool}
	 */
	public static function parseRoomRef(string $ref): array {
		$ref = trim($ref);
		if (preg_match('#/(group|channel)/([^/?\#\s]+)/?(?:[?\#].*)?$#', $ref, $m)) {
			return ['name' => rawurldecode($m[2]), 'private' => $m[1] === 'group'];
		}
		if (preg_match('#^\#?([\w.-]+)$#u', $ref, $m)) {
			return ['name' => $m[1], 'private' => null];
		}
		throw new ValidationException('Salon Rocket.Chat invalide : collez son adresse (https://…/group/nom) ou son nom');
	}

	/**
	 * Compte Rocket.Chat d'un utilisateur Nextcloud : même nom d'utilisateur, sinon même adresse e-mail.
	 */
	public function rocketUserId(string $uid): ?string {
		if (array_key_exists($uid, $this->users)) {
			return $this->users[$uid];
		}
		$found = null;
		try {
			$found = (string)($this->call('GET', 'users.info', ['username' => $this->accounts->externalFor($uid, 'rocketchat') ?? $uid])['user']['_id'] ?? '') ?: null;
		} catch (ExternalServiceException) {
		}
		$email = $found === null ? (string)$this->userManager->get($uid)?->getEMailAddress() : '';
		if ($email !== '') {
			try {
				$list = $this->call('GET', 'users.list', ['query' => json_encode(['emails.address' => $email]), 'count' => 1]);
				$found = (string)($list['users'][0]['_id'] ?? '') ?: null;
			} catch (ExternalServiceException) {
			}
		}
		return $this->users[$uid] = $found;
	}

	/**
	 * Utilisateur Nextcloud d'un compte Rocket.Chat (commande « !projet ») : même identifiant, sinon même e-mail.
	 */
	public function nextcloudUser(string $rocketUserId): ?string {
		$user = (array)($this->call('GET', 'users.info', ['userId' => $rocketUserId])['user'] ?? []);
		$username = (string)($user['username'] ?? '');
		if ($username !== '' && ($linked = $this->accounts->userFor('rocketchat', $username)) !== null) {
			return $linked;
		}
		if ($username !== '' && ($u = $this->userManager->get($username)) !== null) {
			return $u->getUID();
		}
		foreach ((array)($user['emails'] ?? []) as $e) {
			$found = $this->userManager->getByEmail((string)($e['address'] ?? ''));
			if (count($found) === 1) {
				return $found[0]->getUID();
			}
		}
		return null;
	}

	/** @return string[] utilisateurs Nextcloud du projet (membres, groupes et équipes développés, propriétaire) */
	private function projectUsers(Project $project): array {
		$uids = $this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId()));
		$uids[] = (string)$project->getOwnerId();
		return array_values(array_unique($uids));
	}

	/**
	 * Crée le salon privé du projet et y invite les membres.
	 */
	public function createRoom(Project $project): string {
		if (!$this->isConfigured()) {
			throw new ValidationException('L\'intégration Rocket.Chat n\'est pas configurée');
		}
		$link = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		$name = self::roomName((int)$project->getId(), (string)$project->getName());
		$group = (array)($this->call('POST', 'groups.create', ['name' => $name])['group'] ?? []);
		$roomId = (string)($group['_id'] ?? '');
		if ($roomId === '') {
			throw new ExternalServiceException('Le serveur Rocket.Chat n\'a pas renvoyé d\'identifiant de salon');
		}
		try {
			$this->call('POST', 'groups.setTopic', ['roomId' => $roomId, 'topic' => 'Projet « ' . $project->getName() . ' » : ' . $link]);
		} catch (ExternalServiceException $e) {
			$this->logger->debug('Sujet du salon Rocket.Chat : ' . $e->getMessage());
		}
		$this->attach($project, $roomId, (string)($group['name'] ?? $name), true);
		$this->syncMembers($project);
		$this->post($roomId, '🚀 Salon du projet [' . $project->getName() . '](' . $link . ') créé. Les événements du projet seront publiés ici.'
			. ($this->settings->getSecret('rocketchat_webhook_token') !== '' ? "\nTapez `!projet aide` pour les commandes." : ''));
		return $roomId;
	}

	/**
	 * Associe un salon existant. Le bot doit en être membre (salon privé) ou pouvoir le rejoindre (salon public).
	 */
	public function linkRoom(Project $project, string $ref): string {
		if (!$this->isConfigured()) {
			throw new ValidationException('L\'intégration Rocket.Chat n\'est pas configurée');
		}
		$r = self::parseRoomRef($ref);
		$room = null;
		$private = $r['private'];
		foreach ($private === null ? [true, false] : [$private] as $isPrivate) {
			try {
				$room = (array)($this->call('GET', $isPrivate ? 'groups.info' : 'channels.info', ['roomName' => $r['name']])[$isPrivate ? 'group' : 'channel'] ?? []);
				$private = $isPrivate;
				break;
			} catch (ExternalServiceException) {
			}
		}
		if (!$room || empty($room['_id'])) {
			throw new ValidationException('Salon Rocket.Chat introuvable. Pour un salon privé, ajoutez d\'abord le bot @'
				. $this->me()['username'] . ' au salon.');
		}
		if (!$private) {
			try {
				$this->call('POST', 'channels.join', ['roomId' => $room['_id']]);
			} catch (ExternalServiceException $e) {
				$this->logger->debug('Le bot ne peut pas rejoindre le salon Rocket.Chat : ' . $e->getMessage());
			}
		}
		$this->attach($project, (string)$room['_id'], (string)($room['name'] ?? $r['name']), (bool)$private);
		$this->syncMembers($project);
		return (string)$room['_id'];
	}

	private function attach(Project $project, string $roomId, string $name, bool $private): void {
		$project->setRocketchatRoomId($roomId);
		$project->setRocketchatRoomUrl($this->settings->get('rocketchat_url') . '/' . ($private ? 'group' : 'channel') . '/' . rawurlencode($name));
		$this->projectMapper->update($project);
	}

	public function unlinkRoom(Project $project): void {
		$project->setRocketchatRoomId(null);
		$project->setRocketchatRoomUrl(null);
		$this->projectMapper->update($project);
	}

	/**
	 * Invite au salon les membres du projet qui ont un compte Rocket.Chat (déjà membres : ignorés).
	 *
	 * @param string[]|null $uids utilisateurs Nextcloud à inviter, tous les membres si null
	 * @return int nombre de comptes Rocket.Chat trouvés
	 */
	public function syncMembers(Project $project, ?array $uids = null): int {
		$roomId = $project->getRocketchatRoomId();
		if (!$roomId || !$this->isConfigured()) {
			return 0;
		}
		$private = !str_contains((string)$project->getRocketchatRoomUrl(), '/channel/');
		$found = 0;
		foreach ($uids ?? $this->projectUsers($project) as $uid) {
			$rcId = $this->rocketUserId((string)$uid);
			if ($rcId === null) {
				continue;
			}
			$found++;
			try {
				$this->call('POST', $private ? 'groups.invite' : 'channels.invite', ['roomId' => $roomId, 'userId' => $rcId]);
			} catch (\Throwable $e) {
				$this->logger->debug('Invitation Rocket.Chat ignorée pour ' . $uid . ' : ' . $e->getMessage());
			}
		}
		return $found;
	}

	private function post(string $roomId, string $markdown, array $attachments = []): void {
		$this->call('POST', 'chat.postMessage', ['roomId' => $roomId, 'text' => $markdown] + ($attachments !== [] ? ['attachments' => $attachments] : []));
	}

	/**
	 * Boutons d'une tâche ouverte : chacun envoie la commande « !projet … » correspondante dans le salon, traitée par le
	 * webhook sortant (avec les droits de la personne qui clique). Seulement si le webhook est configuré.
	 */
	public function actionAttachments(Task $task): array {
		if ($this->settings->getSecret('rocketchat_webhook_token') === '') {
			return [];
		}
		$id = (int)$task->getId();
		$button = static fn (string $text, string $command) => [
			'type' => 'button', 'text' => $text, 'msg' => '!projet ' . $command . ' ' . $id,
			'msg_in_chat_window' => true, 'msg_processing_type' => 'sendMessage',
		];
		return [['button_alignment' => 'horizontal', 'actions' => [
			$button('✅ Terminer', 'fait'), $button('🙋 Je m\'en occupe', 'prendre'), $button('📅 Reporter d\'une semaine', 'reporter'),
		]]];
	}

	/**
	 * Publie un message Markdown dans le salon du projet (ex. point du matin).
	 */
	public function postMessage(Project $project, string $markdown): bool {
		if (!$this->isConfigured() || !$project->getRocketchatRoomId()) {
			return false;
		}
		try {
			$this->post((string)$project->getRocketchatRoomId(), self::markdown($markdown));
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning('Publication Rocket.Chat impossible : ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Rocket.Chat met en gras avec une seule étoile (*gras*) ; le reste du Markdown est le même.
	 */
	public static function markdown(string $markdown): string {
		return (string)preg_replace('/\*\*(.+?)\*\*/us', '*$1*', $markdown);
	}

	/**
	 * Publie un événement du projet dans son salon (si l'événement est sélectionné). N'interrompt jamais l'action
	 * de l'utilisateur en cas d'erreur.
	 */
	public function publish(Project $project, ?Task $task, string $userId, string $action, array $details): void {
		if (!$project->getRocketchatRoomId() || !$this->isConfigured()
			|| !in_array($action, (array)$this->settings->get('rocketchat_events'), true)) {
			return;
		}
		$message = $this->formatter->format($project, $task, $userId, $action, $details);
		if ($message === null) {
			return;
		}
		$open = $task !== null && !in_array($task->getStatus(), ['done', 'cancelled'], true) && $task->getType() !== 'phase';
		try {
			$this->post((string)$project->getRocketchatRoomId(), self::markdown(MattermostService::htmlToMarkdown($message['html'])),
				$open && in_array($action, MattermostService::ACTION_EVENTS, true) ? $this->actionAttachments($task) : []);
		} catch (\Throwable $e) {
			$this->logger->warning('Publication Rocket.Chat impossible : ' . $e->getMessage());
		}
	}

	public function roomUrl(Project $project): ?string {
		return $project->getRocketchatRoomId() ? ($project->getRocketchatRoomUrl() ?: $this->settings->get('rocketchat_url')) : null;
	}

	/** Test de la configuration : compte du bot. */
	public function test(): array {
		return ['username' => $this->me()['username']];
	}
}
