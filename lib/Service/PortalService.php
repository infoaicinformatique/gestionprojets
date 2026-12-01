<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\PortalLink;
use OCA\GestionProjets\Db\PortalLinkMapper;
use OCA\GestionProjets\Db\PortalMessage;
use OCA\GestionProjets\Db\PortalMessageMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ReportMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use OCP\Files\Folder;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;
use OCP\Security\ISecureRandom;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Portail client : lien secret par projet, sans compte. Le client suit l'avancement, les jalons et les rapports
 * signés, valide ou refuse les livrables qu'on lui soumet, dépose des documents et échange des messages avec l'équipe.
 * Ce que voit chaque lien est réglé par l'équipe (options du lien).
 */
class PortalService {
	public const OPTIONS = [
		'progress' => true,   // avancement et dates
		'milestones' => true, // jalons
		'tasks' => false,     // tâches en cours
		'reports' => true,    // rapports d'intervention signés
		'approvals' => true,  // livrables à valider
		'upload' => true,     // dépôt de documents
		'messages' => true,   // messages avec l'équipe
	];
	public const MAX_UPLOAD = 20 * 1024 * 1024;
	public const UPLOAD_FOLDER = 'Documents du client';

	public function __construct(
		private PortalLinkMapper $links,
		private PortalMessageMapper $messages,
		private ProjectMapper $projects,
		private TaskMapper $tasks,
		private ReportMapper $reports,
		private MemberMapper $members,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private ProjectService $projectService,
		private FolderService $folders,
		private EventService $events,
		private NotificationService $notifications,
		private InterventionReportService $reportService,
		private IURLGenerator $urlGenerator,
		private IMailer $mailer,
		private Defaults $defaults,
		private ISecureRandom $random,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	// ------------------------------------------------------------------ côté équipe

	public function list(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$canEdit = $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER);
		$messages = [];
		foreach ($this->messages->findBy('project_id', $projectId, 'created_at') as $m) {
			$messages[] = $this->serializeMessage($m);
		}
		return [
			'links' => $canEdit ? array_map(fn (PortalLink $l) => $this->serializeLink($l), $this->links->findBy('project_id', $projectId, 'created_at', 'DESC')) : [],
			'messages' => $messages,
			'canEdit' => $canEdit,
			'defaults' => self::OPTIONS,
			'hasFolder' => (bool)$project->getFolderId(),
		];
	}

	public function create(int $projectId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$l = new PortalLink();
		$l->setProjectId($projectId);
		$l->setToken($this->random->generate(40, ISecureRandom::CHAR_ALPHANUMERIC));
		$l->setCreatedBy($userId);
		$l->setCreatedAt($this->time->getTime());
		$l->setRevoked(false);
		$l->setOptions(json_encode(self::OPTIONS));
		$this->apply($l, $input);
		if (!$l->getLabel()) {
			$l->setLabel('Client');
		}
		$l = $this->links->insert($l);
		$this->events->log($project, null, $userId, 'portal_link_created', ['label' => $l->getLabel()], false);
		if (!empty($input['send']) && $l->getEmail()) {
			$this->sendLink($l, $project, $userId);
		}
		return $this->serializeLink($l);
	}

	public function update(int $projectId, int $linkId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$l = $this->link($projectId, $linkId);
		$this->apply($l, $input);
		if (array_key_exists('revoked', $input)) {
			$l->setRevoked((bool)$input['revoked']);
		}
		$l = $this->links->update($l);
		if (!empty($input['send']) && $l->getEmail()) {
			$this->sendLink($l, $project, $userId);
		}
		return $this->serializeLink($l);
	}

	public function delete(int $projectId, int $linkId, string $userId): void {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$this->links->delete($this->link($projectId, $linkId));
	}

	private function apply(PortalLink $l, array $input): void {
		if (array_key_exists('label', $input)) {
			$l->setLabel(mb_substr(trim((string)$input['label']), 0, 200) ?: null);
		}
		if (array_key_exists('email', $input)) {
			$email = trim((string)$input['email']);
			if ($email !== '' && !$this->mailer->validateMailAddress($email)) {
				throw new ValidationException('Adresse e-mail invalide');
			}
			$l->setEmail($email !== '' ? $email : null);
		}
		if (array_key_exists('options', $input) && is_array($input['options'])) {
			$opts = [];
			foreach (self::OPTIONS as $k => $def) {
				$opts[$k] = array_key_exists($k, $input['options']) ? (bool)$input['options'][$k] : $def;
			}
			$l->setOptions(json_encode($opts));
		}
		if (array_key_exists('expiresAt', $input)) {
			$v = (string)($input['expiresAt'] ?? '');
			$l->setExpiresAt(preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? (int)strtotime($v . ' 23:59:59') : null);
		}
	}

	private function link(int $projectId, int $linkId): PortalLink {
		try {
			$l = $this->links->find($linkId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Lien introuvable');
		}
		if ((int)$l->getProjectId() !== $projectId) {
			throw new NotFoundException('Lien introuvable');
		}
		return $l;
	}

	/** @return array<string, bool> */
	public static function options(PortalLink $l): array {
		$raw = json_decode((string)$l->getOptions(), true);
		$out = [];
		foreach (self::OPTIONS as $k => $def) {
			$out[$k] = is_array($raw) && array_key_exists($k, $raw) ? (bool)$raw[$k] : $def;
		}
		return $out;
	}

	public function url(PortalLink $l): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.portal.show', ['token' => $l->getToken()]);
	}

	public function serializeLink(PortalLink $l): array {
		return [
			'id' => (int)$l->getId(),
			'label' => (string)$l->getLabel(),
			'email' => $l->getEmail(),
			'url' => $this->url($l),
			'options' => self::options($l),
			'createdBy' => $this->principals->getUserDisplayName($l->getCreatedBy()),
			'createdAt' => (int)$l->getCreatedAt(),
			'expiresAt' => $l->getExpiresAt() ? date('Y-m-d', (int)$l->getExpiresAt()) : null,
			'lastAccess' => $l->getLastAccess(),
			'revoked' => (bool)$l->getRevoked(),
		];
	}

	public function serializeMessage(PortalMessage $m, bool $public = false): array {
		$data = [
			'id' => (int)$m->getId(),
			'linkId' => $m->getLinkId(),
			'taskId' => $m->getTaskId(),
			'author' => $m->getAuthorKind() === 'team' ? $this->principals->getUserDisplayName($m->getUserId()) : (string)$m->getAuthorName(),
			'fromClient' => $m->getAuthorKind() !== 'team',
			'kind' => (string)$m->getAuthorKind(),
			'message' => (string)$m->getMessage(),
			'createdAt' => (int)$m->getCreatedAt(),
		];
		if ($public) {
			unset($data['linkId']);
		}
		return $data;
	}

	/** Réponse de l'équipe dans le fil du portail (copie par e-mail au client si son adresse est connue). */
	public function reply(int $projectId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$text = trim((string)($input['message'] ?? ''));
		if ($text === '') {
			throw new ValidationException('Le message est vide');
		}
		$link = !empty($input['linkId']) ? $this->link($projectId, (int)$input['linkId']) : null;
		$m = new PortalMessage();
		$m->setProjectId($projectId);
		$m->setLinkId($link ? (int)$link->getId() : null);
		$m->setTaskId(!empty($input['taskId']) ? (int)$input['taskId'] : null);
		$m->setAuthorKind('team');
		$m->setAuthorName(mb_substr($this->principals->getUserDisplayName($userId), 0, 120));
		$m->setUserId($userId);
		$m->setMessage(mb_substr($text, 0, 5000));
		$m->setCreatedAt($this->time->getTime());
		$m = $this->messages->insert($m);
		$targets = $link ? [$link] : array_filter($this->links->findBy('project_id', $projectId), fn ($l) => $this->usable($l));
		foreach ($targets as $l) {
			if ($l->getEmail() && self::options($l)['messages']) {
				$this->mail((string)$l->getEmail(), $project, $userId,
					'Nouveau message sur le portail du projet %s', [(string)$project->getName()], $text, $this->url($l));
			}
		}
		return $this->serializeMessage($m);
	}

	private function sendLink(PortalLink $l, Project $project, string $userId): void {
		$this->mail((string)$l->getEmail(), $project, $userId, 'Suivi du projet %s', [(string)$project->getName()],
			'Vous pouvez suivre l\'avancement du projet, consulter les rapports, valider les livrables et nous écrire depuis votre espace :',
			$this->url($l));
	}

	private function mail(string $to, Project $project, string $userId, string $subject, array $args, string $body, string $url): void {
		try {
			$sender = $this->principals->getUserDisplayName($userId);
			$t = $this->mailer->createEMailTemplate('gestionprojets.portal', ['projectId' => $project->getId()]);
			$t->setSubject(vsprintf($subject, $args));
			$t->addHeader();
			$t->addHeading((string)$project->getName());
			$t->addBodyText(htmlspecialchars($body), $body);
			$t->addBodyButton('Ouvrir l\'espace client', $url);
			$t->addFooter('Envoyé par ' . $sender . ' depuis ' . $this->defaults->getName());
			$mail = $this->mailer->createMessage();
			$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $sender . ' (' . $this->defaults->getName() . ')']);
			$replyTo = $this->principals->getUser($userId)?->getEMailAddress();
			if ($replyTo) {
				$mail->setReplyTo([$replyTo => $sender]);
			}
			$mail->setTo([$to]);
			$mail->useTemplate($t);
			$this->mailer->send($mail);
		} catch (\Throwable $e) {
			$this->logger->warning('Portail client : e-mail non envoyé : ' . $e->getMessage());
		}
	}

	// ------------------------------------------------------------------ côté client (public)

	private function usable(PortalLink $l): bool {
		return !$l->getRevoked() && (!$l->getExpiresAt() || (int)$l->getExpiresAt() >= $this->time->getTime());
	}

	/**
	 * @return array{0: PortalLink, 1: Project}
	 */
	public function resolve(string $token): array {
		if (strlen($token) < 32 || !preg_match('/^[A-Za-z0-9]+$/', $token)) {
			throw new NotFoundException('Lien invalide');
		}
		try {
			$l = $this->links->findByToken($token);
			$project = $this->projects->find((int)$l->getProjectId());
		} catch (DoesNotExistException) {
			throw new NotFoundException('Lien invalide');
		}
		if (!$this->usable($l) || $project->getIsTemplate()) {
			throw new NotFoundException('Ce lien n\'est plus valide');
		}
		return [$l, $project];
	}

	/** Contenu de l'espace client. */
	public function view(string $token): array {
		[$l, $project] = $this->resolve($token);
		$now = $this->time->getTime();
		if ((int)$l->getLastAccess() < $now - 300) {
			$l->setLastAccess($now);
			$this->links->update($l);
		}
		$opts = self::options($l);
		$tasks = $this->tasks->findByProject((int)$project->getId());
		$today = $this->time->getDateTime()->format('Y-m-d');
		$stats = $this->projectService->computeTaskStats($tasks, $today);
		$data = [
			'project' => [
				'name' => (string)$project->getName(),
				'code' => $project->getCode(),
				'color' => $project->getColor() ?: '#0082c9',
				'status' => (string)$project->getStatus(),
				'startDate' => $project->getStartDate(),
				'endDate' => $project->getEndDate(),
				'description' => self::plain((string)$project->getDescription()),
			],
			'label' => (string)$l->getLabel(),
			'options' => $opts,
			'company' => $this->defaults->getName(),
		];
		if ($opts['progress']) {
			$data['progress'] = ['percent' => $stats['progress'], 'done' => $stats['done'], 'total' => $stats['total'], 'overdue' => $stats['overdue']];
		}
		if ($opts['milestones']) {
			$data['milestones'] = array_values(array_map(static fn (Task $t) => [
				'title' => (string)$t->getTitle(),
				'date' => $t->getEndDate() ?: $t->getStartDate(),
				'done' => $t->getStatus() === 'done',
			], array_filter($tasks, static fn (Task $t) => $t->getType() === 'milestone' && $t->getStatus() !== 'cancelled')));
			usort($data['milestones'], static fn ($a, $b) => strcmp((string)$a['date'], (string)$b['date']));
		}
		if ($opts['tasks']) {
			$open = array_filter($tasks, static fn (Task $t) => $t->getType() !== 'milestone' && !in_array($t->getStatus(), ['done', 'cancelled'], true));
			$data['tasks'] = array_values(array_map(static fn (Task $t) => [
				'title' => (string)$t->getTitle(), 'status' => (string)$t->getStatus(), 'progress' => (int)$t->getProgress(),
				'endDate' => $t->getEndDate(),
			], $open));
		}
		if ($opts['reports']) {
			$titles = [];
			foreach ($tasks as $t) {
				$titles[(int)$t->getId()] = (string)$t->getTitle();
			}
			$data['reports'] = [];
			foreach ($this->reports->findBy('project_id', (int)$project->getId(), 'signed_at', 'DESC') as $r) {
				$data['reports'][] = [
					'id' => (int)$r->getId(),
					'number' => (string)$r->getNumber(),
					'date' => $r->getSignedAt() ? date('Y-m-d', (int)$r->getSignedAt()) : null,
					'task' => $titles[(int)$r->getTaskId()] ?? '',
					'signedBy' => $r->getClientName(),
				];
			}
		}
		if ($opts['approvals']) {
			$data['approvals'] = array_values(array_map(static fn (Task $t) => [
				'id' => (int)$t->getId(),
				'title' => (string)$t->getTitle(),
				'description' => self::plain((string)$t->getDescription()),
				'status' => (string)$t->getStatus(),
			], array_filter($tasks, static fn (Task $t) => (bool)$t->getClientApproval() && $t->getStatus() === 'review')));
		}
		if ($opts['messages']) {
			$data['messages'] = [];
			foreach ($this->messages->findBy('project_id', (int)$project->getId(), 'created_at') as $m) {
				if ($m->getLinkId() === null || (int)$m->getLinkId() === (int)$l->getId()) {
					$data['messages'][] = $this->serializeMessage($m, true);
				}
			}
		}
		$data['canUpload'] = $opts['upload'] && $project->getFolderId();
		return $data;
	}

	/** Validation ou refus d'un livrable par le client. */
	public function decide(string $token, int $taskId, array $input): array {
		[$l, $project] = $this->resolve($token);
		if (!self::options($l)['approvals']) {
			throw new NotFoundException('Action indisponible');
		}
		try {
			$task = $this->tasks->find($taskId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Livrable introuvable');
		}
		if ((int)$task->getProjectId() !== (int)$project->getId() || !$task->getClientApproval() || $task->getStatus() !== 'review') {
			throw new ValidationException('Ce livrable n\'attend pas de validation');
		}
		$decision = (string)($input['decision'] ?? '');
		$name = self::name($input, $l);
		$comment = trim((string)($input['comment'] ?? ''));
		if (!in_array($decision, ['approve', 'reject'], true)) {
			throw new ValidationException('Décision invalide');
		}
		if ($decision === 'reject' && $comment === '') {
			throw new ValidationException('Indiquez ce qui doit être revu');
		}
		$owner = (string)$project->getOwnerId();
		// Le changement de statut passe par le service des tâches (règles, délais, récurrence) au nom du responsable
		\OCP\Server::get(TaskService::class)->update($taskId, $owner, ['status' => $decision === 'approve' ? 'done' : 'in_progress']);
		$text = ($decision === 'approve' ? '✔ Livrable validé' : '✘ Livrable refusé') . ' : « ' . $task->getTitle() . ' »' . ($comment !== '' ? "\n" . $comment : '');
		$m = $this->clientMessage($l, $project, $name, $text, $taskId, $decision === 'approve' ? 'approval' : 'refusal');
		$this->events->log($project, $task, $owner, $decision === 'approve' ? 'client_approved' : 'client_rejected', ['by' => $name, 'comment' => mb_substr($comment, 0, 200)], false);
		$this->notifyTeam($project, $task, 'portal_decision', ['decision' => $decision, 'by' => $name, 'comment' => mb_substr($comment, 0, 200)]);
		return $this->serializeMessage($m, true);
	}

	/** Message du client à l'équipe. */
	public function message(string $token, array $input): array {
		[$l, $project] = $this->resolve($token);
		if (!self::options($l)['messages']) {
			throw new NotFoundException('Action indisponible');
		}
		$text = trim((string)($input['message'] ?? ''));
		if ($text === '') {
			throw new ValidationException('Le message est vide');
		}
		$name = self::name($input, $l);
		$m = $this->clientMessage($l, $project, $name, mb_substr($text, 0, 5000), null, 'client');
		$this->notifyTeam($project, null, 'portal_message', ['by' => $name, 'excerpt' => mb_substr($text, 0, 140)]);
		return $this->serializeMessage($m, true);
	}

	/** Dépôt d'un document dans le dossier du projet (sous-dossier « Documents du client »). */
	public function upload(string $token, array $file, array $input): array {
		[$l, $project] = $this->resolve($token);
		if (!self::options($l)['upload']) {
			throw new NotFoundException('Action indisponible');
		}
		if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
			throw new ValidationException('Fichier non reçu');
		}
		if ((int)$file['size'] > self::MAX_UPLOAD) {
			throw new ValidationException('Fichier trop volumineux (20 Mo au plus)');
		}
		$folder = $this->folders->getProjectFolder($project);
		if ($folder === null) {
			throw new ValidationException('Le projet n\'a pas de dossier de fichiers');
		}
		$target = $folder->nodeExists(self::UPLOAD_FOLDER) ? $folder->get(self::UPLOAD_FOLDER) : $folder->newFolder(self::UPLOAD_FOLDER);
		if (!$target instanceof Folder) {
			throw new ValidationException('Dossier de dépôt indisponible');
		}
		$base = FolderService::sanitizeName((string)($file['name'] ?? 'document')) ?: 'document';
		$name = $base;
		$i = 1;
		while ($target->nodeExists($name)) {
			$dot = strrpos($base, '.');
			$name = $dot !== false && $dot > 0 ? substr($base, 0, $dot) . ' (' . (++$i) . ')' . substr($base, $dot) : $base . ' (' . (++$i) . ')';
		}
		$stream = fopen((string)$file['tmp_name'], 'rb');
		try {
			$target->newFile($name, $stream);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
		$by = self::name($input, $l);
		$m = $this->clientMessage($l, $project, $by, '📎 Document déposé : ' . $name, null, 'upload');
		$this->notifyTeam($project, null, 'portal_upload', ['by' => $by, 'file' => $name]);
		return ['name' => $name, 'message' => $this->serializeMessage($m, true)];
	}

	/** PDF d'un rapport d'intervention signé du projet. */
	public function reportPdf(string $token, int $reportId): array {
		[$l, $project] = $this->resolve($token);
		if (!self::options($l)['reports']) {
			throw new NotFoundException('Rapport introuvable');
		}
		$r = $this->reportService->get($reportId);
		if ((int)$r->getProjectId() !== (int)$project->getId()) {
			throw new NotFoundException('Rapport introuvable');
		}
		return [$this->reportService->fileName($r), $this->reportService->pdfContent($r, (string)$project->getOwnerId())];
	}

	private function clientMessage(PortalLink $l, Project $project, string $name, string $text, ?int $taskId, string $kind): PortalMessage {
		$m = new PortalMessage();
		$m->setProjectId((int)$project->getId());
		$m->setLinkId((int)$l->getId());
		$m->setTaskId($taskId);
		$m->setAuthorKind($kind);
		$m->setAuthorName($name);
		$m->setMessage($text);
		$m->setCreatedAt($this->time->getTime());
		return $this->messages->insert($m);
	}

	private static function name(array $input, PortalLink $l): string {
		$name = trim((string)($input['name'] ?? ''));
		return mb_substr($name !== '' ? $name : ((string)$l->getLabel() ?: 'Client'), 0, 120);
	}

	/** Responsables du projet (propriétaire et membres « responsable »). */
	private function notifyTeam(Project $project, ?Task $task, string $subject, array $extra): void {
		$uids = [(string)$project->getOwnerId()];
		$managers = array_filter($this->members->findByProject((int)$project->getId()), static fn ($m) => $m->getRole() === PermissionService::ROLE_MANAGER);
		$uids = array_merge($uids, $this->principals->expandMembers(array_values($managers)));
		$this->notifications->notify(array_values(array_unique(array_filter($uids))), $subject, $project, $task, '', $extra);
	}

	public static function plain(string $html): string {
		$text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $html)), ENT_QUOTES, 'UTF-8'));
		$text = (string)preg_replace('/[#*_>`]/', '', $text);
		return mb_substr($text, 0, 1000);
	}
}
