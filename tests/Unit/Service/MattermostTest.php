<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Service\MattermostService;
use OCA\GestionProjets\Service\TalkCommandService;
use PHPUnit\Framework\TestCase;

class MattermostTest extends TestCase {
	public function testChannelNameIsAsciiSlugWithProjectId(): void {
		$this->assertSame('projet-12-refonte-du-site-web-ete-2027', MattermostService::channelName(12, 'Refonte du site web — été 2027'));
		$this->assertSame('projet-3', MattermostService::channelName(3, '— !? —'));
		$name = MattermostService::channelName(7, str_repeat('Très long nom de projet ', 10));
		$this->assertLessThanOrEqual(64, strlen($name));
		$this->assertMatchesRegularExpression('/^[a-z0-9-]+[a-z0-9]$/', $name);
	}

	public function testChannelReferences(): void {
		$this->assertSame(['team' => 'palmbeach', 'name' => 'projet-1-refonte', 'id' => null],
			MattermostService::parseChannelRef('https://chat.exemple.fr/palmbeach/channels/projet-1-refonte'));
		$this->assertSame(['team' => 'palmbeach', 'name' => 'town-square', 'id' => null],
			MattermostService::parseChannelRef('palmbeach/town-square'));
		$this->assertSame(['team' => null, 'name' => 'chantier', 'id' => null], MattermostService::parseChannelRef('~chantier'));
		$this->assertSame(['team' => null, 'name' => null, 'id' => 'abcdefghijklmnopqrstuvwxyz'],
			MattermostService::parseChannelRef('abcdefghijklmnopqrstuvwxyz'));
	}

	public function testInvalidChannelReference(): void {
		$this->expectException(ValidationException::class);
		MattermostService::parseChannelRef('Mon Canal !');
	}

	public function testEventHtmlBecomesMarkdown(): void {
		$html = '🔄 Alice a passé <a href="https://cloud/apps/gestionprojets/projects/1/tasks/5?a=1&amp;b=2">Maquettes &amp; logo</a> à <b>Terminée</b>';
		$this->assertSame('🔄 Alice a passé [Maquettes & logo](https://cloud/apps/gestionprojets/projects/1/tasks/5?a=1&b=2) à **Terminée**',
			MattermostService::htmlToMarkdown($html));
		$quote = '💬 Bob a commenté <a href="u">T</a> :<blockquote>Ligne 1<br />Ligne 2</blockquote>';
		$this->assertSame("💬 Bob a commenté [T](u) :\n> Ligne 1\n> Ligne 2", MattermostService::htmlToMarkdown($quote));
	}

	public function testHelpUsesSlashCommand(): void {
		$help = TalkCommandService::help('/projet ');
		$this->assertStringContainsString('`/projet statut`', $help);
		$this->assertStringNotContainsString('`!', $help);
	}
}
