<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\ContractService;
use PHPUnit\Framework\TestCase;

class ContractServiceTest extends TestCase {
	private \DateTimeZone $tz;

	protected function setUp(): void {
		$this->tz = new \DateTimeZone('Europe/Paris');
	}

	private function ts(string $s): int {
		return (new \DateTimeImmutable($s, $this->tz))->getTimestamp();
	}

	private function fmt(int $ts): string {
		return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->tz)->format('Y-m-d H:i');
	}

	public function testWithinSameDay(): void {
		// Mardi 10 h + 4 h ouvrées = mardi 14 h
		$due = ContractService::addBusinessHours($this->ts('2026-12-01 10:00'), 4, [1, 2, 3, 4, 5], 8, 18, $this->tz);
		$this->assertSame('2026-12-01 14:00', $this->fmt($due));
	}

	public function testCarriesOverNight(): void {
		// Mardi 16 h + 4 h = mercredi 10 h (2 h le mardi, 2 h le mercredi à partir de 8 h)
		$due = ContractService::addBusinessHours($this->ts('2026-12-01 16:00'), 4, [1, 2, 3, 4, 5], 8, 18, $this->tz);
		$this->assertSame('2026-12-02 10:00', $this->fmt($due));
	}

	public function testOutsideHoursStartsNextMorning(): void {
		// Vendredi 20 h + 1 h = lundi 9 h ; samedi midi + 1 h = lundi 9 h
		$this->assertSame('2026-12-07 09:00', $this->fmt(ContractService::addBusinessHours($this->ts('2026-12-04 20:00'), 1, [1, 2, 3, 4, 5], 8, 18, $this->tz)));
		$this->assertSame('2026-12-07 09:00', $this->fmt(ContractService::addBusinessHours($this->ts('2026-12-05 12:00'), 1, [1, 2, 3, 4, 5], 8, 18, $this->tz)));
		// Avant l'ouverture : 7 h + 2 h = 10 h
		$this->assertSame('2026-12-01 10:00', $this->fmt(ContractService::addBusinessHours($this->ts('2026-12-01 07:00'), 2, [1, 2, 3, 4, 5], 8, 18, $this->tz)));
	}

	public function testSeveralDays(): void {
		// Jeudi 9 h + 40 h (4 journées de 10 h) = mercredi suivant 9 h
		$due = ContractService::addBusinessHours($this->ts('2026-12-03 09:00'), 40, [1, 2, 3, 4, 5], 8, 18, $this->tz);
		$this->assertSame('2026-12-09 09:00', $this->fmt($due));
	}

	public function testEndOfDayIsExact(): void {
		// 8 h + 10 h = 18 h le même jour (pas le lendemain matin)
		$due = ContractService::addBusinessHours($this->ts('2026-12-01 08:00'), 10, [1, 2, 3, 4, 5], 8, 18, $this->tz);
		$this->assertSame('2026-12-01 18:00', $this->fmt($due));
	}

	public function testBusinessHoursBetween(): void {
		$days = [1, 2, 3, 4, 5];
		$this->assertSame(4.0, ContractService::businessHoursBetween($this->ts('2026-12-04 16:00'), $this->ts('2026-12-07 10:00'), $days, 8, 18, $this->tz));
		$this->assertSame(0.0, ContractService::businessHoursBetween($this->ts('2026-12-05 09:00'), $this->ts('2026-12-06 17:00'), $days, 8, 18, $this->tz));
		$from = $this->ts('2026-12-03 09:00');
		$due = ContractService::addBusinessHours($from, 40, $days, 8, 18, $this->tz);
		$this->assertSame(40.0, ContractService::businessHoursBetween($from, $due, $days, 8, 18, $this->tz));
	}

	public function testState(): void {
		$this->assertSame('none', ContractService::state(null, null, 100)['state']);
		$this->assertSame('running', ContractService::state(200, null, 100)['state']);
		$this->assertSame('breached', ContractService::state(50, null, 100)['state']);
		$this->assertSame('met', ContractService::state(200, 150, 300)['state']);
		$this->assertSame('missed', ContractService::state(200, 250, 300)['state']);
	}
}
