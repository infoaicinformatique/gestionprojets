<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\Defaults;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Util;

/**
 * Rapport d'avancement envoyé par e-mail (serveur de messagerie de Nextcloud).
 */
class ReportService {
	private const STATUS = [
		'planned' => 'Planifié', 'active' => 'Actif', 'on_hold' => 'En pause', 'completed' => 'Terminé', 'cancelled' => 'Annulé',
	];

	public function __construct(
		private ProjectService $projects,
		private PermissionService $permissions,
		private MemberMapper $memberMapper,
		private PrincipalService $principals,
		private ContactService $contacts,
		private EventService $events,
		private IUserManager $userManager,
		private IMailer $mailer,
		private Defaults $defaults,
		private CospendService $cospend,
		private MailAccountService $mailAccounts,
	) {
	}

	/**
	 * Destinataires proposés : membres de l'équipe (comptes avec adresse e-mail) et parties prenantes.
	 */
	public function recipients(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$uids = $this->principals->expandMembers($this->memberMapper->findByProject($projectId));
		$uids[] = (string)$project->getOwnerId();
		$out = [];
		foreach (array_unique($uids) as $uid) {
			$user = $this->userManager->get($uid);
			$email = $user?->getEMailAddress();
			if ($user !== null && $email) {
				$out[] = ['kind' => 'member', 'name' => $user->getDisplayName(), 'email' => $email];
			}
		}
		foreach ($this->contacts->forProject($projectId) as $s) {
			if ($s->getEmail()) {
				$out[] = ['kind' => 'stakeholder', 'name' => (string)$s->getName(), 'email' => (string)$s->getEmail(),
					'organization' => $s->getOrganization()];
			}
		}
		return $out;
	}

	/**
	 * Construit et envoie le rapport. Les destinataires sont mis en copie cachée.
	 *
	 * @param string[] $emails
	 * @param string $accountId compte de l'application Mail à utiliser (vide : serveur de messagerie de Nextcloud)
	 */
	public function send(int $projectId, string $userId, array $emails, string $message = '', string $accountId = ''): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$emails = array_values(array_unique(array_filter(array_map('trim', $emails), fn ($e) => $this->mailer->validateMailAddress($e))));
		if ($emails === []) {
			throw new ValidationException('Aucun destinataire valide');
		}
		if (count($emails) > 100) {
			throw new ValidationException('100 destinataires au maximum');
		}
		$data = $this->projects->widgetData($project);
		$s = $data['stats'];
		$sender = $this->principals->getUserDisplayName($userId);
		$d = static fn ($v) => $v ? date('d/m/Y', (int)strtotime((string)$v)) : '';

		$t = $this->mailer->createEMailTemplate('gestionprojets.report', ['projectId' => $project->getId()]);
		$t->setSubject('Avancement du projet ' . $project->getName() . ' — ' . date('d/m/Y'));
		$t->addHeader();
		$t->addHeading('Avancement : ' . $project->getName());
		if (trim($message) !== '') {
			$t->addBodyText(nl2br(htmlspecialchars(trim($message))), trim($message));
		}
		$t->addBodyText(htmlspecialchars(
			(self::STATUS[$project->getStatus()] ?? $project->getStatus())
			. ($project->getStartDate() ? ' · du ' . $d($project->getStartDate()) . ' au ' . $d($project->getEndDate()) : '')
		));
		$planned = $data['plannedProgress'] !== null ? ' (prévu : ' . (int)$data['plannedProgress'] . ' %)' : '';
		$item = static function (string $plain, ?string $html = null) use ($t): void {
			$t->addBodyListItem($html ?? htmlspecialchars($plain), '', '', $plain, false);
		};
		$item('Avancement : ' . (int)$s['progress'] . ' %' . $planned, 'Avancement : <strong>' . (int)$s['progress'] . ' %</strong>' . $planned);
		$item('Tâches terminées : ' . (int)$s['done'] . ' / ' . (int)$s['total']);
		$item('En retard : ' . (int)$s['overdue'] . ' · bloquées : ' . (int)$s['blocked']);
		$expenses = $this->cospend->getExpenses($project);
		if ($expenses !== null) {
			$currency = $expenses['currency'] === 'EUR' ? '€' : (string)$expenses['currency'];
			$money = static fn (float $v) => number_format($v, 2, ',', "\u{202F}") . "\u{00A0}" . $currency;
			$budget = $project->getBudget() ? ' (' . (int)round($expenses['total'] / (float)$project->getBudget() * 100) . ' % du budget de ' . $money((float)$project->getBudget()) . ')' : '';
			$item('Dépenses : ' . $money($expenses['total']) . $budget, 'Dépenses : <strong>' . htmlspecialchars($money($expenses['total'])) . '</strong>' . htmlspecialchars($budget));
		}

		$section = function (string $title, array $items, callable $line) use ($t, $item): void {
			if ($items === []) {
				return;
			}
			// addBodyText ferme la liste précédente (addHeading ne le fait pas dans le gabarit Nextcloud)
			$t->addBodyText('<strong>' . htmlspecialchars($title) . '</strong>', $title);
			foreach ($items as $entry) {
				$item($line($entry));
			}
		};
		$section('⚠ Tâches en retard', $data['overdue'], fn ($x) => $x['title'] . ' — échéance ' . $d($x['endDate']));
		$section('Échéances des 14 prochains jours', $data['upcoming'], fn ($x) => $x['title'] . ' — ' . $d($x['endDate'])
			. ($x['progress'] ? ' (' . $x['progress'] . ' %)' : ''));
		$section('Jalons', $data['milestones'], fn ($x) => ($x['status'] === 'done' ? '✔ ' : '◆ ') . $x['title'] . ' — ' . $d($x['endDate']));
		$section('Terminées cette semaine', $data['recent'], fn ($x) => '✔ ' . $x['title']);

		$t->addBodyButton('Ouvrir le projet', $data['projectUrl']);
		$t->addFooter('Rapport envoyé par ' . $sender . ' depuis ' . $this->defaults->getName() . ' — Gestion de projets');

		if ($accountId !== '') {
			// Depuis le compte Mail de l'utilisateur : son adresse, son serveur, copie dans ses éléments envoyés
			$this->mailAccounts->send($userId, $accountId, $t->renderSubject(), $t->renderHtml(), $t->renderText(), $emails);
			$this->events->log($project, null, $userId, 'report_sent', ['count' => count($emails)], false);
			return ['sent' => count($emails), 'failed' => [], 'via' => 'mail'];
		}

		$mail = $this->mailer->createMessage();
		$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $sender . ' (' . $this->defaults->getName() . ')']);
		$replyTo = $this->userManager->get($userId)?->getEMailAddress();
		if ($replyTo) {
			$mail->setReplyTo([$replyTo => $sender]);
		}
		$mail->setTo([Util::getDefaultEmailAddress('noreply') => $project->getName()]);
		$mail->setBcc($emails);
		$mail->useTemplate($t);
		$failed = $this->mailer->send($mail);

		$this->events->log($project, null, $userId, 'report_sent', ['count' => count($emails) - count($failed)], false);
		return ['sent' => count($emails) - count($failed), 'failed' => $failed];
	}
}
