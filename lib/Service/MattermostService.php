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
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Intégration Mattermost via l'API REST v4 d'un compte bot (jeton d'accès) :
 * un canal privé par projet dans l'équipe configurée, membres du projet ajoutés au canal,
 * publication des événements du projet et du point du matin.
 *
 * Les comptes sont rapprochés par identifiant (nom d'utilisateur Mattermost = identifiant Nextcloud),
 * sinon par adresse e-mail.
 */
class MattermostService {
	/** Événements pouvant être publiés dans le canal (mêmes que pour Element) */
	public const EVENTS = MatrixService::EVENTS;

	private ?array $me = null;
	/** @var array<string, array{id: string, name: string}> */
	private array $teams = [];
	/** @var array<string, ?string> identifiant Nextcloud → identifiant Mattermost */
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
		private IAppConfig $appConfig,
	) {
	}

	public function isConfigured(): bool {
		return (bool)$this->settings->get('mattermost_enabled')
			&& $this->settings->get('mattermost_url') !== ''
			&& $this->settings->get('mattermost_team') !== ''
			&& $this->settings->getSecret('mattermost_token') !== '';
	}

	/**
	 * Appel à l'API Mattermost.
	 *
	 * @throws ExternalServiceException
	 */
	private function call(string $method, string $path, ?array $body = null): array {
		$url = $this->settings->get('mattermost_url') . '/api/v4' . $path;
		$options = [
			'timeout' => 8,
			'headers' => [
				'Authorization' => 'Bearer ' . $this->settings->getSecret('mattermost_token'),
				'Accept' => 'application/json',
			],
			'nextcloud' => ['allow_local_address' => true],
		];
		if ($body !== null) {
			$options['body'] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
				$detail = is_array($json) ? (string)($json['message'] ?? '') : '';
			} catch (\Throwable) {
			}
			throw new ExternalServiceException('Erreur Mattermost' . ($detail !== '' ? ' : ' . $detail : ' : ' . $e->getMessage()), $status, $e);
		}
		$data = json_decode((string)$response->getBody(), true);
		return is_array($data) ? $data : [];
	}

	/**
	 * Compte du bot (vérifie au passage l'adresse du serveur et le jeton).
	 *
	 * @return array{id: string, username: string}
	 */
	public function me(): array {
		if ($this->me === null) {
			if ($this->settings->get('mattermost_url') === '' || $this->settings->getSecret('mattermost_token') === '') {
				throw new ValidationException('Adresse du serveur Mattermost et jeton d\'accès du bot requis');
			}
			$data = $this->call('GET', '/users/me');
			$this->me = ['id' => (string)($data['id'] ?? ''), 'username' => (string)($data['username'] ?? '')];
		}
		return $this->me;
	}

	/**
	 * Équipe par son nom (celui des adresses, ex. « palmbeach ») ou son identifiant.
	 *
	 * @return array{id: string, name: string}
	 */
	public function team(?string $ref = null): array {
		$ref = trim($ref ?? (string)$this->settings->get('mattermost_team'));
		if ($ref === '') {
			throw new ValidationException('Équipe Mattermost non configurée');
		}
		if (!isset($this->teams[$ref])) {
			try {
				$data = $this->call('GET', '/teams/name/' . rawurlencode(strtolower($ref)));
			} catch (ExternalServiceException $e) {
				if (!self::isId($ref)) {
					throw new ValidationException('Équipe Mattermost « ' . $ref . ' » introuvable (le bot doit en être membre)');
				}
				$data = $this->call('GET', '/teams/' . rawurlencode($ref));
			}
			$this->teams[$ref] = ['id' => (string)($data['id'] ?? ''), 'name' => (string)($data['name'] ?? '')];
		}
		return $this->teams[$ref];
	}

	/**
	 * Test de la configuration : compte du bot et équipe.
	 *
	 * @return array{username: string, team: string}
	 */
	public function test(): array {
		$me = $this->me();
		$team = $this->team();
		return ['username' => $me['username'], 'team' => $team['name']];
	}

	/** Identifiant Mattermost (26 caractères a-z0-9). */
	public static function isId(string $value): bool {
		return (bool)preg_match('/^[a-z0-9]{26}$/', $value);
	}

	/**
	 * Nom de canal Mattermost (adresse) pour un projet : « projet-12-refonte-site-web ».
	 */
	public static function channelName(int $projectId, string $projectName): string {
		$ascii = (string)(@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $projectName) ?: $projectName);
		$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
		return rtrim(substr('projet-' . $projectId . ($slug !== '' ? '-' . $slug : ''), 0, 64), '-');
	}

	/**
	 * Canal désigné par son adresse (https://…/equipe/channels/nom), « equipe/nom », « ~nom » (équipe configurée)
	 * ou son identifiant.
	 *
	 * @return array{team: ?string, name: ?string, id: ?string}
	 */
	public static function parseChannelRef(string $ref): array {
		$ref = trim($ref);
		if (self::isId($ref)) {
			return ['team' => null, 'name' => null, 'id' => $ref];
		}
		if (preg_match('#(?:^|/)([a-z0-9][a-z0-9_-]*)/channels/([a-z0-9][a-z0-9_-]*)/?(?:[?\#].*)?$#', $ref, $m)) {
			return ['team' => $m[1], 'name' => $m[2], 'id' => null];
		}
		if (preg_match('#^([a-z0-9][a-z0-9_-]*)/([a-z0-9][a-z0-9_-]*)$#', $ref, $m)) {
			return ['team' => $m[1], 'name' => $m[2], 'id' => null];
		}
		if (preg_match('#^~?([a-z0-9][a-z0-9_-]*)$#', $ref, $m)) {
			return ['team' => null, 'name' => $m[1], 'id' => null];
		}
		throw new ValidationException('Canal Mattermost invalide : collez son adresse (https://…/equipe/channels/nom) ou son nom');
	}

	/**
	 * Compte Mattermost d'un utilisateur Nextcloud : même nom d'utilisateur, sinon même adresse e-mail.
	 */
	public function mattermostUserId(string $uid): ?string {
		if (array_key_exists($uid, $this->users)) {
			return $this->users[$uid];
		}
		$found = null;
		// Compte renseigné explicitement, sinon même nom d'utilisateur
		$username = $this->accounts->externalFor($uid, 'mattermost') ?? strtolower((string)preg_replace('/[^a-zA-Z0-9._-]/', '', $uid));
		if ($username !== '') {
			try {
				$found = (string)($this->call('GET', '/users/username/' . rawurlencode($username))['id'] ?? '') ?: null;
			} catch (ExternalServiceException) {
			}
		}
		$email = $found === null ? (string)$this->userManager->get($uid)?->getEMailAddress() : '';
		if ($email !== '') {
			try {
				$found = (string)($this->call('GET', '/users/email/' . rawurlencode($email))['id'] ?? '') ?: null;
			} catch (ExternalServiceException) {
			}
		}
		return $this->users[$uid] = $found;
	}

	/**
	 * Utilisateur Nextcloud d'un compte Mattermost (commandes « /projet ») : même identifiant, sinon même e-mail.
	 */
	public function nextcloudUser(string $mattermostUserId): ?string {
		$data = $this->call('GET', '/users/' . rawurlencode($mattermostUserId));
		$username = (string)($data['username'] ?? '');
		if ($username !== '' && ($linked = $this->accounts->userFor('mattermost', $username)) !== null) {
			return $linked;
		}
		if ($username !== '' && ($user = $this->userManager->get($username)) !== null) {
			return $user->getUID();
		}
		$email = (string)($data['email'] ?? '');
		if ($email !== '') {
			$users = $this->userManager->getByEmail($email);
			if (count($users) === 1) {
				return $users[0]->getUID();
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
	 * Crée le canal privé du projet dans l'équipe configurée et y ajoute les membres.
	 */
	public function createChannel(Project $project): string {
		if (!$this->isConfigured()) {
			throw new ValidationException('L\'intégration Mattermost n\'est pas configurée');
		}
		$team = $this->team();
		$link = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		$name = self::channelName((int)$project->getId(), (string)$project->getName());
		$data = $this->call('POST', '/channels', [
			'team_id' => $team['id'],
			'name' => $name,
			'display_name' => mb_substr((string)$project->getName(), 0, 64),
			'purpose' => mb_substr('Projet « ' . $project->getName() . ' » : événements, échéances et commandes /projet', 0, 250),
			'header' => mb_substr('[Ouvrir le projet dans Nextcloud](' . $link . ')', 0, 1024),
			'type' => 'P',
		]);
		$channelId = (string)($data['id'] ?? '');
		if ($channelId === '') {
			throw new ExternalServiceException('Le serveur Mattermost n\'a pas renvoyé d\'identifiant de canal');
		}
		$this->attach($project, $channelId, $team['name'], (string)($data['name'] ?? $name));
		$this->syncMembers($project);
		$this->post($channelId, '🚀 Canal du projet [' . $project->getName() . '](' . $link . ') créé. Les événements du projet seront publiés ici.'
			. "\nTapez `/projet aide` pour les commandes.");
		return $channelId;
	}

	/**
	 * Associe un canal existant au projet. Le bot doit pouvoir le rejoindre (canal public) ou en être déjà membre.
	 */
	public function linkChannel(Project $project, string $ref): string {
		if (!$this->isConfigured()) {
			throw new ValidationException('L\'intégration Mattermost n\'est pas configurée');
		}
		$r = self::parseChannelRef($ref);
		try {
			$channel = $r['id'] !== null
				? $this->call('GET', '/channels/' . rawurlencode($r['id']))
				: $this->call('GET', '/teams/name/' . rawurlencode($r['team'] ?? $this->team()['name']) . '/channels/name/' . rawurlencode((string)$r['name']));
		} catch (ExternalServiceException $e) {
			throw new ValidationException('Canal Mattermost introuvable. Pour un canal privé, ajoutez d\'abord le bot @'
				. $this->me()['username'] . ' au canal.');
		}
		$channelId = (string)($channel['id'] ?? '');
		try {
			$this->call('POST', '/channels/' . rawurlencode($channelId) . '/members', ['user_id' => $this->me()['id']]);
		} catch (ExternalServiceException $e) {
			// Déjà membre : sans effet ; sinon le bot ne pourra pas publier
			$this->logger->debug('Ajout du bot au canal Mattermost : ' . $e->getMessage());
		}
		$team = $this->call('GET', '/teams/' . rawurlencode((string)($channel['team_id'] ?? '')));
		$this->attach($project, $channelId, (string)($team['name'] ?? ''), (string)($channel['name'] ?? ''));
		$this->syncMembers($project);
		return $channelId;
	}

	private function attach(Project $project, string $channelId, string $teamName, string $channelName): void {
		$project->setMattermostChannelId($channelId);
		$project->setMattermostChannelUrl($teamName !== '' && $channelName !== ''
			? $this->settings->get('mattermost_url') . '/' . rawurlencode($teamName) . '/channels/' . rawurlencode($channelName)
			: null);
		$this->projectMapper->update($project);
	}

	public function unlinkChannel(Project $project): void {
		$project->setMattermostChannelId(null);
		$project->setMattermostChannelUrl(null);
		$this->projectMapper->update($project);
	}

	/**
	 * Ajoute au canal les membres du projet qui ont un compte Mattermost (déjà membres : ignorés).
	 *
	 * @param string[]|null $uids utilisateurs Nextcloud à ajouter, tous les membres si null
	 * @return int nombre de comptes Mattermost trouvés
	 */
	public function syncMembers(Project $project, ?array $uids = null): int {
		$channelId = $project->getMattermostChannelId();
		if (!$channelId || !$this->isConfigured()) {
			return 0;
		}
		$found = 0;
		$team = null;
		foreach ($uids ?? $this->projectUsers($project) as $uid) {
			$mmId = $this->mattermostUserId((string)$uid);
			if ($mmId === null) {
				continue;
			}
			$found++;
			try {
				$team ??= $this->team()['id'];
				// Membre de l'équipe d'abord (sans effet s'il l'est déjà), puis du canal
				try {
					$this->call('POST', '/teams/' . rawurlencode($team) . '/members', ['team_id' => $team, 'user_id' => $mmId]);
				} catch (ExternalServiceException) {
				}
				$this->call('POST', '/channels/' . rawurlencode($channelId) . '/members', ['user_id' => $mmId]);
			} catch (\Throwable $e) {
				$this->logger->debug('Ajout au canal Mattermost ignoré pour ' . $uid . ' : ' . $e->getMessage());
			}
		}
		return $found;
	}

	private function post(string $channelId, string $markdown, array $props = []): void {
		$this->call('POST', '/posts', ['channel_id' => $channelId, 'message' => $markdown] + ($props !== [] ? ['props' => $props] : []));
	}

	/** Événements dont le message porte les boutons d'action de la tâche (tâche encore ouverte) */
	public const ACTION_EVENTS = ['task_created', 'task_assigned', 'task_due', 'task_overdue', 'form_submission', 'task_rescheduled', 'task_rejected'];
	public const ACTIONS = ['done' => '✅ Terminer', 'take' => '🙋 Je m\'en occupe', 'postpone' => '📅 Reporter d\'une semaine'];

	/** Secret de signature des boutons (créé au premier usage, jamais transmis au navigateur) */
	private function actionSecret(): string {
		$secret = $this->appConfig->getValueString(\OCA\GestionProjets\AppInfo\Application::APP_ID, 'mattermost_action_secret', '');
		if ($secret === '') {
			$secret = bin2hex(random_bytes(32));
			$this->appConfig->setValueString(\OCA\GestionProjets\AppInfo\Application::APP_ID, 'mattermost_action_secret', $secret, false, true);
		}
		return $secret;
	}

	public function signAction(string $action, int $taskId): string {
		return hash_hmac('sha256', $action . '|' . $taskId, $this->actionSecret());
	}

	public function verifyAction(string $action, int $taskId, string $signature): bool {
		return $signature !== '' && hash_equals($this->signAction($action, $taskId), $signature);
	}

	/**
	 * Boutons interactifs Mattermost d'une tâche ouverte (Terminer, Je m'en occupe, Reporter d'une semaine).
	 */
	public function actionProps(Task $task): array {
		$url = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.mattermost.action');
		$actions = [];
		foreach (self::ACTIONS as $id => $label) {
			$actions[] = [
				'id' => 'gp' . $id,
				'name' => $label,
				'type' => 'button',
				'integration' => ['url' => $url, 'context' => [
					'action' => $id, 'taskId' => (int)$task->getId(), 'sig' => $this->signAction($id, (int)$task->getId()),
				]],
			];
		}
		return ['attachments' => [['text' => '', 'actions' => $actions]]];
	}

	/**
	 * Publie un message Markdown dans le canal du projet (ex. point du matin).
	 */
	public function postMessage(Project $project, string $markdown): bool {
		if (!$this->isConfigured() || !$project->getMattermostChannelId()) {
			return false;
		}
		try {
			$this->post((string)$project->getMattermostChannelId(), $markdown);
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning('Publication Mattermost impossible : ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Publie un événement du projet dans son canal (si l'événement est sélectionné). N'interrompt jamais l'action
	 * de l'utilisateur en cas d'erreur.
	 */
	public function publish(Project $project, ?Task $task, string $userId, string $action, array $details): void {
		if (!$project->getMattermostChannelId() || !$this->isConfigured()
			|| !in_array($action, (array)$this->settings->get('mattermost_events'), true)) {
			return;
		}
		$message = $this->formatter->format($project, $task, $userId, $action, $details);
		if ($message === null) {
			return;
		}
		$open = $task !== null && !in_array($task->getStatus(), ['done', 'cancelled'], true) && $task->getType() !== 'phase';
		try {
			$this->post((string)$project->getMattermostChannelId(), self::htmlToMarkdown($message['html']),
				$open && in_array($action, self::ACTION_EVENTS, true) ? $this->actionProps($task) : []);
		} catch (\Throwable $e) {
			$this->logger->warning('Publication Mattermost impossible : ' . $e->getMessage());
		}
	}

	/**
	 * Mise en forme HTML des événements (celle des salons Element) → Markdown de Mattermost.
	 */
	public static function htmlToMarkdown(string $html): string {
		$md = (string)preg_replace_callback('#<blockquote>(.*?)</blockquote>#s',
			static fn ($m) => "\n> " . str_replace("\n", "\n> ", trim((string)preg_replace('#<br\s*/?>\s*#', "\n", $m[1]))), $html);
		$md = (string)preg_replace(
			['#<a href="([^"]*)">(.*?)</a>#s', '#</?(b|strong)>#', '#<br\s*/?>#', '#</?code>#'],
			['[$2]($1)', '**', "\n", '`'],
			$md
		);
		return html_entity_decode(strip_tags($md), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	public function channelUrl(Project $project): ?string {
		return $project->getMattermostChannelId() ? ($project->getMattermostChannelUrl() ?: $this->settings->get('mattermost_url')) : null;
	}
}
