<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\FinanceService;
use PHPUnit\Framework\TestCase;

class FinanceIndicatorsTest extends TestCase {
	public function testPlannedShare(): void {
		$this->assertSame(0.0, FinanceService::plannedShare('2026-12-01', '2026-12-10', '2026-11-30'));
		$this->assertSame(1.0, FinanceService::plannedShare('2026-12-01', '2026-12-10', '2026-12-10'));
		$this->assertEqualsWithDelta(0.5, FinanceService::plannedShare('2026-12-01', '2026-12-10', '2026-12-05'), 0.001);
		$this->assertSame(0.0, FinanceService::plannedShare(null, null, '2026-12-05'));
		// Sans date de début : tout est dû à l'échéance
		$this->assertSame(0.0, FinanceService::plannedShare(null, '2026-12-10', '2026-12-09'));
		$this->assertSame(1.0, FinanceService::plannedShare(null, '2026-12-10', '2026-12-11'));
	}

	public function testIndicatorsOverrun(): void {
		// 10 000 de budget, 40 % prévu, 30 % réalisé, 4 000 dépensés : on dépense plus vite qu'on n'avance
		$i = FinanceService::indicators(10000, 4000, 3000, 4000);
		$this->assertSame(0.75, $i['cpi']);
		$this->assertSame(0.75, $i['spi']);
		$this->assertEqualsWithDelta(13333.33, $i['eac'], 0.01);
		$this->assertEqualsWithDelta(-3333.33, $i['vac'], 0.01);
		$this->assertSame(40.0, $i['consumed']);
	}

	public function testIndicatorsPrudentWhenAhead(): void {
		// Moins de dépenses que de travail réalisé : la prévision ne promet pas d'économie
		$i = FinanceService::indicators(10000, 3000, 3000, 1500);
		$this->assertSame(2.0, $i['cpi']);
		$this->assertSame(8500.0, $i['eac']);
		$this->assertSame(1500.0, $i['vac']);
		// Rien de dépensé ni de réalisé
		$j = FinanceService::indicators(10000, 0, 0, 0);
		$this->assertNull($j['cpi']);
		$this->assertNull($j['spi']);
		$this->assertSame(10000.0, $j['eac']);
	}
}
