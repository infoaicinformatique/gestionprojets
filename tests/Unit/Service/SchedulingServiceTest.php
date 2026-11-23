<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\SchedulingService;
use PHPUnit\Framework\TestCase;

class SchedulingServiceTest extends TestCase {
	private SchedulingService $service;

	protected function setUp(): void {
		$this->service = new SchedulingService();
	}

	private static function dep(int $p, int $s, string $type = 'FS', int $lag = 0): array {
		return ['predecessorId' => $p, 'successorId' => $s, 'type' => $type, 'lagDays' => $lag];
	}

	public function testDayConversionRoundTrip(): void {
		$this->assertSame('2026-03-29', SchedulingService::fromDay(SchedulingService::toDay('2026-03-29')));
		$this->assertSame(1, SchedulingService::toDay('2026-01-02') - SchedulingService::toDay('2026-01-01'));
	}

	public function testValidDate(): void {
		$this->assertTrue(SchedulingService::isValidDate('2024-02-29'));
		$this->assertFalse(SchedulingService::isValidDate('2023-02-29'));
		$this->assertFalse(SchedulingService::isValidDate('2023-13-01'));
		$this->assertFalse(SchedulingService::isValidDate(null));
		$this->assertFalse(SchedulingService::isValidDate('23/11/2026'));
	}

	public function testWorkingDays(): void {
		// Lundi 23 → dimanche 29 novembre 2026 : 5 jours ouvrés
		$this->assertSame(5, SchedulingService::workingDaysBetween('2026-11-23', '2026-11-29'));
		$this->assertSame(7, SchedulingService::workingDaysBetween('2026-11-23', '2026-11-29', [0, 1, 2, 3, 4, 5, 6]));
		$this->assertSame(0, SchedulingService::workingDaysBetween('2026-11-28', '2026-11-29'));
		$this->assertSame(0, SchedulingService::workingDaysBetween('2026-11-29', '2026-11-28'));
	}

	public function testCycleDetection(): void {
		$deps = [self::dep(1, 2), self::dep(2, 3)];
		$this->assertTrue($this->service->wouldCreateCycle($deps, 3, 1));
		$this->assertTrue($this->service->wouldCreateCycle($deps, 1, 1));
		$this->assertFalse($this->service->wouldCreateCycle($deps, 1, 3));
	}

	public function testFinishToStartPushesSuccessorKeepingDuration(): void {
		$tasks = [
			1 => ['start' => '2026-01-01', 'end' => '2026-01-10'],
			2 => ['start' => '2026-01-05', 'end' => '2026-01-07'],
		];
		$shifted = $this->service->propagate($tasks, [self::dep(1, 2)], [1]);
		$this->assertSame(['start' => '2026-01-11', 'end' => '2026-01-13'], $shifted[2]);
	}

	public function testLagAndChain(): void {
		$tasks = [
			1 => ['start' => '2026-01-01', 'end' => '2026-01-05'],
			2 => ['start' => '2026-01-01', 'end' => '2026-01-02'],
			3 => ['start' => '2026-01-01', 'end' => '2026-01-01'],
		];
		$shifted = $this->service->propagate($tasks, [self::dep(1, 2, 'FS', 2), self::dep(2, 3)], [1]);
		$this->assertSame('2026-01-08', $shifted[2]['start']);
		$this->assertSame('2026-01-09', $shifted[2]['end']);
		$this->assertSame('2026-01-10', $shifted[3]['start']);
	}

	public function testSuccessorAlreadyLaterIsNotPulledBack(): void {
		$tasks = [
			1 => ['start' => '2026-01-01', 'end' => '2026-01-02'],
			2 => ['start' => '2026-02-01', 'end' => '2026-02-03'],
		];
		$this->assertSame([], $this->service->propagate($tasks, [self::dep(1, 2)], [1]));
	}

	public function testOtherDependencyTypes(): void {
		$tasks = [
			1 => ['start' => '2026-01-10', 'end' => '2026-01-20'],
			2 => ['start' => '2026-01-01', 'end' => '2026-01-05'],
		];
		$this->assertSame(['start' => '2026-01-10', 'end' => '2026-01-14'], $this->service->propagate($tasks, [self::dep(1, 2, 'SS')], [1])[2]);
		$this->assertSame(['start' => '2026-01-16', 'end' => '2026-01-20'], $this->service->propagate($tasks, [self::dep(1, 2, 'FF')], [1])[2]);
		$this->assertSame(['start' => '2026-01-06', 'end' => '2026-01-10'], $this->service->propagate($tasks, [self::dep(1, 2, 'SF')], [1])[2]);
	}

	public function testCriticalPath(): void {
		// A (1→5) → B (6→10) ; C (1→3) indépendante, marge de 7 jours
		$tasks = [
			1 => ['start' => '2026-01-01', 'end' => '2026-01-05'],
			2 => ['start' => '2026-01-06', 'end' => '2026-01-10'],
			3 => ['start' => '2026-01-01', 'end' => '2026-01-03'],
		];
		$result = $this->service->criticalPath($tasks, [self::dep(1, 2)]);
		$this->assertSame([1, 2], $result['critical']);
		$this->assertSame(7, $result['float'][3]);
		$this->assertSame(0, $result['float'][1]);
	}

	public function testCriticalPathIgnoresUndatedTasks(): void {
		$tasks = [
			1 => ['start' => null, 'end' => null],
			2 => ['start' => '2026-01-01', 'end' => '2026-01-02'],
		];
		$result = $this->service->criticalPath($tasks, [self::dep(1, 2)]);
		$this->assertSame([2], $result['critical']);
	}
}
