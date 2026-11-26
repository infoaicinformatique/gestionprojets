<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Service\ApprovalService;
use PHPUnit\Framework\TestCase;

class ApprovalTest extends TestCase {
	private function task(?string $approver, ?string $approval = null, string $status = 'review'): Task {
		$t = new Task();
		$t->setApprover($approver);
		$t->setApprovalStatus($approval);
		$t->setStatus($status);
		return $t;
	}

	public function testMemberCannotCloseATaskAwaitingApproval(): void {
		$this->expectException(ForbiddenException::class);
		ApprovalService::guard($this->task('bob', 'pending'), 'alice', ['status' => 'done']);
	}

	public function testProgressAt100CountsAsClosing(): void {
		$this->expectException(ForbiddenException::class);
		ApprovalService::guard($this->task('bob', null, 'in_progress'), 'alice', ['progress' => 100]);
	}

	public function testAllowedCases(): void {
		ApprovalService::guard($this->task(null), 'alice', ['status' => 'done']);
		ApprovalService::guard($this->task('bob', 'pending'), 'bob', ['status' => 'done']);
		ApprovalService::guard($this->task('bob', 'approved'), 'alice', ['status' => 'done']);
		ApprovalService::guard($this->task('bob', 'pending'), 'alice', ['status' => 'in_progress', 'title' => 'x']);
		$this->addToAssertionCount(4);
	}
}
