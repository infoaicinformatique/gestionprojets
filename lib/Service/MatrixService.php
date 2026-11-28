<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\ExternalServiceException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Intégration Element / Matrix via l'API Client-Server d'un compte « bot » :
 * création d'un salon par projet, invitation des membres et publication des événements du projet.
 *
 * L'application Nextcloud « Element » (riotchat) est utilisée, si elle est installée, pour ouvrir
 * le salon directement dans Nextcloud ; sinon un lien matrix.to (ou l'URL Element configurée) est proposé.
 */
class MatrixService {
	private const STATUS = [
		'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée',
		'done' => 'Terminée', 'cancelled' => 'Annulée', 'planned' => 'Planifié', 'active' => 'Actif',
		'on_hold' => 'En pause', 'completed' => 'Terminé',
	];

	/** Événements pouvant être publiés dans le salon */
	public const EVENTS = [
		'project_status', 'member_added', 'task_created', 'task_status', 'task_rescheduled', 'task_assigned',
		'task_deleted', 'form_submission', 'comment_added', 'attachment_added', 'time_logged', 'task_overdue', 'task_due',
		'risk_created', 'risk_critical', 'risk_occurred', 'approval_requested', 'task_approved', 'task_rejected',
	];

	public function __construct(
		private IClientService $clientService,
		private SettingsService $settings,
		private ProjectMapper $projectMapper,
		private MemberMapper $memberMapper,
		private PrincipalService $principals,
		private IURLGenerator $urlGenerator,
		private IAppManager $appManager,
		private LoggerInterface $logger,
		private ChatAccountService $accounts,
		private \OCP\IUserManager $userManager,
	) {
	}

	public function isConfigured(): bool {
		return (bool)$this->settings->get('matrix_enabled')
			&& $this->settings->get('matrix_homeserver') !== ''
			&& $this->settings->getMatrixToken() !== '';
	}

	/**
	 * Identifiant Matrix d'un utilisateur Nextcloud selon le modèle configuré (ex. « @{uid}:exemple.fr »).
	 */
	public function matrixUserId(string $uid): string {
		// Compte renseigné par l'utilisateur ou un administrateur : prioritaire sur le modèle
		$linked = $this->accounts->externalFor($uid, 'matrix');
		if ($linked !== null) {
			return $linked;
		}
		$template = (string)$this->settings->get('matrix_user_template');
		$local = strtolower(preg_replace('/[^a-zA-Z0-9._=\-\/]/', '_', $uid) ?? $uid);
		return str_replace(['{uid}', '{UID}'], [$local, $uid], $template);
	}

	/**
	 * Appel à l'API Matrix.
	 *
	 * @throws ExternalServiceException
	 */
	private function call(string $method, string $path, ?array $body = null, string $version = 'v3'): array {
		$url = $this->settings->get('matrix_homeserver') . '/_matrix/client/' . $version . $path;
		$options = [
			'timeout' => 8,
			'headers' => [
				'Authorization' => 'Bearer ' . $this->settings->getMatrixToken(),
				'Accept' => 'application/json',
			],
			'nextcloud' => ['allow_local_address' => true],
		];
		if ($body !== null) {
			$options['body'] = json_encode($body === [] ? new \stdClass() : $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$options['headers']['Content-Type'] = 'application/json';
		}
		$client = $this->clientService->newClient();
		try {
			$response = $client->request($method, $url, $options);
		} catch (\Throwable $e) {
			$detail = '';
			try {
				$r = $client->getResponseFromThrowable($e);
				$json = json_decode((string)$r->getBody(), true);
				$detail = is_array($json) ? (string)($json['error'] ?? '') : '';
			} catch (\Throwable) {
			}
			throw new ExternalServiceException('Erreur Matrix' . ($detail !== '' ? ' : ' . $detail : ' : ' . $e->getMessage()), 0, $e);
		}
		$data = json_decode((string)$response->getBody(), true);
		return is_array($data) ? $data : [];
	}

	/**
	 * Vérifie la connexion et renvoie l'identifiant du compte bot.
	 */
	public function whoami(): string {
		if ($this->settings->get('matrix_homeserver') === '' || $this->settings->getMatrixToken() === '') {
			throw new ValidationException('Serveur Matrix et jeton d\'accès requis');
		}
		$data = $this->call('GET', '/account/whoami');
		return (string)($data['user_id'] ?? '');
	}

	/**
	 * Utilisateurs Nextcloud à inviter dans le salon du projet.
	 *
	 * @return string[]
	 */
	private function memberMatrixIds(Project $project): array {
		$uids = $this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId()));
		$uids[] = (string)$project->getOwnerId();
		return array_values(array_unique(array_map([$this, 'matrixUserId'], $uids)));
	}

	/**
	 * Crée le salon Matrix du projet et y invite tous les membres.
	 */
	public function createRoom(Project $project): string {
		if (!$this->isConfigured()) {
			throw new ValidationException('L\'intégration Element / Matrix n\'est pas configurée');
		}
		$bot = $this->whoami();
		$invite = array_values(array_filter($this->memberMatrixIds($project), static fn ($id) => $id !== $bot));
		$link = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		$data = $this->call('POST', '/createRoom', [
			'name' => (string)$project->getName(),
			'topic' => 'Projet « ' . $project->getName() . ' » — ' . $link,
			'preset' => 'private_chat',
			'visibility' => 'private',
			'invite' => $invite,
			'initial_state' => [[
				'type' => 'm.room.history_visibility',
				'state_key' => '',
				'content' => ['history_visibility' => 'shared'],
			]],
		]);
		$roomId = (string)($data['room_id'] ?? '');
		if ($roomId === '') {
			throw new ExternalServiceException('Le serveur Matrix n\'a pas renvoyé d\'identifiant de salon');
		}
		$project->setMatrixRoomId($roomId);
		$this->projectMapper->update($project);
		$this->sendRaw($roomId, '🚀 Salon du projet « ' . $project->getName() . ' » créé. Les événements du projet seront publiés ici.',
			'🚀 Salon du projet <a href="' . htmlspecialchars($link) . '">' . htmlspecialchars((string)$project->getName()) . '</a> créé. Les événements du projet seront publiés ici.');
		return $roomId;
	}

	/**
	 * Associe un salon existant (identifiant !xxx:serveur ou alias #nom:serveur) au projet.
	 */
	public function linkRoom(Project $project, string $roomIdOrAlias): string {
		if (!$this->isConfigured()) {
			throw new ValidationException('L\'intégration Element / Matrix n\'est pas configurée');
		}
		$roomIdOrAlias = trim($roomIdOrAlias);
		if (!preg_match('/^[!#][^:\s]+:\S+$/', $roomIdOrAlias)) {
			throw new ValidationException('Identifiant ou alias de salon invalide (ex. #projet:exemple.fr)');
		}
		$data = $this->call('POST', '/join/' . rawurlencode($roomIdOrAlias), []);
		$roomId = (string)($data['room_id'] ?? '');
		if ($roomId === '') {
			throw new ExternalServiceException('Impossible de rejoindre ce salon');
		}
		$project->setMatrixRoomId($roomId);
		$this->projectMapper->update($project);
		$this->syncMembers($project);
		return $roomId;
	}

	/**
	 * Ajoute (ou met à jour) le widget de synthèse du projet dans son salon et l'épingle en haut du salon.
	 * Le bot doit avoir le droit de modifier l'état du salon (c'est le cas s'il l'a créé).
	 */
	public function addWidget(Project $project, string $widgetUrl): void {
		$roomId = $project->getMatrixRoomId();
		if (!$roomId || !$this->isConfigured()) {
			throw new ValidationException('Aucun salon Element n\'est associé à ce projet');
		}
		$widgetId = 'gestionprojets_' . $project->getId();
		$room = '/rooms/' . rawurlencode($roomId) . '/state/';
		$this->call('PUT', $room . 'im.vector.modular.widgets/' . rawurlencode($widgetId), [
			'id' => $widgetId,
			'type' => 'm.custom',
			'name' => 'Projet : ' . $project->getName(),
			'url' => $widgetUrl,
			'data' => ['title' => (string)$project->getName()],
			'creatorUserId' => $this->whoami(),
			'waitForIframeLoad' => true,
		]);
		// Épinglage en haut du salon (Element web / desktop)
		$this->call('PUT', $room . 'io.element.widgets.layout/', [
			'widgets' => [$widgetId => ['container' => 'top', 'index' => 0, 'width' => 100, 'height' => 45]],
		]);
	}

	public function removeWidget(Project $project): void {
		$roomId = $project->getMatrixRoomId();
		if (!$roomId || !$this->isConfigured()) {
			return;
		}
		try {
			$this->call('PUT', '/rooms/' . rawurlencode($roomId) . '/state/im.vector.modular.widgets/'
				. rawurlencode('gestionprojets_' . $project->getId()), []);
		} catch (\Throwable $e) {
			$this->logger->info('Suppression du widget Matrix impossible : ' . $e->getMessage());
		}
	}

	public function unlinkRoom(Project $project): void {
		$this->removeWidget($project);
		$project->setMatrixRoomId(null);
		$this->projectMapper->update($project);
	}

	/**
	 * Invite les membres (ex. après ajout d'un membre au projet). Les invitations déjà faites sont ignorées.
	 *
	 * @param string[]|null $uids utilisateurs Nextcloud à inviter, tous les membres si null
	 */
	public function syncMembers(Project $project, ?array $uids = null): void {
		$roomId = $project->getMatrixRoomId();
		if (!$roomId || !$this->isConfigured()) {
			return;
		}
		$ids = $uids === null ? $this->memberMatrixIds($project) : array_map([$this, 'matrixUserId'], $uids);
		foreach ($ids as $mxid) {
			try {
				$this->call('POST', '/rooms/' . rawurlencode($roomId) . '/invite', ['user_id' => $mxid]);
			} catch (\Throwable $e) {
				// Déjà membre / invité, ou compte Matrix inexistant : sans gravité
				$this->logger->debug('Invitation Matrix ignorée pour ' . $mxid . ' : ' . $e->getMessage());
			}
		}
	}

	/**
	 * Publie un message (Markdown léger : **gras**, `code`, une ligne par élément) dans le salon du projet.
	 */
	public function postMessage(Project $project, string $markdown): bool {
		if (!$this->isConfigured() || !$project->getMatrixRoomId()) {
			return false;
		}
		$plain = str_replace(['**', '`'], '', $markdown);
		$html = nl2br(preg_replace(['/\*\*(.+?)\*\*/u', '/`(.+?)`/u'], ['<strong>$1</strong>', '<code>$1</code>'],
			htmlspecialchars($markdown, ENT_NOQUOTES)) ?? '', false);
		try {
			$this->sendRaw((string)$project->getMatrixRoomId(), $plain, $html);
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning('Publication Matrix impossible : ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Envoie un message (notice HTML) ; dans un fil si $threadRoot est donné. Renvoie l'identifiant de l'événement.
	 */
	private function sendRaw(string $roomId, string $text, string $html, ?string $threadRoot = null, string $msgtype = 'm.notice'): string {
		$txn = 'gp' . bin2hex(random_bytes(8));
		$content = [
			'msgtype' => $msgtype,
			'body' => $text,
			'format' => 'org.matrix.custom.html',
			'formatted_body' => $html,
		];
		if ($threadRoot !== null) {
			$content['m.relates_to'] = [
				'rel_type' => 'm.thread',
				'event_id' => $threadRoot,
				'is_falling_back' => true,
				'm.in_reply_to' => ['event_id' => $threadRoot],
			];
		}
		$data = $this->call('PUT', '/rooms/' . rawurlencode($roomId) . '/send/m.room.message/' . $txn, $content);
		return (string)($data['event_id'] ?? '');
	}

	/**
	 * Envoie un message HTML dans le salon du projet (dans un fil si $threadRoot est donné).
	 *
	 * @return string identifiant de l'événement, '' si le salon n'est pas configuré
	 * @throws ExternalServiceException
	 */
	public function sendHtml(Project $project, string $text, string $html, ?string $threadRoot = null, bool $notice = true): string {
		if (!$this->isConfigured() || !$project->getMatrixRoomId()) {
			return '';
		}
		return $this->sendRaw((string)$project->getMatrixRoomId(), $text, $html, $threadRoot, $notice ? 'm.notice' : 'm.text');
	}

	/**
	 * Réponses d'un fil du salon du projet (les plus anciennes d'abord), hors messages du bot.
	 *
	 * @return list<array{id: string, sender: string, body: string, ts: int}>
	 */
	public function threadReplies(Project $project, string $rootEventId): array {
		if (!$this->isConfigured() || !$project->getMatrixRoomId() || $rootEventId === '') {
			return [];
		}
		$path = '/rooms/' . rawurlencode((string)$project->getMatrixRoomId()) . '/relations/' . rawurlencode($rootEventId) . '/m.thread';
		$bot = $this->botUserId();
		$out = [];
		$from = null;
		for ($page = 0; $page < 10; $page++) {
			$data = $this->call('GET', $path . '?limit=100&dir=f' . ($from !== null ? '&from=' . rawurlencode($from) : ''), null, 'v1');
			foreach ((array)($data['chunk'] ?? []) as $ev) {
				if (($ev['type'] ?? '') !== 'm.room.message' || ($ev['sender'] ?? '') === $bot) {
					continue;
				}
				$body = (string)($ev['content']['body'] ?? '');
				// Citation de réponse (« > <@x> … ») des anciens clients : retirée
				$body = trim((string)preg_replace('/^(>.*\n)+\n?/u', '', $body));
				if ($body === '') {
					continue;
				}
				$out[] = ['id' => (string)$ev['event_id'], 'sender' => (string)$ev['sender'], 'body' => $body, 'ts' => (int)($ev['origin_server_ts'] ?? 0)];
			}
			$from = $data['next_batch'] ?? null;
			if ($from === null) {
				break;
			}
		}
		usort($out, static fn ($a, $b) => $a['ts'] <=> $b['ts']);
		return $out;
	}

	private ?string $botId = null;

	public function botUserId(): string {
		if ($this->botId === null) {
			try {
				$this->botId = $this->whoami();
			} catch (\Throwable) {
				$this->botId = '';
			}
		}
		return $this->botId;
	}

	/**
	 * Compte Nextcloud d'un utilisateur Matrix : compte relié, sinon d'après le modèle d'identifiant configuré.
	 */
	public function nextcloudUser(string $matrixId): ?string {
		$linked = $this->accounts->userFor('matrix', $matrixId);
		if ($linked !== null) {
			return $linked;
		}
		$template = (string)$this->settings->get('matrix_user_template');
		$pattern = '/^' . str_replace(['\\{uid\\}', '\\{UID\\}'], '([^:]+)', preg_quote($template, '/')) . '$/i';
		if (str_contains($template, '{') && preg_match($pattern, $matrixId, $m)) {
			foreach ([$m[1], strtolower($m[1])] as $candidate) {
				if ($this->userManager->userExists($candidate)) {
					return $this->userManager->get($candidate)?->getUID();
				}
			}
		}
		return null;
	}

	/**
	 * Publie un événement du projet dans son salon (si configuré et si l'événement est sélectionné).
	 * N'interrompt jamais l'action de l'utilisateur en cas d'erreur.
	 */
	public function publish(Project $project, ?Task $task, string $userId, string $action, array $details): void {
		$roomId = $project->getMatrixRoomId();
		if (!$roomId || !$this->isConfigured() || !in_array($action, (array)$this->settings->get('matrix_events'), true)) {
			return;
		}
		$message = $this->format($project, $task, $userId, $action, $details);
		if ($message === null) {
			return;
		}
		try {
			$this->sendRaw($roomId, $message['text'], $message['html']);
		} catch (\Throwable $e) {
			$this->logger->warning('Publication Matrix impossible : ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	/**
	 * Mise en forme d'un événement en texte brut et HTML.
	 *
	 * @return array{text: string, html: string}|null
	 */
	public function format(Project $project, ?Task $task, string $userId, string $action, array $details): ?array {
		$who = $userId !== '' ? $this->principals->getUserDisplayName($userId) : '';
		$title = (string)($task?->getTitle() ?? $details['taskTitle'] ?? '');
		$taskUrl = $task !== null
			? $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()])
			: $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		$t = '« ' . $title . ' »';
		$h = '<a href="' . htmlspecialchars($taskUrl) . '">' . htmlspecialchars($title) . '</a>';
		$e = static fn ($v) => htmlspecialchars((string)$v);
		$status = static fn ($s) => self::STATUS[(string)$s] ?? (string)$s;
		$date = static fn ($d) => $d ? date('d/m/Y', (int)strtotime((string)$d)) : '';

		[$icon, $text, $html] = match ($action) {
			'project_status' => ['🏷️', "$who a passé le projet au statut « {$status($details['status'] ?? '')} »",
				$e($who) . ' a passé le projet au statut <b>' . $e($status($details['status'] ?? '')) . '</b>'],
			'member_added' => ['👤', "$who a ajouté {$details['memberName']} à l'équipe",
				$e($who) . ' a ajouté <b>' . $e($details['memberName'] ?? '') . '</b> à l\'équipe'],
			'task_created' => ['➕', "$who a créé la tâche $t", $e($who) . " a créé la tâche $h"],
			'form_submission' => ['📝', "Nouvelle demande de $who via le formulaire : $t", 'Nouvelle demande de ' . $e($who) . " via le formulaire : $h"],
			'task_status' => [($details['to'] ?? '') === 'done' ? '✅' : '🔄',
				"$who a passé $t à « {$status($details['to'] ?? '')} »",
				$e($who) . " a passé $h à <b>" . $e($status($details['to'] ?? '')) . '</b>'],
			'task_rescheduled' => ['📅', "$who a replanifié $t : {$date($details['toStart'] ?? null)} → {$date($details['toEnd'] ?? null)}",
				$e($who) . " a replanifié $h : " . $e($date($details['toStart'] ?? null)) . ' → ' . $e($date($details['toEnd'] ?? null))],
			'task_assigned' => ['🎯', "$who a affecté {$details['resourceName']} à $t",
				$e($who) . ' a affecté <b>' . $e($details['resourceName'] ?? '') . "</b> à $h"],
			'task_deleted' => ['🗑️', "$who a supprimé la tâche $t", $e($who) . ' a supprimé la tâche <b>' . $e($title) . '</b>'],
			'comment_added' => ['💬', "$who a commenté $t : " . ($details['excerpt'] ?? ''),
				$e($who) . " a commenté $h :<blockquote>" . nl2br($e($details['excerpt'] ?? '')) . '</blockquote>'],
			'attachment_added' => $title !== ''
				? ['📎', "$who a joint « {$details['fileName']} » à $t", $e($who) . ' a joint <b>' . $e($details['fileName'] ?? '') . "</b> à $h"]
				: ['📎', "$who a joint « {$details['fileName']} » au projet", $e($who) . ' a joint <b>' . $e($details['fileName'] ?? '') . '</b> au projet'],
			'time_logged' => ['⏱️', "$who a saisi {$details['hours']} h sur $t", $e($who) . ' a saisi ' . $e($details['hours'] ?? '') . " h sur $h"],
			'task_overdue' => ['⚠️', "La tâche $t est en retard (échéance le {$date($task?->getEndDate())})",
				"La tâche $h est <b>en retard</b> (échéance le " . $e($date($task?->getEndDate())) . ')'],
			'task_due' => ['⏰', "La tâche $t arrive à échéance le {$date($task?->getEndDate())}",
				"La tâche $h arrive à échéance le <b>" . $e($date($task?->getEndDate())) . '</b>'],
			'approval_requested' => ['📝', "$who demande la validation de $t à {$this->principals->getUserDisplayName((string)($details['approver'] ?? ''))}",
				$e($who) . " demande la validation de $h à <b>" . $e($this->principals->getUserDisplayName((string)($details['approver'] ?? ''))) . '</b>'],
			'task_approved' => ['👍', "$who a approuvé $t", $e($who) . " a <b>approuvé</b> $h"],
			'task_rejected' => ['👎', "$who a refusé $t : " . ($details['comment'] ?? ''),
				$e($who) . " a <b>refusé</b> $h :<blockquote>" . nl2br($e($details['comment'] ?? '')) . '</blockquote>'],
			'risk_created' => ['⚠️', "$who a identifié le risque « {$details['riskTitle']} » (criticité {$this->riskLevel($details)})",
				$e($who) . ' a identifié le risque <b>' . $e($details['riskTitle'] ?? '') . '</b> (criticité ' . $e($this->riskLevel($details)) . ')'],
			'risk_critical' => ['🚨', "Risque critique : « {$details['riskTitle']} » (score {$details['score']}/25)",
				'Risque <b>critique</b> : <b>' . $e($details['riskTitle'] ?? '') . '</b> (score ' . $e($details['score'] ?? '') . '/25)'],
			'risk_occurred' => ['🔥', "$who signale que le risque « {$details['riskTitle']} » est survenu",
				$e($who) . ' signale que le risque <b>' . $e($details['riskTitle'] ?? '') . '</b> est <b>survenu</b>'],
			default => [null, '', ''],
		};
		if ($icon === null) {
			return null;
		}
		return ['text' => "$icon $text", 'html' => "$icon $html"];
	}

	private function riskLevel(array $details): string {
		return RiskService::LEVEL_LABELS[(string)($details['level'] ?? '')] ?? '';
	}

	/**
	 * Liens d'ouverture du salon : dans l'application Element de Nextcloud si elle est disponible,
	 * sinon via l'URL Element configurée ou matrix.to.
	 */
	public function roomUrl(Project $project, ?string $userId): ?string {
		$roomId = $project->getMatrixRoomId();
		if (!$roomId) {
			return null;
		}
		// Element attend l'identifiant brut dans le fragment (#/room/!abc:serveur)
		$fragment = '#/room/' . $roomId;
		if ($this->appManager->isInstalled('riotchat') && $this->appManager->isEnabledForUser('riotchat')) {
			return $this->urlGenerator->linkToRouteAbsolute('riotchat.app.index') . $fragment;
		}
		$element = rtrim((string)$this->settings->get('matrix_element_url'), '/');
		if ($element !== '') {
			return $element . '/' . $fragment;
		}
		return 'https://matrix.to/#/' . rawurlencode($roomId);
	}
}
