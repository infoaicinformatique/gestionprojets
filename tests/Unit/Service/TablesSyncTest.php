<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Service\FormService;
use OCA\GestionProjets\Service\TablesSyncService;
use PHPUnit\Framework\TestCase;

class TablesSyncTest extends TestCase {
	private function task(): Task {
		$t = new Task();
		$t->setTitle('Envoyer le planning');
		$t->setStatus('todo');
		$t->setPriority(1);
		$t->setStartDate('2026-12-01');
		$t->setEndDate('2026-12-05');
		$t->setProgress(0);
		return $t;
	}

	public function testCellsInBothFormats(): void {
		$columns = [3 => 'title', 6 => 'status'];
		$expected = ['title' => 'Maquettes', 'status' => 'En cours'];
		$this->assertSame($expected, TablesSyncService::cells([['columnId' => 3, 'value' => 'Maquettes'], ['columnId' => 6, 'value' => 'En cours'], ['columnId' => 9, 'value' => 'x']], $columns));
		$this->assertSame($expected, TablesSyncService::cells([3 => 'Maquettes', 6 => 'En cours', 9 => 'x'], $columns));
	}

	public function testLabels(): void {
		$this->assertSame('in_progress', TablesSyncService::statusOf(' en cours '));
		$this->assertSame('done', TablesSyncService::statusOf('Fait'));
		$this->assertNull(TablesSyncService::statusOf('Peut-être'));
		$this->assertSame(3, TablesSyncService::priorityOf('Urgente'));
		$this->assertSame(2, TablesSyncService::priorityOf('Haute'));
		$this->assertSame('2026-12-08', TablesSyncService::dateOf('2026-12-08 00:00'));
		$this->assertNull(TablesSyncService::dateOf('demain'));
	}

	public function testChanges(): void {
		$this->assertSame([], TablesSyncService::changesFor($this->task(), ['title' => 'Envoyer le planning', 'status' => 'À faire', 'priority' => 'Normale']));
		$this->assertSame(['status' => 'in_progress', 'priority' => 3, 'endDate' => '2026-12-09', 'progress' => 40],
			TablesSyncService::changesFor($this->task(), ['status' => 'En cours', 'priority' => 'Critique', 'end' => '2026-12-09', 'progress' => 40]));
		// Fin avant le début : le début suit
		$this->assertSame(['endDate' => '2026-11-28', 'startDate' => '2026-11-28'], TablesSyncService::changesFor($this->task(), ['end' => '2026-11-28']));
		// Terminée : l'avancement ne s'applique pas
		$this->assertSame(['status' => 'done'], TablesSyncService::changesFor($this->task(), ['status' => 'Terminée', 'progress' => 30]));
	}

	public function testRequesterEmailFromForm(): void {
		$task = FormService::buildTask([
			['text' => 'Objet de la demande', 'type' => 'short', 'answers' => ['Ajouter le logo']],
			['text' => 'Votre adresse e-mail', 'type' => 'short', 'answers' => ['client@exemple.org']],
		], 'Demandes');
		$this->assertSame('client@exemple.org', $task['requesterEmail']);
		$this->assertArrayNotHasKey('requesterEmail', FormService::buildTask([['text' => 'Objet', 'type' => 'short', 'answers' => ['X']]], 'Demandes'));
	}
}
