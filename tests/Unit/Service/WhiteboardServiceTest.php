<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\AttachmentService;
use OCA\GestionProjets\Service\FolderService;
use OCA\GestionProjets\Service\PermissionService;
use OCA\GestionProjets\Service\SettingsService;
use OCA\GestionProjets\Service\TaskService;
use OCA\GestionProjets\Service\WhiteboardService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

class WhiteboardServiceTest extends TestCase {
	private function task(int $id, string $title, string $status, ?int $parent = null, string $type = 'task', ?string $end = null): Task {
		$t = new Task();
		$t->setId($id);
		$t->setTitle($title);
		$t->setStatus($status);
		$t->setParentId($parent);
		$t->setType($type);
		$t->setPriority(1);
		$t->setEndDate($end);
		return $t;
	}

	private function service(array $tasks): WhiteboardService {
		$mapper = $this->createMock(TaskMapper::class);
		$mapper->method('findByProject')->willReturn($tasks);
		return new WhiteboardService($this->createMock(FolderService::class), $this->createMock(AttachmentService::class),
			$this->createMock(TaskService::class), $mapper, $this->createMock(PermissionService::class),
			$this->createMock(SettingsService::class), $this->createMock(IAppManager::class));
	}

	private function project(): Project {
		$p = new Project();
		$p->setId(1);
		$p->setName('Refonte site web');
		return $p;
	}

	/**
	 * @return list<string> textes des notes (textes liés à une forme)
	 */
	private function stickyTexts(array $board): array {
		return array_values(array_map(static fn ($e) => $e['text'], array_filter($board['elements'], static fn ($e) => $e['type'] === 'text' && $e['containerId'] !== null)));
	}

	public function testKanbanUsesLeafTasksAndWrapsTitles(): void {
		$board = $this->service([
			$this->task(1, 'Conception', 'in_progress'),
			$this->task(2, 'Maquettes', 'done', 1),
			$this->task(3, 'Relire les textes de la page d\'accueil du nouveau site', 'todo', 1, 'task', '2026-12-04'),
			$this->task(4, 'Ancienne piste', 'cancelled'),
		])->board($this->project(), null, 'Kanban', 'kanban');

		$texts = $this->stickyTexts($board);
		// La phase « Conception » (qui a des sous-tâches) et la tâche annulée ne sont pas des notes
		$this->assertCount(2, $texts);
		$this->assertSame('Maquettes', $texts[1]);
		$this->assertStringContainsString("\n", $texts[0]);
		$this->assertStringEndsWith('échéance 04/12/2026', $texts[0]);
		foreach (explode("\n", $texts[0]) as $line) {
			$this->assertLessThanOrEqual(26, mb_strlen($line));
		}
	}

	public function testBoundTextsPointToTheirShape(): void {
		$board = $this->service([])->board($this->project(), null, 'Idées', 'brainstorm');
		$byId = [];
		foreach ($board['elements'] as $e) {
			$byId[$e['id']] = $e;
		}
		$this->assertCount(count($board['elements']), $byId, 'identifiants uniques');
		$bound = 0;
		foreach ($board['elements'] as $e) {
			if ($e['type'] === 'text' && $e['containerId'] !== null) {
				$shape = $byId[$e['containerId']];
				$this->assertSame([['type' => 'text', 'id' => $e['id']]], $shape['boundElements']);
				$bound++;
			}
		}
		// le sujet au centre et 8 idées
		$this->assertSame(9, $bound);
	}

	public function testBlankBoardIsEmpty(): void {
		$board = $this->service([])->board($this->project(), null, 'Vierge', 'blank');
		$this->assertSame([], $board['elements']);
		$this->assertSame('excalidraw', $board['type']);
	}
}
