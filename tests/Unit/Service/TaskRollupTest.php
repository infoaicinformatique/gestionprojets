<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\TaskService;
use PHPUnit\Framework\TestCase;

class TaskRollupTest extends TestCase {
	public function testRollupStatus(): void {
		$this->assertNull(TaskService::rollupStatus([]));
		$this->assertSame('todo', TaskService::rollupStatus(['todo', 'todo']));
		$this->assertSame('done', TaskService::rollupStatus(['done', 'done', 'cancelled']));
		$this->assertSame('in_progress', TaskService::rollupStatus(['todo', 'done']));
		$this->assertSame('in_progress', TaskService::rollupStatus(['todo', 'in_progress']));
		$this->assertSame('blocked', TaskService::rollupStatus(['todo', 'blocked']));
		$this->assertSame('review', TaskService::rollupStatus(['review', 'done']));
		$this->assertSame('cancelled', TaskService::rollupStatus(['cancelled']));
	}
}
