<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\DAV;

use OCA\GestionProjets\DAV\CalendarBackend;
use PHPUnit\Framework\TestCase;

class PriorityTest extends TestCase {
	public function testRoundTrip(): void {
		foreach ([0, 1, 2, 3] as $p) {
			$this->assertSame($p, CalendarBackend::fromIcalPriority(CalendarBackend::toIcalPriority($p)));
		}
	}

	public function testIcalValues(): void {
		$this->assertSame(3, CalendarBackend::fromIcalPriority(1));
		$this->assertSame(2, CalendarBackend::fromIcalPriority(4));
		$this->assertSame(1, CalendarBackend::fromIcalPriority(0)); // non définie
		$this->assertSame(0, CalendarBackend::fromIcalPriority(9));
	}
}
