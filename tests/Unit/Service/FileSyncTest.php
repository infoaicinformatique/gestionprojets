<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\FileSyncService;
use OCA\GestionProjets\Service\PhotosService;
use PHPUnit\Framework\TestCase;

class FileSyncTest extends TestCase {
	public function testIgnoredFiles(): void {
		foreach (['.~lock.devis.odt#', '~$rapport.docx', 'video.mp4.part', 'tmp.crdownload', '.DS_Store', 'notes.swp'] as $name) {
			$this->assertTrue(FileSyncService::isIgnored($name), $name);
		}
		foreach (['devis.odt', 'photo chantier.jpg', 'Compte rendu.md', 'partenaires.pdf'] as $name) {
			$this->assertFalse(FileSyncService::isIgnored($name), $name);
		}
	}

	public function testTaskFolderName(): void {
		$this->assertSame(12, FileSyncService::taskIdFromFolderName('#12 Maquettes'));
		$this->assertNull(FileSyncService::taskIdFromFolderName('#12'));
		$this->assertNull(FileSyncService::taskIdFromFolderName('E-mails'));
		$this->assertNull(FileSyncService::taskIdFromFolderName('Lot #12 suite'));
	}

	public function testMediaForAlbum(): void {
		$this->assertTrue(PhotosService::isMedia('image/jpeg'));
		$this->assertTrue(PhotosService::isMedia('video/mp4'));
		$this->assertFalse(PhotosService::isMedia('application/pdf'));
	}
}
