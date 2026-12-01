<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\SavedViewService;
use PHPUnit\Framework\TestCase;

class SavedViewTest extends TestCase {
	public function testConfigKeepsOnlyKnownKeysWithExpectedTypes(): void {
		$c = SavedViewService::config([
			'search' => str_repeat('x', 300), 'statuses' => ['todo', 3], 'assignee' => 7, 'label' => '4',
			'hideDone' => 1, 'mine' => '', 'groupBy' => 'due', 'script' => '<x>',
		]);
		$this->assertSame(200, mb_strlen($c['search']));
		$this->assertSame(['todo', '3'], $c['statuses']);
		$this->assertSame(7, $c['assignee']);
		$this->assertSame(4, $c['label']);
		$this->assertSame('open', $c['completion']);
		$this->assertArrayNotHasKey('hideDone', $c);
		$this->assertFalse($c['mine']);
		$this->assertSame('due', $c['groupBy']);
		$this->assertArrayNotHasKey('script', $c);
	}

	public function testCompletionChoice(): void {
		$this->assertSame('open', SavedViewService::config([])['completion']);
		$this->assertSame('done', SavedViewService::config(['completion' => 'done'])['completion']);
		$this->assertSame('all', SavedViewService::config(['completion' => 'all'])['completion']);
		$this->assertSame('open', SavedViewService::config(['completion' => 'pirate'])['completion']);
		// Vues enregistrées avant : « Masquer terminées » décochée = toutes les tâches
		$this->assertSame('all', SavedViewService::config(['hideDone' => false])['completion']);
		$this->assertSame('open', SavedViewService::config(['hideDone' => true])['completion']);
	}

	public function testUnknownGroupingIsIgnored(): void {
		$this->assertSame('', SavedViewService::config(['groupBy' => 'couleur'])['groupBy']);
		$this->assertNull(SavedViewService::config(['label' => ''])['label']);
	}
}
