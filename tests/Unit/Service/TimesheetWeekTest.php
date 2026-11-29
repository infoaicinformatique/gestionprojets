<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Service\TimesheetService;
use PHPUnit\Framework\TestCase;

class TimesheetWeekTest extends TestCase {
	public function testIsoWeeks(): void {
		$this->assertSame('2026-W48', TimesheetService::weekOf('2026-11-29'));
		$this->assertSame('2026-W53', TimesheetService::weekOf('2027-01-01'));
		$this->assertSame('2027-W01', TimesheetService::weekOf('2027-01-04'));
		$this->assertSame(['2026-11-23', '2026-11-29'], TimesheetService::bounds('2026-W48'));
		$this->assertSame(['2026-12-28', '2027-01-03'], TimesheetService::bounds('2026-W53'));
		$this->assertSame('2027-W01', TimesheetService::shiftWeek('2026-W53', 1));
		$this->assertSame('2026-W47', TimesheetService::shiftWeek('2026-W48', -1));
	}

	public function testInvalidWeek(): void {
		$this->expectException(ValidationException::class);
		TimesheetService::bounds('2026-48');
	}
}
