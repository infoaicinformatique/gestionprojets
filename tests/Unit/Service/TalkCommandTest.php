<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\TalkCommandService;
use PHPUnit\Framework\TestCase;

class TalkCommandTest extends TestCase {
	private const NOW = 1795430400; // 23/11/2026

	public function testTitleUserAndDate(): void {
		$p = TalkCommandService::parseTask('Envoyer le devis @bob 05/12/2026', self::NOW);
		$this->assertSame(['title' => 'Envoyer le devis', 'users' => ['bob'], 'due' => '2026-12-05'], $p);
	}

	public function testDateWithoutYearIsTheNextOne(): void {
		$this->assertSame('2026-12-05', TalkCommandService::parseTask('Relance 5/12', self::NOW)['due']);
		$this->assertSame('2027-01-10', TalkCommandService::parseTask('Bilan 10/01', self::NOW)['due']);
	}

	public function testIsoDateSeveralUsersAndNoDate(): void {
		$p = TalkCommandService::parseTask('@alice @carole Préparer la démo — 2026-12-08', self::NOW);
		$this->assertSame(['alice', 'carole'], $p['users']);
		$this->assertSame('2026-12-08', $p['due']);
		$this->assertSame('Préparer la démo', $p['title']);
		$this->assertNull(TalkCommandService::parseTask('Commander les visuels', self::NOW)['due']);
	}

	public function testInvalidDateStaysInTitle(): void {
		$p = TalkCommandService::parseTask('Version 31/02', self::NOW);
		$this->assertNull($p['due']);
		$this->assertSame('Version 31/02', $p['title']);
	}

	public function testMentionsAreReplacedInMessageText(): void {
		$service = (new \ReflectionClass(TalkCommandService::class))->newInstanceWithoutConstructor();
		$content = json_encode(['message' => '!tâche Envoyer le devis {mention-user1} 05/12', 'parameters' => [
			'mention-user1' => ['type' => 'user', 'id' => 'bob', 'name' => 'Bob Durand'],
		]]);
		$this->assertSame('!tâche Envoyer le devis @bob 05/12', $service->messageText((string)$content));
	}
}
