<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\BaselineService;
use PHPUnit\Framework\TestCase;

class BaselineTest extends TestCase {
	private function base(): array {
		return [
			1 => ['title' => 'Maquettes', 'type' => 'task', 'start' => '2026-11-02', 'end' => '2026-11-20'],
			2 => ['title' => 'Validation', 'type' => 'milestone', 'start' => '2026-11-27', 'end' => '2026-11-27'],
			3 => ['title' => 'Intégration', 'type' => 'task', 'start' => '2026-11-30', 'end' => '2026-12-18'],
			4 => ['title' => 'Ancienne tâche', 'type' => 'task', 'start' => '2026-11-02', 'end' => '2026-11-06'],
		];
	}

	public function testDaysAcrossMonthsAndDst(): void {
		$this->assertSame(5, BaselineService::days('2026-10-23', '2026-10-28'));
		$this->assertSame(-3, BaselineService::days('2026-12-04', '2026-12-01'));
		$this->assertNull(BaselineService::days(null, '2026-12-01'));
	}

	public function testLateEarlyNewAndRemovedTasks(): void {
		$current = [
			1 => ['title' => 'Maquettes', 'type' => 'task', 'start' => '2026-11-02', 'end' => '2026-11-25', 'status' => 'done'],
			2 => ['title' => 'Validation', 'type' => 'milestone', 'start' => '2026-12-04', 'end' => '2026-12-04', 'status' => 'todo'],
			3 => ['title' => 'Intégration', 'type' => 'task', 'start' => '2026-11-30', 'end' => '2026-12-16', 'status' => 'todo'],
			5 => ['title' => 'Recette', 'type' => 'task', 'start' => '2026-12-21', 'end' => '2027-01-08', 'status' => 'todo'],
		];
		$r = BaselineService::compare($this->base(), $current);
		$this->assertSame('late', $r['tasks'][1]['state']);
		$this->assertSame(5, $r['tasks'][1]['endDelta']);
		$this->assertSame(0, $r['tasks'][1]['startDelta']);
		$this->assertSame(7, $r['tasks'][2]['endDelta']);
		$this->assertSame('early', $r['tasks'][3]['state']);
		$this->assertSame('new', $r['tasks'][5]['state']);
		$this->assertSame([['taskId' => 4, 'title' => 'Ancienne tâche', 'baselineStart' => '2026-11-02', 'baselineEnd' => '2026-11-06']], $r['removed']);
		$this->assertSame(['late' => 2, 'lateMilestones' => 1, 'added' => 1, 'removed' => 1, 'maxSlip' => 7,
			'baselineEnd' => '2026-12-18', 'currentEnd' => '2027-01-08', 'endSlip' => 21], $r['summary']);
		$this->assertSame('Validation', $r['milestones'][0]['title']);
	}

	public function testCancelledTasksAreIgnored(): void {
		$current = [3 => ['title' => 'Intégration', 'type' => 'task', 'start' => '2026-11-30', 'end' => '2027-02-01', 'status' => 'cancelled']];
		$r = BaselineService::compare([3 => $this->base()[3]], $current);
		$this->assertSame([], $r['tasks']);
		$this->assertNull($r['summary']['currentEnd']);
		$this->assertSame(0, $r['summary']['late']);
	}
}
