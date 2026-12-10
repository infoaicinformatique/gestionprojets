<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Service\ProjectLayoutService;
use PHPUnit\Framework\TestCase;

class ProjectLayoutTest extends TestCase {
	public function testCleanKeepsOrderAndRemovesDuplicates(): void {
		$tree = ProjectLayoutService::clean([
			['type' => 'folder', 'id' => 'f1', 'name' => ' Clients ', 'open' => false, 'projects' => [3, '4', 3, -1]],
			['type' => 'project', 'id' => 4],
			['type' => 'project', 'id' => 7],
			['type' => 'other'],
			'x',
		], true);
		$this->assertSame([
			['type' => 'folder', 'id' => 'f1', 'name' => 'Clients', 'open' => false, 'projects' => [3, 4]],
			['type' => 'project', 'id' => 7],
		], $tree);
	}

	public function testFolderNeedsAName(): void {
		$this->expectException(ValidationException::class);
		ProjectLayoutService::clean([['type' => 'folder', 'id' => 'f1', 'name' => '  ']], true);
	}

	public function testDuplicateFolderIdRejected(): void {
		$this->expectException(ValidationException::class);
		ProjectLayoutService::clean([['type' => 'folder', 'id' => 'f1', 'name' => 'A'], ['type' => 'folder', 'id' => 'f1', 'name' => 'B']], true);
	}

	public function testLenientReadSkipsBadFolders(): void {
		$tree = ProjectLayoutService::clean([['type' => 'folder', 'id' => 'bad id!', 'name' => 'A'], ['type' => 'folder', 'id' => 'ok', 'name' => '']], false);
		$this->assertSame([['type' => 'folder', 'id' => 'ok', 'name' => 'Dossier', 'open' => true, 'projects' => []]], $tree);
	}

	public function testSharedFolderPlaceIsKept(): void {
		$tree = ProjectLayoutService::clean([
			['type' => 'shared', 'id' => 'sAbc', 'open' => false, 'name' => 'ignoré'],
			['type' => 'shared', 'id' => 'sAbc'],
			['type' => 'shared', 'id' => 'bad id'],
			['type' => 'project', 'id' => 2],
		], true);
		$this->assertSame([['type' => 'shared', 'id' => 'sAbc', 'open' => false], ['type' => 'project', 'id' => 2]], $tree);
	}
}
