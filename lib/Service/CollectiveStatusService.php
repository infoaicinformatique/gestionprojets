<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Project;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Page « Suivi du projet » tenue à jour dans le collectif du projet (Collectives) : avancement, retards,
 * prochaines échéances, jalons, tâches terminées. Les actions sont des cases à cocher liées aux tâches :
 * les cocher dans Collectives termine la tâche (voir NoteSyncService).
 */
class CollectiveStatusService {
	public const PAGE = 'Suivi du projet';
	private const STATUS = [
		'planned' => 'Planifié', 'active' => 'Actif', 'on_hold' => 'En pause', 'completed' => 'Terminé', 'cancelled' => 'Annulé',
	];

	public function __construct(
		private ProjectService $projects,
		private SettingsService $settings,
		private IAppConfig $appConfig,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return $this->settings->get('collectives_integration') && $this->settings->get('collectives_status_page')
			&& class_exists('OCA\\Collectives\\Mount\\CollectiveFolderManager');
	}

	/**
	 * Contenu Markdown de la page (sans l'horodatage, pour détecter les changements).
	 */
	public function render(Project $project): string {
		$data = $this->projects->widgetData($project);
		$s = $data['stats'];
		$d = static fn ($v) => $v ? date('d/m/Y', (int)strtotime((string)$v)) : '';
		$link = fn (array $t) => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $t['id']]);
		$esc = static fn (string $v) => str_replace(['[', ']', '|'], ['\\[', '\\]', '\\|'], $v);
		$item = fn (array $t, string $suffix = '') => '- [' . ($t['status'] === 'done' ? 'x' : ' ') . '] ' . $esc($t['title'])
			. $suffix . ' → [tâche #' . $t['id'] . '](' . $link($t) . ')';

		// Pas de titre : Collectives affiche déjà le nom de la page
		$lines = [];
		$lines[] = '**Avancement : ' . (int)$s['progress'] . ' %**'
			. ($data['plannedProgress'] !== null ? ' (prévu : ' . (int)$data['plannedProgress'] . ' %)' : '')
			. ' · ' . (int)$s['done'] . ' / ' . (int)$s['total'] . ' tâches terminées · ' . (int)$s['overdue'] . ' en retard · ' . (int)$s['blocked'] . ' bloquée(s)';
		$lines[] = '';
		$lines[] = 'Statut : ' . (self::STATUS[$project->getStatus()] ?? (string)$project->getStatus())
			. ($project->getStartDate() ? ' · du ' . $d($project->getStartDate()) . ' au ' . $d($project->getEndDate()) : '');
		if ($data['overdue'] !== []) {
			array_push($lines, '', '## ⚠️ En retard', '');
			foreach ($data['overdue'] as $t) {
				$lines[] = $item($t, ' — échéance ' . $d($t['endDate']));
			}
		}
		if ($data['upcoming'] !== []) {
			array_push($lines, '', '## Prochaines échéances', '');
			foreach ($data['upcoming'] as $t) {
				$lines[] = $item($t, ' — ' . $d($t['endDate']) . ($t['progress'] ? ' (' . $t['progress'] . ' %)' : ''));
			}
		}
		if ($data['milestones'] !== []) {
			array_push($lines, '', '## Jalons', '', '| Jalon | Date | État |', '|---|---|---|');
			foreach ($data['milestones'] as $t) {
				$lines[] = '| ' . $esc($t['title']) . ' | ' . $d($t['endDate']) . ' | ' . ($t['status'] === 'done' ? '✔ atteint' : '◆ à venir') . ' |';
			}
		}
		if ($data['recent'] !== []) {
			array_push($lines, '', '## Terminées récemment', '');
			foreach ($data['recent'] as $t) {
				$lines[] = $item($t + ['status' => 'done']);
			}
		}
		array_push($lines, '', '---', '', '[Ouvrir le projet dans Gestion de projets](' . $data['projectUrl'] . ') · [Planning](' . $data['ganttUrl'] . ')');
		return implode("\n", $lines) . "\n";
	}

	/**
	 * Écrit la page si le projet a changé depuis la dernière fois. Retourne vrai si la page a été écrite.
	 */
	public function update(Project $project, bool $force = false): bool {
		if (!$this->isEnabled() || !$project->getCollectiveId() || $project->getArchived()) {
			return false;
		}
		try {
			$body = $this->render($project);
			$key = 'collective_page_' . $project->getId();
			$hash = md5($body);
			if (!$force && $this->appConfig->getValueString(Application::APP_ID, $key) === $hash) {
				return false;
			}
			/** @psalm-suppress UndefinedClass */
			$folder = \OCP\Server::get('OCA\\Collectives\\Mount\\CollectiveFolderManager')->getFolder((int)$project->getCollectiveId());
			$notice = '> 🔄 Page mise à jour automatiquement par Gestion de projets le ' . date('d/m/Y à H:i')
				. ' : vos modifications seraient remplacées. Cochez une action pour terminer la tâche.';
			$content = $notice . "\n\n" . $body;
			$name = self::PAGE . '.md';
			if ($folder->nodeExists($name)) {
				$folder->get($name)->putContent($content);
			} else {
				$folder->newFile($name, $content);
			}
			$this->appConfig->setValueString(Application::APP_ID, $key, $hash);
			return true;
		} catch (\Throwable $e) {
			$this->logger->info('Page de suivi Collectives non mise à jour : ' . $e->getMessage());
			return false;
		}
	}
}
