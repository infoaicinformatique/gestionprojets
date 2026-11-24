<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\NoteSyncService;
use PHPUnit\Framework\TestCase;

class NoteSyncTest extends TestCase {
	private const NOTE = "# Réunion\r\n\r\n- [ ] Relire → [tâche #34](https://cloud/index.php/apps/gestionprojets/projects/1/tasks/34)\r\n"
		. "* [X] Planning → [tâche #22](https://cloud/apps/gestionprojets/projects/1/tasks/22)\r\n"
		. "1. [ ] Devis https://cloud/apps/gestionprojets/projects/2/tasks/340\r\n"
		. "Voir aussi https://cloud/apps/gestionprojets/projects/1/tasks/3\r\n"
		. "- [ ] Sans lien\r\n";

	public function testParse(): void {
		$this->assertSame([
			['line' => 2, 'projectId' => 1, 'taskId' => 34, 'checked' => false],
			['line' => 3, 'projectId' => 1, 'taskId' => 22, 'checked' => true],
			['line' => 4, 'projectId' => 2, 'taskId' => 340, 'checked' => false],
			['line' => 5, 'projectId' => 1, 'taskId' => 3, 'checked' => null],
		], NoteSyncService::parse(self::NOTE));
	}

	public function testSetCheckedOnlyTouchesTheTaskAndKeepsLineEndings(): void {
		$checked = NoteSyncService::setChecked(self::NOTE, 34, true);
		$this->assertStringContainsString("- [x] Relire → [tâche #34]", $checked);
		// La tâche 340 n'est pas la tâche 34
		$this->assertStringContainsString('1. [ ] Devis', $checked);
		$this->assertSame(substr_count(self::NOTE, "\r\n"), substr_count($checked, "\r\n"));
		$this->assertSame(self::NOTE, NoteSyncService::setChecked($checked, 34, false));
		$this->assertStringContainsString('* [ ] Planning', NoteSyncService::setChecked(self::NOTE, 22, false));
		// Ligne sans case : inchangée
		$this->assertSame(self::NOTE, NoteSyncService::setChecked(self::NOTE, 3, true));
	}
}
