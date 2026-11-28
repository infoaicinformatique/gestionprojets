<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Db\Weather;
use OCA\GestionProjets\Db\WeatherMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Notification\IManager as INotificationManager;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Météo des projets : chaque semaine, le responsable donne la météo de son projet (☀️ ⛅ 🌧️ ⛈) avec un commentaire.
 * Le portefeuille montre la météo et son évolution ; une synthèse est envoyée chaque semaine aux destinataires
 * choisis par l'administrateur (direction), après un rappel la veille aux responsables qui ne l'ont pas encore donnée.
 */
class WeatherService {
	public const VALUES = ['sunny', 'cloudy', 'rainy', 'stormy'];
	public const ICONS = ['sunny' => '☀️', 'cloudy' => '⛅', 'rainy' => '🌧️', 'stormy' => '⛈️'];
	public const LABELS = ['sunny' => 'Tout va bien', 'cloudy' => 'Vigilance', 'rainy' => 'Difficultés', 'stormy' => 'Critique'];

	public function __construct(
		private WeatherMapper $mapper,
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private MemberMapper $memberMapper,
		private ProjectService $projects,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private SettingsService $settings,
		private IUserManager $userManager,
		private IGroupManager $groupManager,
		private IMailer $mailer,
		private INotificationManager $notifications,
		private IURLGenerator $urlGenerator,
		private IConfig $config,
		private Defaults $defaults,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/** Semaine ISO d'une date (« 2026-W48 ») */
	public static function weekOf(\DateTimeInterface $d): string {
		return $d->format('o') . '-W' . $d->format('W');
	}

	public function currentWeek(): string {
		return self::weekOf($this->time->getDateTime());
	}

	/** Météo de la semaine et historique (12 semaines) d'un projet */
	public function forProject(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$history = array_map([$this, 'serialize'], $this->mapper->findRecent([$projectId], 12));
		$week = $this->currentWeek();
		return [
			'week' => $week,
			'current' => ($history[0]['week'] ?? null) === $week ? $history[0] : null,
			'history' => $history,
			'canEdit' => $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER),
		];
	}

	public function set(int $projectId, string $userId, string $weather, string $comment): array {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		if (!in_array($weather, self::VALUES, true)) {
			throw new ValidationException('Météo inconnue');
		}
		$week = $this->currentWeek();
		$w = $this->mapper->findWeek($projectId, $week) ?? new Weather();
		$w->setProjectId($projectId);
		$w->setWeek($week);
		$w->setWeather($weather);
		$w->setComment(trim($comment) !== '' ? mb_substr(trim($comment), 0, 2000) : null);
		$w->setUserId($userId);
		$w->setUpdatedAt($this->time->getTime());
		$w = $w->getId() === null ? $this->mapper->insert($w) : $this->mapper->update($w);
		return $this->forProject($projectId, $userId);
	}

	/**
	 * Dernière météo et tendance de chaque projet (portefeuille).
	 *
	 * @param int[] $projectIds
	 * @return array<int, array{weather: string, comment: ?string, week: string, current: bool, previous: ?string, trend: int, by: string}>
	 */
	public function latest(array $projectIds): array {
		$byProject = [];
		foreach ($this->mapper->findRecent($projectIds, 2) as $w) {
			$byProject[(int)$w->getProjectId()][] = $w;
		}
		$week = $this->currentWeek();
		$out = [];
		foreach ($byProject as $pid => $list) {
			$last = $list[0];
			$prev = $list[1] ?? null;
			$rank = static fn (?Weather $x) => $x ? array_search($x->getWeather(), self::VALUES, true) : null;
			$out[$pid] = [
				'weather' => (string)$last->getWeather(),
				'comment' => $last->getComment(),
				'week' => (string)$last->getWeek(),
				'current' => $last->getWeek() === $week,
				'previous' => $prev?->getWeather(),
				// > 0 : amélioration, < 0 : dégradation
				'trend' => $prev !== null ? (int)$rank($prev) - (int)$rank($last) : 0,
				'by' => $this->principals->getUserDisplayName($last->getUserId()),
			];
		}
		return $out;
	}

	/**
	 * Synthèse de la météo de tous les projets actifs (page « Météo des projets » et e-mail du vendredi).
	 * $userId : projets accessibles à cet utilisateur ; null : tous (envoi à la direction).
	 */
	public function report(?string $userId): array {
		$ids = $userId !== null ? $this->permissions->accessibleProjectIds($userId) : array_map(static fn (Project $p) => (int)$p->getId(), $this->projectMapper->findAll());
		$projects = array_filter($this->projectMapper->findByIds($ids), static fn (Project $p) => !$p->getArchived() && !in_array($p->getStatus(), ['completed', 'cancelled'], true));
		$weather = $this->latest(array_map(static fn (Project $p) => (int)$p->getId(), $projects));
		$today = $this->time->getDateTime()->format('Y-m-d');
		$rows = [];
		foreach ($projects as $p) {
			$stats = $this->projects->computeTaskStats($this->taskMapper->findByProject((int)$p->getId()), $today);
			$w = $weather[(int)$p->getId()] ?? null;
			$rows[] = [
				'id' => (int)$p->getId(),
				'name' => $p->getName(),
				'code' => $p->getCode(),
				'color' => $p->getColor(),
				'owner' => $this->principals->getUserDisplayName($p->getOwnerId()),
				'endDate' => $p->getEndDate(),
				'progress' => (int)$stats['progress'],
				'overdue' => (int)$stats['overdue'],
				'blocked' => (int)$stats['blocked'],
				'weather' => $w,
				'url' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $p->getId()]),
			];
		}
		$order = array_flip(array_reverse(self::VALUES));
		usort($rows, static fn ($a, $b) => [$a['weather'] ? $order[$a['weather']['weather']] : 9, $a['name']] <=> [$b['weather'] ? $order[$b['weather']['weather']] : 9, $b['name']]);
		$counts = array_fill_keys(self::VALUES, 0);
		$missing = 0;
		foreach ($rows as $r) {
			if ($r['weather'] && $r['weather']['current']) {
				$counts[$r['weather']['weather']]++;
			} else {
				$missing++;
			}
		}
		return ['week' => $this->currentWeek(), 'projects' => $rows, 'counts' => $counts, 'missing' => $missing];
	}

	/**
	 * Envoi de la synthèse et rappel la veille (tâche de fond, toutes les heures).
	 */
	public function runScheduled(): void {
		if (!$this->settings->get('weather_report')) {
			return;
		}
		$now = $this->time->getDateTime();
		$day = (int)$this->settings->get('weather_report_day');
		$hour = (int)$this->settings->get('weather_report_hour');
		$week = $this->currentWeek();
		$dow = (int)$now->format('N');
		if ($dow === (($day + 5) % 7) + 1 && (int)$now->format('G') >= $hour
			&& $this->config->getAppValue(Application::APP_ID, 'weather_reminded', '') !== $week) {
			$this->config->setAppValue(Application::APP_ID, 'weather_reminded', $week);
			$this->remind();
		}
		if ($dow === $day && (int)$now->format('G') >= $hour
			&& $this->config->getAppValue(Application::APP_ID, 'weather_sent', '') !== $week) {
			$this->config->setAppValue(Application::APP_ID, 'weather_sent', $week);
			$this->send();
		}
	}

	/** Rappel aux responsables des projets actifs sans météo cette semaine */
	public function remind(): int {
		$report = $this->report(null);
		$count = 0;
		foreach ($report['projects'] as $row) {
			if ($row['weather'] && $row['weather']['current']) {
				continue;
			}
			$project = $this->projectMapper->find($row['id']);
			$managers = $this->principals->expandMembers(array_filter($this->memberMapper->findByProject($row['id']),
				static fn ($m) => $m->getRole() === PermissionService::ROLE_MANAGER));
			$managers[] = (string)$project->getOwnerId();
			foreach (array_unique(array_filter($managers)) as $uid) {
				try {
					$n = $this->notifications->createNotification();
					$n->setApp(Application::APP_ID)->setUser($uid)->setDateTime($this->time->getDateTime())
						->setObject('weather', $row['id'] . '-' . $report['week'])
						->setSubject('weather_reminder', ['projectId' => $row['id'], 'projectName' => $row['name']]);
					$this->notifications->notify($n);
					$count++;
				} catch (\Throwable $e) {
					$this->logger->warning('Rappel météo : ' . $e->getMessage());
				}
			}
		}
		return $count;
	}

	/**
	 * Envoie la synthèse aux destinataires configurés (ou à ceux donnés).
	 *
	 * @return int destinataires
	 */
	public function send(?array $recipients = null): int {
		$emails = [];
		foreach ($recipients ?? (array)$this->settings->get('weather_report_recipients') as $r) {
			$r = (string)$r;
			if (str_starts_with($r, 'group:')) {
				foreach ($this->groupManager->get(substr($r, 6))?->getUsers() ?? [] as $u) {
					if ($u->getEMailAddress()) {
						$emails[(string)$u->getEMailAddress()] = $u->getDisplayName();
					}
				}
			} elseif (str_starts_with($r, 'user:')) {
				$u = $this->userManager->get(substr($r, 5));
				if ($u?->getEMailAddress()) {
					$emails[(string)$u->getEMailAddress()] = $u->getDisplayName();
				}
			} elseif (filter_var($r, FILTER_VALIDATE_EMAIL)) {
				$emails[$r] = $r;
			}
		}
		if ($emails === []) {
			return 0;
		}
		$report = $this->report(null);
		$t = $this->mailer->createEMailTemplate('gestionprojets.weather', ['week' => $report['week']]);
		$t->setSubject('Météo des projets — semaine ' . substr($report['week'], 6) . ' (' . date('d/m/Y', $this->time->getTime()) . ')');
		$t->addHeader();
		$t->addHeading('Météo des projets');
		$summary = [];
		foreach (self::VALUES as $v) {
			if ($report['counts'][$v]) {
				$summary[] = self::ICONS[$v] . ' ' . $report['counts'][$v] . ' ' . mb_strtolower(self::LABELS[$v]);
			}
		}
		if ($report['missing']) {
			$summary[] = '❔ ' . $report['missing'] . ' sans météo cette semaine';
		}
		$t->addBodyText(htmlspecialchars(implode(' · ', $summary)));
		foreach ($report['projects'] as $row) {
			$w = $row['weather'];
			$icon = $w ? self::ICONS[$w['weather']] : '❔';
			$trend = $w && $w['trend'] > 0 ? ' ↗' : ($w && $w['trend'] < 0 ? ' ↘' : '');
			$stale = $w && !$w['current'] ? ' (météo de la semaine ' . substr($w['week'], 6) . ')' : '';
			$facts = $row['progress'] . ' % · ' . $row['overdue'] . ' en retard' . ($row['blocked'] ? ' · ' . $row['blocked'] . ' bloquée(s)' : '');
			$plain = $icon . $trend . ' ' . $row['name'] . ' — ' . $facts . $stale . ($w && $w['comment'] ? "\n   « " . $w['comment'] . ' » (' . $w['by'] . ')' : '');
			$html = '<span style="font-size:18px">' . $icon . '</span>' . htmlspecialchars($trend) . ' <a href="' . htmlspecialchars($row['url']) . '"><strong>'
				. htmlspecialchars((string)$row['name']) . '</strong></a> <span style="color:#767676">— ' . htmlspecialchars($facts . $stale) . '</span>'
				. ($w && $w['comment'] ? '<br><em>« ' . nl2br(htmlspecialchars((string)$w['comment'])) . ' »</em> <span style="color:#767676">(' . htmlspecialchars((string)$w['by']) . ')</span>' : '');
			$t->addBodyListItem($html, '', '', $plain, false);
		}
		$t->addBodyButton('Voir la météo des projets', $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.section', ['section' => 'weather']));
		$t->addFooter('Synthèse hebdomadaire de Gestion de projets — ' . $this->defaults->getName());
		$mail = $this->mailer->createMessage();
		$mail->setFrom([Util::getDefaultEmailAddress('noreply') => $this->defaults->getName()]);
		$mail->setTo([Util::getDefaultEmailAddress('noreply') => 'Météo des projets']);
		$mail->setBcc(array_keys($emails));
		$mail->useTemplate($t);
		try {
			return count($emails) - count($this->mailer->send($mail));
		} catch (\Throwable $e) {
			$this->logger->warning('Météo des projets : envoi impossible : ' . $e->getMessage());
			return 0;
		}
	}

	private function serialize(Weather $w): array {
		return [
			'week' => $w->getWeek(),
			'weather' => $w->getWeather(),
			'comment' => $w->getComment(),
			'by' => $this->principals->getUserDisplayName($w->getUserId()),
			'updatedAt' => (int)$w->getUpdatedAt(),
		];
	}
}
