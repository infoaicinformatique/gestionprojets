<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\RecurrenceService;
use PHPUnit\Framework\TestCase;

class RecurrenceTest extends TestCase {
	public function testFrequencies(): void {
		$this->assertSame('2026-11-27', RecurrenceService::next('2026-11-26', 'daily'));
		$this->assertSame('2026-12-10', RecurrenceService::next('2026-11-26', 'weekly', 2));
		$this->assertSame('2027-02-26', RecurrenceService::next('2026-11-26', 'monthly', 3));
		$this->assertSame('2027-11-26', RecurrenceService::next('2026-11-26', 'yearly'));
	}

	public function testEndOfMonthKeepsItsAnchor(): void {
		$this->assertSame('2027-02-28', RecurrenceService::next('2027-01-31', 'monthly', 1, 31));
		$this->assertSame('2027-03-31', RecurrenceService::next('2027-02-28', 'monthly', 1, 31));
		$this->assertSame('2028-02-29', RecurrenceService::next('2027-02-28', 'yearly', 1, 29));
	}

	public function testDurationIsKeptAndEndStopsTheSeries(): void {
		$this->assertSame(['start' => '2026-12-27', 'end' => '2026-12-30'],
			RecurrenceService::nextDates('2026-11-27', '2026-11-30', 'monthly', 1, null, '2026-11-26', 30));
		$this->assertSame(['start' => null, 'end' => '2026-12-03'],
			RecurrenceService::nextDates(null, '2026-11-26', 'weekly', 1, null, '2026-11-26'));
		$this->assertNull(RecurrenceService::nextDates(null, '2026-12-20', 'weekly', 1, '2026-12-25', '2026-11-26'));
	}
}
