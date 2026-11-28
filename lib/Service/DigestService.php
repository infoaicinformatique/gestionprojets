<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\EventMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\Notification\IManager as INotificationManager;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Récapitulatif hebdomadaire personnel : tâches de la semaine, retards, tâches à valider, jalons à venir et activité
 * des projets, envoyé par e-mail et/ou notification le jour choisi par chacun (lundi par défaut).
 *
 * Préférences (gestionprojets, par utilisateur) : digest_channel (email, notification, both, off), digest_day (1 = lundi
 * … 7 = dimanche), digest_last (date du dernier envoi).
 */
class DigestService {
	public const CHANNELS = ['email', 'notification', 'both', 'off'];

	public function __construct(
		private IConfig $config,
		private SettingsService $settings,
		private TaskService $tasks,
		private ApprovalService $approvals,
		private PermissionService $permissions,
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private ResourceMapper $resourceMapper,
		private EventMapper $eventMapper,
		private IUserManager $userManager,
		private IMailer $mailer,
		private INotificationManager $notifications,
		private IURLGenerator $urlGenerator,
		private IFactory $l10nFactory,
		private Defaults $defaults,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/** Préférences de l'utilisateur */
	public function preferences(string $userId): array {
		$channel = $this->config->getUserValue($userId, Application::APP_ID, 'digest_channel', 'email');
		$day = (int)$this->config->getUserValue($userId, Application::APP_ID, 'digest_day', '1');
		return [
			'channel' => in_array($channel, self::CHANNELS, true) ? $channel : 'email',
			'day' => $day >= 1 && $day <= 7 ? $day : 1,
			'enabled' => (bool)$this->settings->get('weekly_digest'),
			'hour' => (int)$this->settings->get('weekly_digest_hour'),
			'hasEmail' => (string)($this->userManager->get($userId)?->getEMailAddress() ?? '') !== '',
		];
	}

	public function savePreferences(string $userId, array $input): array {
		if (isset($input['channel']) && in_array($input['channel'], self::CHANNELS, true)) {
			$this->config->setUserValue($userId, Application::APP_ID, 'digest_channel', (string)$input['channel']);
		}
		if (isset($input['day']) && (int)$input['day'] >= 1 && (int)$input['day'] <= 7) {
			$this->config->setUserValue($userId, Application::APP_ID, 'digest_day', (string)(int)$input['day']);
		}
		return $this->preferences($userId);
	}

	/**
	 * Comptes concernés : personnes affectées à des tâches (ressources reliées à un compte) et propriétaires de projet.
	 *
	 * @return string[]
	 */
	public function candidates(): array {
		$users = [];
		foreach ($this->resourceMapper->findAll() as $r) {
			if ($r->getUserId()) {
				$users[(string)$r->getUserId()] = true;
			}
		}
		foreach ($this->projectMapper->findAll() as $p) {
			if ($p->getOwnerId()) {
				$users[(string)$p->getOwnerId()] = true;
			}
		}
		return array_keys($users);
	}

	/**
	 * Envoi planifié : le jour choisi, à partir de l'heure réglée par l'administrateur, une fois par jour.
	 */
	public function runScheduled(): int {
		if (!$this->settings->get('weekly_digest')) {
			return 0;
		}
		$sent = 0;
		foreach ($this->candidates() as $uid) {
			$user = $this->userManager->get($uid);
			if ($user === null || !$user->isEnabled()) {
				continue;
			}
			$prefs = $this->preferences($uid);
			if ($prefs['channel'] === 'off') {
				continue;
			}
			$now = $this->now($uid);
			if ((int)$now->format('N') !== $prefs['day'] || (int)$now->format('G') < $prefs['hour']) {
				continue;
			}
			$today = $now->format('Y-m-d');
			if ($this->config->getUserValue($uid, Application::APP_ID, 'digest_last', '') === $today) {
				continue;
			}
			try {
				if ($this->send($uid)) {
					$sent++;
				}
			} catch (\Throwable $e) {
				$this->logger->warning('Récapitulatif hebdomadaire de ' . $uid . ' : ' . $e->getMessage(), ['exception' => $e]);
			}
			$this->config->setUserValue($uid, Application::APP_ID, 'digest_last', $today);
		}
		return $sent;
	}

	/**
	 * Envoie le récapitulatif (canal choisi ; $force : même vide, pour l'aperçu demandé par l'utilisateur).
	 *
	 * @return bool envoyé (rien n'est envoyé si la semaine est vide, sauf aperçu)
	 */
	public function send(string $userId, bool $force = false, ?string $channel = null): bool {
		$data = $this->build($userId);
		if (!$force && $data['empty']) {
			return false;
		}
		$channel ??= $this->preferences($userId)['channel'];
		if ($channel === 'off') {
			$channel = 'email';
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($this->userManager->get($userId)));
		$ok = false;
		if (in_array($channel, ['email', 'both'], true)) {
			try {
				$ok = $this->sendMail($userId, $data, $l);
			} catch (\Throwable $e) {
				$this->logger->warning('Récapitulatif hebdomadaire : envoi de l\'e-mail à ' . $userId . ' impossible : ' . $e->getMessage());
			}
		}
		if (in_array($channel, ['notification', 'both'], true) || ($channel === 'email' && !$ok)) {
			$this->sendNotification($userId, $data);
			$ok = true;
		}
		return $ok;
	}

	/**
	 * Contenu du récapitulatif.
	 */
	public function build(string $userId): array {
		$now = $this->now($userId);
		$today = $now->format('Y-m-d');
		$weekEnd = $now->modify('+6 days')->format('Y-m-d');
		$in14 = $now->modify('+14 days')->format('Y-m-d');

		$week = [];
		$overdue = [];
		$inProgress = [];
		foreach ($this->tasks->mine($userId) as $t) {
			$line = ['id' => $t['id'], 'title' => $t['title'], 'projectId' => $t['projectId'], 'projectName' => $t['projectName'],
				'endDate' => $t['endDate'], 'progress' => (int)$t['progress'], 'status' => $t['status']];
			if ($t['endDate'] && $t['endDate'] < $today) {
				$overdue[] = $line;
			} elseif ($t['endDate'] && $t['endDate'] <= $weekEnd) {
				$week[] = $line;
			} elseif ($t['status'] === 'in_progress' || ($t['startDate'] && $t['startDate'] <= $weekEnd && $t['startDate'] >= $today)) {
				$inProgress[] = $line;
			}
		}

		$projectIds = $this->permissions->accessibleProjectIds($userId);
		$projects = [];
		foreach ($this->projectMapper->findByIds($projectIds) as $p) {
			if (!$p->getArchived() && !in_array($p->getStatus(), ['completed', 'cancelled'], true)) {
				$projects[(int)$p->getId()] = $p;
			}
		}

		$approvals = [];
		foreach ($this->approvals->pendingFor($userId) as $t) {
			if (isset($projects[(int)$t->getProjectId()])) {
				$approvals[] = ['id' => (int)$t->getId(), 'title' => (string)$t->getTitle(), 'projectId' => (int)$t->getProjectId(),
					'projectName' => (string)$projects[(int)$t->getProjectId()]->getName(), 'endDate' => $t->getEndDate()];
			}
		}

		$milestones = [];
		foreach ($projects as $pid => $p) {
			foreach ($this->taskMapper->findByProject($pid) as $t) {
				if ($t->getType() === 'milestone' && $t->getStatus() !== 'done' && $t->getEndDate()
					&& $t->getEndDate() >= $today && $t->getEndDate() <= $in14) {
					$milestones[] = ['id' => (int)$t->getId(), 'title' => (string)$t->getTitle(), 'projectId' => $pid,
						'projectName' => (string)$p->getName(), 'endDate' => $t->getEndDate()];
				}
			}
		}
		usort($milestones, static fn ($a, $b) => strcmp((string)$a['endDate'], (string)$b['endDate']));

		$activity = [];
		foreach ($this->eventMapper->countSince(array_keys($projects), $this->time->getTime() - 7 * 86400, $userId) as $pid => $counts) {
			$activity[] = [
				'projectId' => $pid,
				'projectName' => (string)$projects[$pid]->getName(),
				'total' => array_sum($counts),
				'created' => $counts['task_created'] ?? 0,
				'status' => $counts['task_status'] ?? 0,
				'comments' => $counts['comment_added'] ?? 0,
				'files' => $counts['attachment_added'] ?? 0,
			];
		}
		usort($activity, static fn ($a, $b) => $b['total'] <=> $a['total']);

		return [
			'date' => $today,
			'week' => $week,
			'overdue' => $overdue,
			'inProgress' => $inProgress,
			'approvals' => $approvals,
			'milestones' => $milestones,
			'activity' => $activity,
			'empty' => $week === [] && $overdue === [] && $approvals === [] && $milestones === [] && $activity === [],
		];
	}

	private function sendMail(string $userId, array $data, IL10N $l): bool {
		$user = $this->userManager->get($userId);
		$email = (string)($user?->getEMailAddress() ?? '');
		if ($email === '') {
			return false;
		}
		$d = static fn ($v) => $v ? date('d/m/Y', (int)strtotime((string)$v)) : '';
		$taskUrl = fn (array $x) => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $x['projectId'], 'taskId' => $x['id']]);

		$t = $this->mailer->createEMailTemplate('gestionprojets.digest', ['userId' => $userId]);
		$t->setSubject($l->t('Votre semaine de projets — %s', [$d($data['date'])]));
		$t->addHeader();
		$t->addHeading($l->t('Bonjour %s, voici votre semaine', [$user?->getDisplayName() ?? $userId]));
		$summary = [];
		if ($data['overdue']) {
			$summary[] = $l->n('%n tâche en retard', '%n tâches en retard', count($data['overdue']));
		}
		$summary[] = $l->n('%n tâche à terminer cette semaine', '%n tâches à terminer cette semaine', count($data['week']));
		if ($data['approvals']) {
			$summary[] = $l->n('%n tâche à valider', '%n tâches à valider', count($data['approvals']));
		}
		$t->addBodyText(htmlspecialchars(implode(' · ', $summary)));

		$section = function (string $title, array $items, callable $line) use ($t): void {
			if ($items === []) {
				return;
			}
			$t->addBodyText('<strong>' . htmlspecialchars($title) . '</strong>', $title);
			foreach ($items as $x) {
				[$plain, $html] = $line($x);
				$t->addBodyListItem($html, '', '', $plain, false);
			}
		};
		$link = fn (array $x, string $text) => '<a href="' . htmlspecialchars($taskUrl($x)) . '">' . htmlspecialchars($text) . '</a>';
		$section('⚠ ' . $l->t('En retard'), $data['overdue'], fn ($x) => [
			$x['title'] . ' (' . $x['projectName'] . ') — ' . $l->t('échéance %s', [$d($x['endDate'])]),
			$link($x, $x['title']) . ' <span style="color:#767676">(' . htmlspecialchars($x['projectName']) . ')</span> — ' . htmlspecialchars($l->t('échéance %s', [$d($x['endDate'])])),
		]);
		$section($l->t('À terminer cette semaine'), $data['week'], fn ($x) => [
			$x['title'] . ' (' . $x['projectName'] . ') — ' . $d($x['endDate']) . ($x['progress'] ? ' · ' . $x['progress'] . ' %' : ''),
			$link($x, $x['title']) . ' <span style="color:#767676">(' . htmlspecialchars($x['projectName']) . ')</span> — ' . $d($x['endDate']) . ($x['progress'] ? ' · ' . $x['progress'] . ' %' : ''),
		]);
		$section($l->t('Aussi en cours'), array_slice($data['inProgress'], 0, 10), fn ($x) => [
			$x['title'] . ' (' . $x['projectName'] . ')',
			$link($x, $x['title']) . ' <span style="color:#767676">(' . htmlspecialchars($x['projectName']) . ')</span>',
		]);
		$section('👍 ' . $l->t('À valider'), $data['approvals'], fn ($x) => [
			$x['title'] . ' (' . $x['projectName'] . ')',
			$link($x, $x['title']) . ' <span style="color:#767676">(' . htmlspecialchars($x['projectName']) . ')</span>',
		]);
		$section('◆ ' . $l->t('Jalons des 14 prochains jours'), $data['milestones'], fn ($x) => [
			$x['title'] . ' (' . $x['projectName'] . ') — ' . $d($x['endDate']),
			$link($x, $x['title']) . ' <span style="color:#767676">(' . htmlspecialchars($x['projectName']) . ')</span> — ' . $d($x['endDate']),
		]);
		$section($l->t('Activité de vos projets (7 derniers jours)'), array_slice($data['activity'], 0, 10), function ($x) use ($l) {
			$parts = [$l->n('%n modification', '%n modifications', $x['total'])];
			if ($x['created']) {
				$parts[] = $l->n('%n tâche créée', '%n tâches créées', $x['created']);
			}
			if ($x['comments']) {
				$parts[] = $l->n('%n commentaire', '%n commentaires', $x['comments']);
			}
			if ($x['files']) {
				$parts[] = $l->n('%n fichier', '%n fichiers', $x['files']);
			}
			$text = $x['projectName'] . ' : ' . implode(', ', $parts);
			$url = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $x['projectId'], 'view' => 'activity']);
			return [$text, '<a href="' . htmlspecialchars($url) . '">' . htmlspecialchars($x['projectName']) . '</a> : ' . htmlspecialchars(implode(', ', $parts))];
		});

		$t->addBodyButton($l->t('Voir mes tâches'), $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.section', ['section' => 'my-tasks']));
		$t->addFooter($l->t('Récapitulatif hebdomadaire de Gestion de projets — modifiable dans vos paramètres personnels'));

		$mail = $this->mailer->createMessage();
		$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $this->defaults->getName()]);
		$mail->setTo([$email => $user?->getDisplayName() ?? $userId]);
		$mail->useTemplate($t);
		return $this->mailer->send($mail) === [];
	}

	private function sendNotification(string $userId, array $data): void {
		$n = $this->notifications->createNotification();
		$n->setApp(Application::APP_ID)
			->setUser($userId)
			->setDateTime($this->time->getDateTime())
			->setObject('digest', $data['date'])
			->setSubject('weekly_digest', [
				'week' => count($data['week']),
				'overdue' => count($data['overdue']),
				'approvals' => count($data['approvals']),
				'milestones' => count($data['milestones']),
			]);
		$this->notifications->notify($n);
	}

	private function now(string $userId): \DateTimeImmutable {
		$tz = $this->config->getUserValue($userId, 'core', 'timezone', '') ?: date_default_timezone_get();
		try {
			$zone = new \DateTimeZone($tz);
		} catch (\Throwable) {
			$zone = new \DateTimeZone('UTC');
		}
		return (new \DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone);
	}
}
