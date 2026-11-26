<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\RiskService;
use PHPUnit\Framework\TestCase;

class RiskTest extends TestCase {
	public function testScoreAndLevels(): void {
		$this->assertSame(12, RiskService::score(3, 4));
		$this->assertSame(25, RiskService::score(9, 7), 'bornes 1 à 5');
		$this->assertSame('low', RiskService::level(3));
		$this->assertSame('medium', RiskService::level(4));
		$this->assertSame('high', RiskService::level(12));
		$this->assertSame('critical', RiskService::level(15));
	}

	public function testSummaryCountsOnlyOpenRisksInTheMatrix(): void {
		$s = RiskService::summary([
			['status' => 'open', 'probability' => 4, 'impact' => 5, 'level' => 'critical', 'reviewDue' => true],
			['status' => 'mitigating', 'probability' => 2, 'impact' => 2, 'level' => 'medium', 'reviewDue' => false],
			['status' => 'occurred', 'probability' => 5, 'impact' => 5, 'level' => 'critical'],
			['status' => 'closed', 'probability' => 1, 'impact' => 1, 'level' => 'low'],
		]);
		$this->assertSame(1, $s['matrix'][4][5]);
		$this->assertSame(1, $s['matrix'][2][2]);
		$this->assertSame(0, $s['matrix'][5][5]);
		$this->assertSame(['low' => 0, 'medium' => 1, 'high' => 0, 'critical' => 1], $s['counts']);
		$this->assertSame(1, $s['occurred']);
		$this->assertSame(1, $s['reviewDue']);
	}
}
