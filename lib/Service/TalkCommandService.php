<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Commandes du bot « Gestion de projets » dans la conversation Talk d'un projet.
 *
 *   !tâche Titre de la tâche @identifiant 05/12/2026   crée une tâche (membres et gestionnaires)
 *   !statut                                            avancement, retards et prochaines échéances
 *   !mes-tâches                                        tâches ouvertes de l'auteur dans ce projet
 *   !aide                                              liste des commandes
 *
 * Chaque commande s'exécute avec les droits de l'auteur du message dans le projet.
 */
class TalkCommandService {
	private const HELP = "**Commandes de Gestion de projets**\n"
		. "• `!tâche Titre @identifiant 05/12/2026` : crée une tâche (affectation et échéance facultatives)\n"
		. "• `!statut` : avancement, retards et prochaines échéances du projet\n"
		. "• `!mes-tâches` : vos tâches ouvertes dans ce projet\n"
		. '• `!aide` : cette aide';

	public function __construct(
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private TaskService $tasks,
		private ProjectService $projects,
		private PermissionService $permissions,
		private TalkService $talk,
		private PrincipalService $principals,
		private MemberMapper $memberMapper,
		private SettingsService $settings,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Réponse du bot à un message de la conversation, ou null si ce n'est pas une commande.
	 *
	 * @param array<string, mixed> $invocation message transmis par Talk (format ActivityStreams)
	 */
	public function handle(array $invocation): ?string {
		if (($invocation['type'] ?? '') !== 'Create' || !$this->settings->get('talk_bot')) {
			return null;
		}
		$text = $this->messageText((string)($invocation['object']['content'] ?? ''));
		if (!preg_match('/^\s*!(\S+)\s*(.*)$/su', $text, $m)) {
			return null;
		}
		$command = mb_strtolower($m[1]);
		$args = trim($m[2]);
		$actorId = (string)($invocation['actor']['id'] ?? '');
		if (!str_starts_with($actorId, 'users/')) {
			return null;
		}
		$userId = substr($actorId, 6);
		try {
			$project = $this->projectMapper->findByTalkToken((string)($invocation['target']['id'] ?? ''));
		} catch (DoesNotExistException) {
			return null;
		}
		try {
			return match ($command) {
				'tâche', 'tache', 'task' => $this->createTask($project, $userId, $args),
				'statut', 'status', 'avancement' => $this->status($project, $userId),
				'mes-tâches', 'mes-taches', 'mestaches', 'mestâches' => $this->myTasks($project, $userId),
				'aide', 'help', 'gp' => self::HELP,
				default => null,
			};
		} catch (ForbiddenException|NotFoundException $e) {
			return '⛔ ' . $e->getMessage();
		} catch (ValidationException $e) {
			return '⚠️ ' . $e->getMessage();
		} catch (\Throwable $e) {
			$this->logger->warning('Commande Talk en échec : ' . $e->getMessage(), ['exception' => $e]);
			return '⚠️ La commande n\'a pas pu être exécutée.';
		}
	}

	/**
	 * Texte du message, mentions remplacées par « @identifiant ».
	 */
	public function messageText(string $content): string {
		$data = json_decode($content, true);
		if (!is_array($data)) {
			return $content;
		}
		$message = (string)($data['message'] ?? '');
		foreach ((array)($data['parameters'] ?? []) as $key => $param) {
			if (!is_array($param)) {
				continue;
			}
			$replacement = ($param['type'] ?? '') === 'user' ? '@' . ($param['id'] ?? '') : (string)($param['name'] ?? '');
			$message = str_replace('{' . $key . '}', $replacement, $message);
		}
		return $message;
	}

	/**
	 * « Titre @bob 05/12/2026 » : titre, identifiants mentionnés et échéance.
	 *
	 * @return array{title: string, users: list<string>, due: ?string}
	 */
	public static function parseTask(string $args, int $now): array {
		$users = [];
		if (preg_match_all('/(?<![\w.])@"?([\w.\-@]+)"?/u', $args, $m)) {
			$users = array_values(array_unique($m[1]));
			$args = (string)preg_replace('/(?<![\w.])@"?[\w.\-@]+"?/u', '', $args);
		}
		$due = null;
		if (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b/', $args, $d)) {
			$year = isset($d[3]) ? (int)$d[3] : (int)date('Y', $now);
			$year = $year < 100 ? 2000 + $year : $year;
			if (checkdate((int)$d[2], (int)$d[1], $year)) {
				$due = sprintf('%04d-%02d-%02d', $year, (int)$d[2], (int)$d[1]);
				// Sans année : la prochaine occurrence de la date
				if (!isset($d[3]) && $due < date('Y-m-d', $now)) {
					$due = sprintf('%04d-%02d-%02d', $year + 1, (int)$d[2], (int)$d[1]);
				}
				$args = str_replace($d[0], '', $args);
			}
		} elseif (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $args, $d) && checkdate((int)$d[2], (int)$d[3], (int)$d[1])) {
			$due = $d[0];
			$args = str_replace($d[0], '', $args);
		}
		$title = trim((string)preg_replace('/\s+/u', ' ', $args), " \t\n\r\0\x0B-–—:");
		return ['title' => $title, 'users' => $users, 'due' => $due];
	}

	private function createTask(Project $project, string $userId, string $args): string {
		$parsed = self::parseTask($args, $this->time->getTime());
		if ($parsed['title'] === '') {
			throw new ValidationException('Indiquez le titre : `!tâche Envoyer le devis @bob 05/12`');
		}
		$team = array_flip($this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId())));
		$assignees = [];
		$ignored = [];
		foreach ($parsed['users'] as $uid) {
			if (isset($team[$uid])) {
				$assignees[] = ['userId' => $uid, 'allocation' => 100];
			} else {
				$ignored[] = '@' . $uid;
			}
		}
		// La réponse du bot annonce la tâche : pas de publication automatique en double dans cette conversation
		$this->talk->mute($project->getTalkToken());
		try {
			$task = $this->tasks->create((int)$project->getId(), $userId, [
				'title' => mb_substr($parsed['title'], 0, 250),
				'endDate' => $parsed['due'],
				'assignees' => $assignees,
				'description' => 'Créée depuis la conversation Talk du projet.',
			]);
		} finally {
			$this->talk->mute(null);
		}
		$details = array_filter([
			$parsed['due'] ? 'échéance ' . date('d/m/Y', (int)strtotime($parsed['due'])) : null,
			$assignees ? 'affectée à ' . implode(', ', array_map(static fn ($a) => '@' . $a['userId'], $assignees)) : null,
		]);
		return '✅ Tâche créée : **' . $task['title'] . '**' . ($details ? ' (' . implode(', ', $details) . ')' : '')
			. ($ignored ? "\n" . 'Non affectée à ' . implode(', ', $ignored) . ' (hors de l\'équipe du projet).' : '')
			. "\n" . $this->taskUrl($project, (int)$task['id']);
	}

	private function status(Project $project, string $userId): string {
		$s = $this->projects->getStats((int)$project->getId(), $userId);
		$t = $s['tasks'];
		$lines = ['📊 **' . $project->getName() . '** — avancement ' . (int)$t['progress'] . ' %'
			. ($s['plannedProgress'] !== null ? ' (prévu : ' . (int)$s['plannedProgress'] . ' %)' : '')];
		$lines[] = (int)$t['done'] . ' / ' . (int)$t['total'] . ' tâches terminées · ' . (int)$t['overdue'] . ' en retard · ' . (int)$t['blocked'] . ' bloquée(s)';
		if ($s['upcoming']) {
			$lines[] = '**Prochaines échéances**';
			foreach (array_slice($s['upcoming'], 0, 5) as $u) {
				$lines[] = '• ' . date('d/m', (int)strtotime((string)$u['endDate'])) . ' — ' . $u['title'];
			}
		}
		$lines[] = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		return implode("\n", $lines);
	}

	private function myTasks(Project $project, string $userId): string {
		$this->permissions->requireRole((int)$project->getId(), $userId);
		$mine = array_values(array_filter($this->tasks->mine($userId), static fn ($t) => (int)$t['projectId'] === (int)$project->getId()));
		if ($mine === []) {
			return '🎉 Aucune tâche ouverte pour vous dans ce projet.';
		}
		$today = date('Y-m-d', $this->time->getTime());
		$lines = ['📋 **Vos tâches** (' . count($mine) . ')'];
		foreach (array_slice($mine, 0, 10) as $t) {
			$late = $t['endDate'] && $t['endDate'] < $today ? ' ⚠️' : '';
			$lines[] = '• ' . $t['title'] . ($t['endDate'] ? ' — ' . date('d/m', (int)strtotime((string)$t['endDate'])) . $late : '');
		}
		if (count($mine) > 10) {
			$lines[] = '… et ' . (count($mine) - 10) . ' autre(s)';
		}
		return implode("\n", $lines);
	}

	private function taskUrl(Project $project, int $taskId): string {
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $taskId]);
	}
}
