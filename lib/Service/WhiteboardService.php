<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\App\IAppManager;

/**
 * Intégration Whiteboard : tableaux blancs collaboratifs du projet.
 *
 * Un tableau est un fichier `.whiteboard` (format Excalidraw : éléments, fichiers, état) créé dans le dossier du
 * projet, partagé avec l'équipe, et rattaché au projet ou à une tâche. Les modèles « Kanban » et « Frise » sont
 * générés à partir des tâches du projet.
 */
class WhiteboardService {
	public const TEMPLATES = ['blank', 'brainstorm', 'retrospective', 'kanban', 'timeline'];

	private const STATUS = [
		'todo' => ['À faire', '#f1f3f5'],
		'in_progress' => ['En cours', '#e7f1ff'],
		'review' => ['En revue', '#fff4e6'],
		'blocked' => ['Bloquée', '#ffe3e3'],
		'done' => ['Terminée', '#ebfbee'],
	];
	private const STICKY = '#ffec99';
	private const INK = '#1e1e1e';

	/** @var list<array<string, mixed>> */
	private array $elements = [];
	private int $seq = 0;

	public function __construct(
		private FolderService $folders,
		private AttachmentService $attachments,
		private TaskService $tasks,
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private SettingsService $settings,
		private IAppManager $appManager,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('whiteboard_integration') && $this->appManager->isInstalled('whiteboard');
	}

	public function create(int $projectId, ?int $taskId, string $userId, string $title, string $template): array {
		if (!$this->isAvailable()) {
			throw new ValidationException('L\'intégration Whiteboard n\'est pas disponible');
		}
		$title = trim($title);
		if ($title === '') {
			throw new ValidationException('Le nom du tableau est obligatoire');
		}
		if (!in_array($template, self::TEMPLATES, true)) {
			$template = 'blank';
		}
		$task = null;
		if ($taskId !== null) {
			[$task, $project] = $this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
			if ((int)$project->getId() !== $projectId) {
				throw new ValidationException('Tâche d\'un autre projet');
			}
		} else {
			$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		}
		$folder = $this->folders->getAttachmentFolder($project, $task);
		$name = $folder->getNonExistingName(FolderService::sanitizeName($title) . '.whiteboard');
		$file = $folder->newFile($name, (string)json_encode($this->board($project, $task, $title, $template), JSON_UNESCAPED_UNICODE));
		return $this->attachments->recordNode($project, $task, $userId, $file, (string)$project->getFolderOwner());
	}

	/**
	 * Contenu du tableau (format des fichiers .whiteboard).
	 *
	 * @return array<string, mixed>
	 */
	public function board(Project $project, ?Task $task, string $title, string $template): array {
		$this->elements = [];
		$this->seq = 0;
		if ($template !== 'blank') {
			$this->text(0, -90, $title, 32);
			$this->text(0, -45, $task !== null ? $task->getTitle() . ' — ' . $project->getName() : (string)$project->getName(), 18, '#868e96');
		}
		match ($template) {
			'brainstorm' => $this->brainstorm((string)$project->getName()),
			'retrospective' => $this->retrospective(),
			'kanban' => $this->kanban($project),
			'timeline' => $this->timeline($project),
			default => null,
		};
		return [
			'type' => 'excalidraw',
			'version' => 2,
			'source' => 'gestionprojets',
			'elements' => $this->elements,
			'appState' => ['viewBackgroundColor' => '#ffffff', 'gridSize' => null],
			'files' => (object)[],
			'scrollToContent' => true,
		];
	}

	private function brainstorm(string $topic): void {
		$this->box(360, 220, 280, 120, $topic, '#d0bfff', 'ellipse', 22);
		$spots = [[0, 0], [380, -20], [760, 0], [-40, 230], [800, 230], [0, 460], [380, 480], [760, 460]];
		foreach ($spots as $i => [$x, $y]) {
			$this->box($x, $y + 20, 200, 120, 'Idée ' . ($i + 1), self::STICKY);
		}
	}

	private function retrospective(): void {
		$columns = [['👍 Ce qui a bien marché', '#ebfbee'], ['🔧 À améliorer', '#fff4e6'], ['🚀 Actions', '#e7f5ff']];
		foreach ($columns as $i => [$label, $color]) {
			$x = $i * 380;
			$this->rect($x, 0, 350, 620, $color, 'transparent');
			$this->text($x + 20, 20, $label, 24);
			for ($n = 0; $n < 3; $n++) {
				$this->box($x + 25, 80 + $n * 170, 300, 140, '', self::STICKY);
			}
		}
	}

	private function kanban(Project $project): void {
		$tasks = $this->leafTasks($project);
		$col = 0;
		foreach (self::STATUS as $status => [$label, $color]) {
			$list = array_values(array_filter($tasks, static fn (Task $t) => $t->getStatus() === $status));
			$x = $col * 300;
			$height = max(260, 80 + min(count($list), 25) * 110);
			$this->rect($x, 0, 280, $height, $color, 'transparent');
			$this->text($x + 16, 16, $label . ' (' . count($list) . ')', 22);
			foreach (array_slice($list, 0, 25) as $i => $t) {
				$line = $this->wrap((string)$t->getTitle(), 26, 3);
				if ($t->getEndDate()) {
					$line .= "\n" . 'échéance ' . date('d/m/Y', (int)strtotime((string)$t->getEndDate()));
				}
				$this->box($x + 15, 64 + $i * 110, 250, 95, $line, (int)$t->getPriority() >= 2 ? '#ffc9c9' : self::STICKY, 'rectangle', 16);
			}
			$col++;
		}
	}

	private function timeline(Project $project): void {
		$tasks = array_values(array_filter($this->taskMapper->findByProject((int)$project->getId()),
			static fn (Task $t) => $t->getStartDate() || $t->getEndDate()));
		$dates = [];
		foreach ($tasks as $t) {
			foreach ([$t->getStartDate(), $t->getEndDate()] as $d) {
				if ($d) {
					$dates[] = (int)strtotime((string)$d);
				}
			}
		}
		foreach ([$project->getStartDate(), $project->getEndDate()] as $d) {
			if ($d) {
				$dates[] = (int)strtotime((string)$d);
			}
		}
		if ($dates === []) {
			$this->text(0, 0, 'Aucune tâche datée : renseignez les dates des tâches pour obtenir la frise.', 20);
			return;
		}
		$start = strtotime(date('Y-m-01', min($dates)));
		$end = strtotime(date('Y-m-t', max($dates)) . ' +1 day');
		$days = max(1, ($end - $start) / 86400);
		$width = (int)min(2400, max(900, $days * 12));
		$px = static fn (int $ts) => (int)round(($ts - $start) / 86400 / $days * $width);
		// Axe des mois
		$this->rect(0, 40, $width, 4, '#495057', '#495057');
		for ($m = $start; $m < $end; $m = strtotime('+1 month', $m)) {
			$this->rect($px($m), 30, 2, 24, '#495057', '#495057');
			$this->text($px($m) + 6, 0, $this->month($m), 16, '#495057');
		}
		// Phases et tâches en barres, jalons en losanges
		$row = 0;
		usort($tasks, static fn (Task $a, Task $b) => strcmp((string)($a->getStartDate() ?: $a->getEndDate()), (string)($b->getStartDate() ?: $b->getEndDate())));
		foreach (array_slice($tasks, 0, 40) as $t) {
			$y = 80 + $row * 56;
			$from = (int)strtotime((string)($t->getStartDate() ?: $t->getEndDate()));
			$to = (int)strtotime((string)($t->getEndDate() ?: $t->getStartDate()) . ' +1 day');
			if ($t->getType() === 'milestone') {
				$this->shape('diamond', $px($from) - 14, $y + 4, 28, 28, '#be4bdb', '#862e9c');
				$this->text($px($from) + 22, $y + 8, $t->getTitle() . ' · ' . date('d/m', $from), 16);
			} else {
				$isPhase = $t->getType() === 'phase' || !$t->getParentId();
				$color = $t->getStatus() === 'done' ? '#b2f2bb' : ($isPhase ? '#a5d8ff' : '#ffec99');
				$w = max(24, $px($to) - $px($from));
				$this->rect($px($from), $y, $w, 36, $color, '#495057');
				$this->text($px($from) + $w + 10, $y + 8, (string)$t->getTitle(), 16);
			}
			$row++;
		}
		// Aujourd'hui
		$now = time();
		if ($now > $start && $now < $end) {
			$this->rect($px($now), 30, 3, 70 + $row * 56, '#e03131', '#e03131');
			$this->text($px($now) + 6, 60 + $row * 56, 'Aujourd\'hui', 14, '#e03131');
		}
	}

	/**
	 * @return Task[] tâches sans sous-tâches (les phases sont résumées par leurs tâches)
	 */
	private function leafTasks(Project $project): array {
		$tasks = $this->taskMapper->findByProject((int)$project->getId());
		$parents = [];
		foreach ($tasks as $t) {
			if ($t->getParentId()) {
				$parents[(int)$t->getParentId()] = true;
			}
		}
		return array_values(array_filter($tasks, static fn (Task $t) => !isset($parents[(int)$t->getId()]) && $t->getStatus() !== 'cancelled'));
	}

	/**
	 * Coupe un texte en lignes d'au plus $width caractères (au plus $max lignes, « … » si tronqué).
	 */
	private function wrap(string $text, int $width, int $max): string {
		$lines = explode("\n", wordwrap($text, $width, "\n", true));
		if (count($lines) > $max) {
			$lines = array_slice($lines, 0, $max);
			$lines[$max - 1] = rtrim(mb_substr($lines[$max - 1], 0, $width - 1)) . '…';
		}
		return implode("\n", $lines);
	}

	private function month(int $ts): string {
		$names = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
		return $names[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
	}

	// --- Éléments Excalidraw ---

	/**
	 * @return array<string, mixed>
	 */
	private function base(string $type, float $x, float $y, float $w, float $h): array {
		$this->seq++;
		return [
			'id' => 'gp' . $this->seq . '-' . substr(md5((string)$this->seq . $type), 0, 8),
			'type' => $type,
			'x' => $x, 'y' => $y, 'width' => $w, 'height' => $h,
			'angle' => 0,
			'strokeColor' => self::INK,
			'backgroundColor' => 'transparent',
			'fillStyle' => 'solid',
			'strokeWidth' => 1,
			'strokeStyle' => 'solid',
			'roughness' => 1,
			'opacity' => 100,
			'groupIds' => [],
			'frameId' => null,
			'roundness' => null,
			'seed' => 1000 + $this->seq,
			'version' => 1,
			'versionNonce' => 2000 + $this->seq,
			'isDeleted' => false,
			'boundElements' => null,
			'updated' => 1,
			'link' => null,
			'locked' => false,
		];
	}

	private function shape(string $type, float $x, float $y, float $w, float $h, string $bg, string $stroke): string {
		$e = $this->base($type, $x, $y, $w, $h);
		$e['backgroundColor'] = $bg;
		$e['strokeColor'] = $stroke;
		$e['roundness'] = $type === 'rectangle' ? ['type' => 3] : ['type' => 2];
		$this->elements[] = $e;
		return (string)$e['id'];
	}

	private function rect(float $x, float $y, float $w, float $h, string $bg, string $stroke): string {
		return $this->shape('rectangle', $x, $y, $w, $h, $bg, $stroke === 'transparent' ? '#ced4da' : $stroke);
	}

	private function text(float $x, float $y, string $content, int $size = 20, string $color = self::INK, ?string $container = null, float $w = 0, float $h = 0): string {
		$lines = explode("\n", $content);
		$longest = max(array_map('mb_strlen', $lines) ?: [1]);
		$e = $this->base('text', $x, $y, $w ?: max(10, $longest * $size * 0.55), $h ?: count($lines) * $size * 1.25);
		$e['strokeColor'] = $color;
		$e += [
			'text' => $content,
			'originalText' => $content,
			'fontSize' => $size,
			'fontFamily' => 5,
			'textAlign' => $container ? 'center' : 'left',
			'verticalAlign' => $container ? 'middle' : 'top',
			'containerId' => $container,
			'lineHeight' => 1.25,
			'autoResize' => $container === null,
		];
		$this->elements[] = $e;
		return (string)$e['id'];
	}

	/**
	 * Forme avec texte lié (le texte suit la forme et s'y ajuste).
	 */
	private function box(float $x, float $y, float $w, float $h, string $label, string $bg, string $type = 'rectangle', int $size = 18): void {
		$id = $this->shape($type, $x, $y, $w, $h, $bg, '#868e96');
		if ($label === '') {
			return;
		}
		$lines = max(1, count(explode("\n", $label)));
		$textId = $this->text($x + 10, $y + $h / 2 - $lines * $size * 0.625, $label, $size, self::INK, $id, $w - 20, $lines * $size * 1.25);
		$index = count($this->elements) - 2;
		$this->elements[$index]['boundElements'] = [['type' => 'text', 'id' => $textId]];
	}
}
