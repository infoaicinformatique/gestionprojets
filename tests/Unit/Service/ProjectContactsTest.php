<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Stakeholder;
use OCA\GestionProjets\Db\StakeholderMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCA\GestionProjets\Service\PrincipalService;
use OCA\GestionProjets\Service\ProjectContactsService;
use OCA\GestionProjets\Service\SettingsService;
use OCP\Accounts\IAccountManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sabre\VObject\Reader;

class ProjectContactsTest extends TestCase {
	public function testStakeholderCardWithoutTeamByDefault(): void {
		$s = new Stakeholder();
		$s->setId(4);
		$s->setName('Claire Dupont');
		$s->setEmail('claire.dupont@client.fr');
		$s->setPhone('+33 4 93 00 00 00');
		$s->setOrganization('Imprimerie Dupont');
		$s->setRole('client');
		$stakeholders = $this->createMock(StakeholderMapper::class);
		$stakeholders->method('findBy')->willReturn([$s]);
		$members = $this->createMock(MemberMapper::class);
		$members->expects($this->never())->method('findByProject');
		$settings = $this->createMock(SettingsService::class);
		$settings->method('get')->willReturnMap([['contacts_addressbook_team', false]]);
		$url = $this->createMock(IURLGenerator::class);
		$url->method('linkToRouteAbsolute')->willReturn('https://nc.example/apps/gestionprojets/projects/1');

		$service = new ProjectContactsService($this->createMock(ProjectMapper::class), $members, $stakeholders,
			$this->createMock(PermissionService::class), $this->createMock(PrincipalService::class), $settings,
			$this->createMock(IUserManager::class), $this->createMock(IAccountManager::class), $url, $this->createMock(LoggerInterface::class));
		$project = new Project();
		$project->setId(1);
		$project->setName('Refonte site web');

		$cards = $service->cards($project);
		$this->assertSame(['s-4.vcf'], array_keys($cards));
		$card = Reader::read($cards['s-4.vcf']);
		$this->assertSame('gestionprojets-1-s-4', (string)$card->UID);
		$this->assertSame('Claire Dupont', (string)$card->FN);
		$this->assertSame('Dupont;Claire;;;', (string)$card->N);
		$this->assertSame('claire.dupont@client.fr', (string)$card->EMAIL);
		$this->assertSame('Imprimerie Dupont', (string)$card->ORG);
		$this->assertSame('Client', (string)$card->TITLE);
		$this->assertSame(['Partie prenante', 'Refonte site web'], $card->CATEGORIES->getParts());
	}
}
