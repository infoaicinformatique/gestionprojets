<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\Defaults;
use OCP\Mail\IMailer;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Suivi des demandes reçues par formulaire (Forms) : la personne qui a répondu est prévenue quand sa demande
 * est prise en charge, traitée ou annulée — par une notification Nextcloud si elle a un compte, par e-mail
 * (traitée ou annulée) si elle a indiqué son adresse dans le formulaire.
 */
class RequestFollowupService {
	public const LABELS = [
		'in_progress' => 'en cours de traitement', 'review' => 'en cours de validation', 'done' => 'traitée',
		'cancelled' => 'annulée', 'blocked' => 'en attente',
	];

	public function __construct(
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private NotificationService $notifications,
		private SettingsService $settings,
		private IMailer $mailer,
		private Defaults $defaults,
		private LoggerInterface $logger,
	) {
	}

	public function statusChanged(Project $project, Task $task, string $before, string $actor): void {
		$requester = (string)$task->getRequester();
		$status = (string)$task->getStatus();
		if ($requester === '' || $status === $before || !isset(self::LABELS[$status]) || !$this->settings->get('forms_followup')) {
			return;
		}
		if (str_starts_with($requester, 'mailto:')) {
			if (in_array($status, ['done', 'cancelled'], true)) {
				$this->email(substr($requester, 7), $project, $task, $status, $actor);
			}
			return;
		}
		if ($requester !== $actor) {
			$this->notifications->notifyRequester($requester, $project, $task, $actor, self::LABELS[$status],
				$this->permissions->getRoles($requester)[(int)$project->getId()] ?? null);
		}
	}

	private function email(string $to, Project $project, Task $task, string $status, string $actor): void {
		if (!$this->mailer->validateMailAddress($to)) {
			return;
		}
		try {
			$label = self::LABELS[$status];
			$t = $this->mailer->createEMailTemplate('gestionprojets.request', ['taskId' => $task->getId()]);
			$t->setSubject('Votre demande « ' . $task->getTitle() . ' » a été ' . $label);
			$t->addHeader();
			$t->addHeading('Votre demande a été ' . $label);
			$t->addBodyText(htmlspecialchars('Demande : ' . $task->getTitle()), 'Demande : ' . $task->getTitle());
			$t->addBodyText(htmlspecialchars('Projet : ' . $project->getName()), 'Projet : ' . $project->getName());
			$t->addBodyText(htmlspecialchars('Traitée par ' . $this->principals->getUserDisplayName($actor) . ', le ' . date('d/m/Y') . '.'));
			$t->addFooter('Message envoyé automatiquement par ' . $this->defaults->getName() . ' — Gestion de projets');
			$mail = $this->mailer->createMessage();
			$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $this->defaults->getName()]);
			$mail->setTo([$to]);
			$mail->useTemplate($t);
			$this->mailer->send($mail);
		} catch (\Throwable $e) {
			$this->logger->warning('E-mail de suivi de la demande impossible : ' . $e->getMessage());
		}
	}

	/**
	 * Demandes reçues par formulaire dans un projet (carte « Demandes »).
	 */
	public function list(int $projectId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		$out = [];
		$counts = ['open' => 0, 'in_progress' => 0, 'done' => 0];
		foreach ($this->taskMapper->findByProject($projectId) as $t) {
			if ($t->getFormSubmissionId() === null) {
				continue;
			}
			$status = (string)$t->getStatus();
			$counts[match ($status) { 'done', 'cancelled' => 'done', 'todo' => 'open', default => 'in_progress' }]++;
			$requester = (string)$t->getRequester();
			$out[] = [
				'id' => (int)$t->getId(),
				'title' => $t->getTitle(),
				'status' => $status,
				'createdAt' => (int)$t->getCreatedAt(),
				'requester' => $requester === '' ? null
					: (str_starts_with($requester, 'mailto:') ? substr($requester, 7) : $this->principals->getUserDisplayName($requester)),
			];
		}
		usort($out, static fn ($a, $b) => $b['createdAt'] <=> $a['createdAt']);
		return ['counts' => $counts, 'requests' => array_slice($out, 0, 20), 'total' => count($out)];
	}
}
