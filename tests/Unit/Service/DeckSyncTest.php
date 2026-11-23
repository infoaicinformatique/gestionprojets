<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Service\DeckSyncService;
use PHPUnit\Framework\TestCase;

class DeckSyncTest extends TestCase {
	private function task(array $values): Task {
		$t = new Task();
		$t->setTitle($values['title'] ?? 'Recette');
		$t->setDescription($values['description'] ?? null);
		$t->setStatus($values['status'] ?? 'todo');
		$t->setType($values['type'] ?? 'task');
		$t->setStartDate($values['start'] ?? '2026-12-01');
		$t->setEndDate($values['end'] ?? '2026-12-05');
		return $t;
	}

	public function testStackTitles(): void {
		$this->assertSame('in_progress', DeckSyncService::statusForStack('Doing'));
		$this->assertSame('done', DeckSyncService::statusForStack(' Terminée '));
		$this->assertSame('review', DeckSyncService::statusForStack('En revue'));
		$this->assertSame('todo', DeckSyncService::statusForStack('Idées'));
	}

	public function testDescriptionWithoutSyncAdditions(): void {
		$synced = "**Phase :** Conception\n\nValider avec le client\n\n---\n[Ouvrir dans Gestion de projets](https://cloud/apps/gestionprojets/projects/1/tasks/3)";
		$this->assertSame('Valider avec le client', DeckSyncService::cleanDescription($synced));
		$this->assertSame('', DeckSyncService::cleanDescription("\n\n---\n[Ouvrir dans Gestion de projets](https://cloud/x)"));
	}

	public function testUnchangedCardGivesNoChange(): void {
		$task = $this->task(['title' => 'Go développement', 'type' => 'milestone', 'start' => '2026-12-10', 'end' => '2026-12-10']);
		$card = ['title' => '◆ Go développement', 'description' => "\n\n---\n[Ouvrir dans Gestion de projets](https://cloud/x)", 'status' => 'todo', 'done' => false, 'due' => '2026-12-10'];
		$this->assertSame([], DeckSyncService::changesFor($task, $card));
	}

	public function testCancelledTaskInDoneColumnIsKept(): void {
		$task = $this->task(['status' => 'cancelled']);
		$card = ['title' => 'Recette', 'description' => '', 'status' => 'done', 'done' => false, 'due' => '2026-12-05'];
		$this->assertSame([], DeckSyncService::changesFor($task, $card));
	}

	public function testMovedDoneAndRescheduledCard(): void {
		$task = $this->task([]);
		$card = ['title' => 'Recette v2', 'description' => 'Avec le client', 'status' => 'review', 'done' => true, 'due' => '2026-11-28'];
		$this->assertSame([
			'title' => 'Recette v2',
			'description' => 'Avec le client',
			'status' => 'done',
			'endDate' => '2026-11-28',
			'startDate' => '2026-11-28',
		], DeckSyncService::changesFor($task, $card));

		$card = ['title' => 'Recette', 'description' => '', 'status' => 'in_progress', 'done' => false, 'due' => '2026-12-09'];
		$this->assertSame(['status' => 'in_progress', 'endDate' => '2026-12-09'], DeckSyncService::changesFor($task, $card));
	}
}
