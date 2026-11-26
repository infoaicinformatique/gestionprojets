<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Task;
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

	public function testMeetingWithDateTimeAndDuration(): void {
		$m = TalkCommandService::parseMeeting("Point d'avancement 05/12 14h30 45min", self::NOW);
		$this->assertSame(["Point d'avancement", '2026-12-05', '14:30', 45], [$m['title'], $m['date'], $m['time'], $m['duration']]);
		$m = TalkCommandService::parseMeeting('Revue de sprint demain 9h', self::NOW);
		$this->assertSame(['Revue de sprint', date('Y-m-d', self::NOW + 86400), '09:00', 60], [$m['title'], $m['date'], $m['time'], $m['duration']]);
		$this->assertNull(TalkCommandService::parseMeeting('Atelier', self::NOW)['time']);
	}

	public function testFindTasksByNumberOrTitle(): void {
		$make = static function (int $id, string $title): Task {
			$t = new Task();
			$t->setId($id);
			$t->setTitle($title);
			return $t;
		};
		$tasks = [$make(3, 'Maquettes écran d\'accueil'), $make(4, 'Maquettes mobiles'), $make(7, 'Recette')];
		$this->assertSame([7], array_map(static fn ($t) => $t->getId(), TalkCommandService::findTasks($tasks, '#7')));
		$this->assertCount(2, TalkCommandService::findTasks($tasks, 'maquettes'));
		$this->assertSame([3], array_map(static fn ($t) => $t->getId(), TalkCommandService::findTasks($tasks, 'ecran')));
		$this->assertSame([7], array_map(static fn ($t) => $t->getId(), TalkCommandService::findTasks($tasks, 'RECETTE')));
	}

	public function testPostponeArguments(): void {
		$this->assertSame(['12', 7], TalkCommandService::parsePostpone('12'));
		$this->assertSame(['12', 3], TalkCommandService::parsePostpone('12 3'));
		$this->assertSame(['maquettes', 10], TalkCommandService::parsePostpone('maquettes 10 jours'));
		$this->assertSame(['page 2', 7], TalkCommandService::parsePostpone('page 2 7j'));
	}
}
