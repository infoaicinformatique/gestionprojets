<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\SettingsService;
use OCA\GestionProjets\Service\TagService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TagServiceTest extends TestCase {
	private function tag(string $id, string $name, bool $visible): ISystemTag {
		$t = $this->createMock(ISystemTag::class);
		$t->method('getId')->willReturn($id);
		$t->method('getName')->willReturn($name);
		$t->method('isUserVisible')->willReturn($visible);
		return $t;
	}

	public function testRecognizeMarkerAndVisibleTags(): void {
		$mapper = $this->createMock(ISystemTagObjectMapper::class);
		$mapper->method('getTagIdsForObjects')->willReturn([
			'10' => ['1', '2', '9'],
			'11' => ['3'],
			'12' => [],
		]);
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('getTagsByIds')->willReturn([
			'1' => $this->tag('1', 'Screenshot', true),
			'2' => $this->tag('2', 'Document', true),
			'3' => $this->tag('3', 'Privé', false),
			'9' => $this->tag('9', 'Tagged by recognize v3.0.0', false),
		]);
		$service = new TagService($manager, $mapper, $this->createMock(IAppManager::class), $this->createMock(IAppConfig::class),
			$this->createMock(SettingsService::class), $this->createMock(LoggerInterface::class));

		$result = $service->forFiles([10, 11, 12, 0]);

		// Étiquettes visibles triées ; le marqueur de Recognize indique « analysé » sans apparaître
		$this->assertSame(['tags' => ['Document', 'Screenshot'], 'analysed' => true], $result[10]);
		// Une étiquette invisible n'est pas montrée
		$this->assertSame(['tags' => [], 'analysed' => false], $result[11]);
		$this->assertSame(['tags' => [], 'analysed' => false], $result[12]);
	}

	public function testNoFiles(): void {
		$mapper = $this->createMock(ISystemTagObjectMapper::class);
		$mapper->expects($this->never())->method('getTagIdsForObjects');
		$service = new TagService($this->createMock(ISystemTagManager::class), $mapper, $this->createMock(IAppManager::class),
			$this->createMock(IAppConfig::class), $this->createMock(SettingsService::class), $this->createMock(LoggerInterface::class));
		$this->assertSame([], $service->forFiles([0]));
	}
}
