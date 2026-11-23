<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\FormService;
use PHPUnit\Framework\TestCase;

class FormServiceTest extends TestCase {
	private static function q(string $text, string $type, array $answers): array {
		return ['id' => 1, 'text' => $text, 'type' => $type, 'answers' => $answers];
	}

	public function testBuildTaskFromStandardForm(): void {
		$task = FormService::buildTask([
			self::q('Objet de la demande', 'short', ['Nouveau badge d\'accès']),
			self::q('Description', 'long', ["Badge pour le\nbâtiment B"]),
			self::q('Priorité', 'multiple_unique', ['Haute']),
			self::q('Échéance souhaitée', 'date', ['2026-12-20']),
			self::q('Commentaire', 'short', ['']),
		], 'Demandes – Refonte');
		$this->assertSame('Nouveau badge d\'accès', $task['title']);
		$this->assertSame(2, $task['priority']);
		$this->assertSame('2026-12-20', $task['endDate']);
		$this->assertStringContainsString("**Description**\nBadge pour le\nbâtiment B", $task['description']);
		$this->assertStringNotContainsString('Commentaire', $task['description']);
		$this->assertStringContainsString('Demandes – Refonte', $task['description']);
	}

	public function testFallbacks(): void {
		$task = FormService::buildTask([
			self::q('Votre nom', 'short', ['Alice']),
			self::q('Urgence', 'multiple_unique', ['Critique']),
		], 'Formulaire');
		$this->assertSame('Alice', $task['title']);
		$this->assertSame(3, $task['priority']);
		$this->assertArrayNotHasKey('endDate', $task);

		$empty = FormService::buildTask([], 'Formulaire X');
		$this->assertSame('Demande : Formulaire X', $empty['title']);
		$this->assertArrayNotHasKey('priority', $empty);
	}
}
