<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Service\RocketChatService;
use PHPUnit\Framework\TestCase;

class RocketChatTest extends TestCase {
	public function testRoomReferences(): void {
		$this->assertSame(['name' => 'projet-1-refonte', 'private' => true],
			RocketChatService::parseRoomRef('https://chat.exemple.fr/group/projet-1-refonte'));
		$this->assertSame(['name' => 'general', 'private' => false],
			RocketChatService::parseRoomRef('https://chat.exemple.fr/channel/general?msg=abc'));
		$this->assertSame(['name' => 'chantier-nord', 'private' => null], RocketChatService::parseRoomRef('#chantier-nord'));
		$this->assertSame(['name' => 'equipe.tech', 'private' => null], RocketChatService::parseRoomRef('equipe.tech'));
	}

	public function testInvalidRoomReference(): void {
		$this->expectException(ValidationException::class);
		RocketChatService::parseRoomRef('mon salon');
	}

	public function testBoldUsesSingleStars(): void {
		$this->assertSame("☀️ *Point du jour — Projet*\n• `#12` *Maquettes* [ouvrir](https://cloud/x)",
			RocketChatService::markdown("☀️ **Point du jour — Projet**\n• `#12` **Maquettes** [ouvrir](https://cloud/x)"));
	}

	public function testRoomNameMatchesMattermostConvention(): void {
		$this->assertSame('projet-4-chantier-nord', RocketChatService::roomName(4, 'Chantier Nord'));
	}
}
