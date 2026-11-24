<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Service\TalkDigestService;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class TalkDigestTest extends TestCase {
	private function task(int $id, string $title, ?string $end, string $status = 'todo'): Task {
		$t = new Task();
		$t->setId($id);
		$t->setTitle($title);
		$t->setEndDate($end);
		$t->setStatus($status);
		$t->setType('task');
		return $t;
	}

	public function testDigest(): void {
		$url = $this->createMock(IURLGenerator::class);
		$url->method('linkToRouteAbsolute')->willReturn('https://cloud/apps/gestionprojets/projects/1');
		$service = new TalkDigestService($url);
		$project = new Project();
		$project->setId(1);
		$project->setName('Refonte site web');

		$this->assertNull($service->build($project, [$this->task(1, 'Plus tard', '2026-12-20'), $this->task(2, 'Faite', '2026-11-20', 'done')], '2026-11-24'));

		$text = (string)$service->build($project, [
			$this->task(3, 'Envoyer le devis', '2026-11-24'),
			$this->task(4, 'Valider la charte', '2026-11-25'),
			$this->task(5, 'Relancer le client', '2026-11-21'),
		], '2026-11-24');
		$this->assertStringContainsString('Point du jour — Refonte site web', $text);
		$this->assertStringContainsString("aujourd'hui — #3 Envoyer le devis", $text);
		$this->assertStringContainsString('demain — #4 Valider la charte', $text);
		$this->assertStringContainsString('#5 Relancer le client — 3 j de retard', $text);
		$this->assertStringContainsString('!fait', $text);
		// Salon Element : pas de commandes du bot
		$element = (string)$service->build($project, [$this->task(3, 'Envoyer le devis', '2026-11-24')], '2026-11-24', false);
		$this->assertStringNotContainsString('!fait', $element);
		$this->assertStringContainsString('Envoyer le devis', $element);
	}
}
