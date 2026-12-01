<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\MailLog;
use OCA\GestionProjets\Db\MailLogMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Mail\ImapClient;
use OCA\GestionProjets\Mail\MimeMessage;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Comments\ICommentsManager;
use OCP\Defaults;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * E-mail → tâche : une boîte aux lettres relevée en IMAP. Chaque nouveau message devient une tâche du projet
 * désigné par l'adresse (projets+CODE@…) ou par le code du projet entre crochets dans l'objet ; ses pièces jointes
 * sont rangées avec la tâche. Une réponse portant [#123] dans l'objet devient un commentaire de la tâche 123.
 * L'expéditeur reçoit un accusé de réception, puis un message quand sa demande est prise en charge et terminée.
 */
class MailInboxService {
	public const MAX_ATTACHMENT = 25 * 1024 * 1024;
	public const MAX_ATTACHMENTS = 10;
	public const MAX_PER_RUN = 50;

	public function __construct(
		private SettingsService $settings,
		private MailLogMapper $log,
		private ProjectMapper $projects,
		private TaskMapper $tasks,
		private PermissionService $permissions,
		private FolderService $folders,
		private AttachmentService $attachments,
		private NotificationService $notifications,
		private ICommentsManager $commentsManager,
		private IUserManager $userManager,
		private IMailer $mailer,
		private Defaults $defaults,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	public function enabled(): bool {
		return (bool)$this->settings->get('inbox_enabled') && (string)$this->settings->get('inbox_host') !== '';
	}

	private function client(): ImapClient {
		$imap = new ImapClient((string)$this->settings->get('inbox_host'), (int)$this->settings->get('inbox_port'), (string)$this->settings->get('inbox_security'));
		$imap->connect((string)$this->settings->get('inbox_user'), $this->settings->getSecret('inbox_password'));
		$imap->select((string)$this->settings->get('inbox_folder'));
		return $imap;
	}

	/** Test de connexion (réglages d'administration). */
	public function test(): array {
		if ((string)$this->settings->get('inbox_host') === '') {
			throw new ValidationException('Indiquez le serveur IMAP');
		}
		$imap = $this->client();
		try {
			return ['ok' => true, 'unseen' => count($imap->unseen())];
		} finally {
			$imap->logout();
		}
	}

	/**
	 * Relève la boîte : traite les messages non lus puis les marque comme lus.
	 *
	 * @return array{fetched: int, outcomes: array<string, int>}
	 */
	public function run(): array {
		$stats = ['fetched' => 0, 'outcomes' => []];
		if (!$this->enabled()) {
			return $stats;
		}
		$imap = $this->client();
		try {
			foreach (array_slice($imap->unseen(), 0, self::MAX_PER_RUN) as $uid) {
				$stats['fetched']++;
				try {
					$res = $this->process($imap->fetch($uid));
				} catch (\Throwable $e) {
					$this->logger->warning('E-mail → tâche : message non traité : ' . $e->getMessage(), ['exception' => $e]);
					$res = ['outcome' => 'error'];
				}
				$stats['outcomes'][$res['outcome']] = ($stats['outcomes'][$res['outcome']] ?? 0) + 1;
				$imap->markSeen($uid);
			}
		} finally {
			$imap->logout();
		}
		return $stats;
	}

	/**
	 * Traite un message brut.
	 *
	 * @return array{outcome: string, taskId?: int, projectId?: int}
	 */
	public function process(string $raw): array {
		$msg = MimeMessage::parse($raw);
		$hash = sha1($msg->messageId() !== '' ? $msg->messageId() : $raw);
		if ($this->log->findBy('message_hash', $hash) !== []) {
			return ['outcome' => 'duplicate'];
		}
		$from = $msg->from();
		$subject = $msg->subject();
		$inbox = strtolower((string)$this->settings->get('inbox_address'));
		$result = ['outcome' => 'ignored'];
		if ($from['email'] === '' || $msg->isAutomatic() || ($inbox !== '' && $from['email'] === $inbox)
			|| str_starts_with($from['email'], 'noreply') || str_starts_with($from['email'], 'no-reply') || str_starts_with($from['email'], 'mailer-daemon')) {
			$result = ['outcome' => 'ignored'];
		} elseif (preg_match('/\[#(\d+)\]/', $subject, $m)) {
			$result = $this->reply((int)$m[1], $msg, $from);
		} else {
			$project = $this->route($msg, $subject);
			$result = $project === null ? ['outcome' => 'unrouted'] : $this->newTask($project, $msg, $from, $subject);
		}
		$entry = new MailLog();
		$entry->setMessageHash($hash);
		$entry->setProjectId($result['projectId'] ?? null);
		$entry->setTaskId($result['taskId'] ?? null);
		$entry->setSender(mb_substr($from['email'], 0, 255));
		$entry->setSubject(mb_substr($subject, 0, 255));
		$entry->setOutcome($result['outcome']);
		$entry->setCreatedAt($this->time->getTime());
		$this->log->insert($entry);
		return $result;
	}

	/** Projet visé : adresse projets+CODE@…, [CODE] dans l'objet, sinon projet par défaut. */
	private function route(MimeMessage $msg, string $subject): ?Project {
		$candidates = [];
		$inbox = strtolower((string)$this->settings->get('inbox_address'));
		if ($inbox !== '' && str_contains($inbox, '@')) {
			[$local, $domain] = explode('@', $inbox, 2);
			foreach ($msg->recipients() as $r) {
				if (preg_match('/^' . preg_quote($local, '/') . '\+([^@]+)@' . preg_quote($domain, '/') . '$/', $r, $m)) {
					$candidates[] = $m[1];
				}
			}
		}
		if (preg_match_all('/\[([^\]#][^\]]{0,30})\]/', $subject, $m)) {
			$candidates = array_merge($candidates, $m[1]);
		}
		if ($candidates !== []) {
			$byCode = [];
			foreach ($this->projects->findAll() as $p) {
				if ($p->getCode() && !$p->getArchived() && !$p->getIsTemplate()) {
					$byCode[mb_strtolower(trim((string)$p->getCode()))] = $p;
				}
			}
			foreach ($candidates as $c) {
				$p = $byCode[mb_strtolower(trim($c))] ?? null;
				if ($p !== null) {
					return $p;
				}
			}
		}
		$default = (int)$this->settings->get('inbox_default_project');
		if ($default > 0) {
			try {
				$p = $this->projects->find($default);
				return $p->getArchived() ? null : $p;
			} catch (DoesNotExistException) {
			}
		}
		return null;
	}

	/**
	 * @param array{email: string, name: string} $from
	 * @return array{outcome: string, taskId?: int, projectId?: int}
	 */
	private function newTask(Project $project, MimeMessage $msg, array $from, string $subject): array {
		$owner = (string)$project->getOwnerId();
		$title = trim((string)preg_replace('/\s+/', ' ', (string)preg_replace('/\[[^\]]{1,32}\]|^((re|tr|fwd?|fw)\s*:\s*)+/i', '', $subject)));
		$title = $title !== '' ? mb_substr($title, 0, 250) : 'Demande de ' . ($from['name'] ?: $from['email']);
		$body = mb_substr($msg->body(), 0, 20000);
		$who = $from['name'] !== '' ? $from['name'] . ' <' . $from['email'] . '>' : $from['email'];
		$description = '*Demande reçue par e-mail de ' . $who . '*' . ($body !== '' ? "\n\n" . $body : '');
		$data = \OCP\Server::get(TaskService::class)->create((int)$project->getId(), $owner, [
			'title' => $title,
			'description' => $description,
			'requesterEmail' => $from['email'],
			'requesterName' => $from['name'] ?: null,
		]);
		$taskId = (int)($data['id'] ?? $data['task']['id'] ?? 0);
		$task = $this->tasks->find($taskId);
		$saved = $this->saveAttachments($project, $task, $msg->attachments, $owner);
		$this->notifyTeam($project, $task, 'mail_task', ['from' => $who, 'attachments' => $saved]);
		if ($this->settings->get('inbox_ack')) {
			$this->send($from['email'], $project, $task,
				'Votre demande « %1$s » est enregistrée sous la référence #%2$d.',
				'Nous vous tiendrons informé de son avancement. Pour la compléter, répondez simplement à ce message en gardant la référence [#%2$d] dans l\'objet.');
		}
		return ['outcome' => 'task', 'taskId' => $taskId, 'projectId' => (int)$project->getId()];
	}

	/**
	 * @param array{email: string, name: string} $from
	 * @return array{outcome: string, taskId?: int, projectId?: int}
	 */
	private function reply(int $taskId, MimeMessage $msg, array $from): array {
		try {
			$task = $this->tasks->find($taskId);
			$project = $this->projects->find((int)$task->getProjectId());
		} catch (DoesNotExistException) {
			return ['outcome' => 'unknown_task'];
		}
		$text = $msg->replyText() ?: $msg->body();
		$text = mb_substr(trim($text), 0, 900);
		// Membre de l'équipe (compte Nextcloud avec cette adresse) ou demandeur de la tâche
		$member = null;
		foreach ($this->userManager->getByEmail($from['email']) as $u) {
			if ($this->permissions->getRole($project, $u->getUID()) !== null) {
				$member = $u->getUID();
				break;
			}
		}
		if ($member === null && strtolower((string)$task->getRequesterEmail()) !== $from['email']) {
			return ['outcome' => 'reply_refused', 'taskId' => $taskId, 'projectId' => (int)$project->getId()];
		}
		$owner = (string)$project->getOwnerId();
		$saved = $this->saveAttachments($project, $task, $msg->attachments, $member ?? $owner);
		if ($saved > 0) {
			$text .= "\n\n📎 " . $saved . ' pièce(s) jointe(s) ajoutée(s) à la tâche';
		}
		if ($text === '') {
			return ['outcome' => 'empty_reply', 'taskId' => $taskId, 'projectId' => (int)$project->getId()];
		}
		if ($member !== null) {
			\OCP\Server::get(CommentService::class)->create($taskId, $member, $text);
		} else {
			$comment = $this->commentsManager->create('email', $from['email'], Application::COMMENT_OBJECT_TYPE, (string)$taskId);
			$comment->setMessage('✉ ' . $text, 1000);
			$comment->setVerb('comment');
			$this->commentsManager->save($comment);
			\OCP\Server::get(EventService::class)->log($project, $task, $owner, 'comment_added', ['excerpt' => mb_substr($text, 0, 140), 'by' => $from['email']]);
			$this->notifyTeam($project, $task, 'mail_reply', ['from' => $from['name'] ?: $from['email'], 'excerpt' => mb_substr($text, 0, 140)], true);
		}
		return ['outcome' => 'comment', 'taskId' => $taskId, 'projectId' => (int)$project->getId()];
	}

	/**
	 * @param list<array{name: string, mime: string, content: string}> $files
	 */
	private function saveAttachments(Project $project, Task $task, array $files, string $userId): int {
		$saved = 0;
		if ($files === [] || !$project->getFolderId()) {
			return 0;
		}
		try {
			$folder = $this->folders->getAttachmentFolder($project, $task);
		} catch (\Throwable $e) {
			$this->logger->info('E-mail → tâche : pièces jointes non rangées : ' . $e->getMessage());
			return 0;
		}
		foreach (array_slice($files, 0, self::MAX_ATTACHMENTS) as $f) {
			if (strlen($f['content']) === 0 || strlen($f['content']) > self::MAX_ATTACHMENT) {
				continue;
			}
			try {
				$name = $folder->getNonExistingName(FolderService::sanitizeName($f['name']) ?: 'piece-jointe');
				$node = $folder->newFile($name, $f['content']);
				$this->attachments->recordNode($project, $task, $userId, $node, (string)$project->getFolderOwner());
				$saved++;
			} catch (\Throwable $e) {
				$this->logger->info('E-mail → tâche : pièce jointe « ' . $f['name'] . ' » non rangée : ' . $e->getMessage());
			}
		}
		return $saved;
	}

	/** Responsables du projet et personnes affectées. */
	private function notifyTeam(Project $project, Task $task, string $subject, array $extra, bool $assignees = false): void {
		$uids = [(string)$project->getOwnerId()];
		if ($assignees) {
			$res = \OCP\Server::get(\OCA\GestionProjets\Db\AssignmentMapper::class)->findBy('task_id', (int)$task->getId());
			$ids = array_map(static fn ($a) => (int)$a->getResourceId(), $res);
			foreach (\OCP\Server::get(\OCA\GestionProjets\Db\ResourceMapper::class)->findByIn('id', $ids) as $r) {
				if ($r->getUserId()) {
					$uids[] = (string)$r->getUserId();
				}
			}
		}
		$this->notifications->notify(array_values(array_unique($uids)), $subject, $project, $task, '', $extra);
	}

	// ------------------------------------------------------------------ suivi de la demande par e-mail

	/** Changement de statut d'une demande reçue par e-mail : le demandeur est prévenu (prise en charge, fin). */
	public function onStatusChanged(Project $project, Task $task): void {
		if (!$task->getRequesterEmail() || !$this->settings->get('inbox_status_mail')) {
			return;
		}
		$text = match ((string)$task->getStatus()) {
			'in_progress' => 'Votre demande « %1$s » (référence #%2$d) est en cours de traitement.',
			'done' => 'Votre demande « %1$s » (référence #%2$d) est terminée.',
			'cancelled' => 'Votre demande « %1$s » (référence #%2$d) a été close sans suite.',
			default => null,
		};
		if ($text === null) {
			return;
		}
		$this->send((string)$task->getRequesterEmail(), $project, $task, $text,
			$task->getStatus() === 'done' ? 'Si quelque chose ne va pas, répondez à ce message en gardant la référence [#%2$d] dans l\'objet.' : 'Vous pouvez répondre à ce message pour ajouter des informations.');
	}

	private function send(string $to, Project $project, Task $task, string $line, string $hint): void {
		try {
			$title = (string)$task->getTitle();
			$id = (int)$task->getId();
			$company = $this->defaults->getName();
			$t = $this->mailer->createEMailTemplate('gestionprojets.inbox', ['taskId' => $id]);
			$t->setSubject('[#' . $id . '] ' . $title);
			$t->addHeader();
			$t->addHeading((string)$project->getName());
			$t->addBodyText('Bonjour,');
			$t->addBodyText(sprintf($line, $title, $id));
			$t->addBodyText(sprintf($hint, $title, $id));
			$t->addFooter($company);
			$mail = $this->mailer->createMessage();
			$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $company]);
			$inbox = (string)$this->settings->get('inbox_address');
			if ($inbox !== '' && $this->mailer->validateMailAddress($inbox)) {
				$mail->setReplyTo([$inbox => $company]);
			}
			$mail->setTo([$to]);
			$mail->useTemplate($t);
			$this->mailer->send($mail);
		} catch (\Throwable $e) {
			$this->logger->warning('E-mail → tâche : message au demandeur non envoyé : ' . $e->getMessage());
		}
	}

	/** Derniers messages traités (réglages d'administration). */
	public function recent(int $limit = 20): array {
		$out = [];
		foreach ($this->log->recent($limit) as $e) {
			$out[] = [
				'sender' => $e->getSender(), 'subject' => $e->getSubject(), 'outcome' => $e->getOutcome(),
				'projectId' => $e->getProjectId(), 'taskId' => $e->getTaskId(), 'createdAt' => (int)$e->getCreatedAt(),
			];
		}
		return $out;
	}
}
