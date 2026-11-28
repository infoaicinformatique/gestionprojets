<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Service\ChatAccountService;
use OCA\GestionProjets\Service\MatrixService;
use OCA\GestionProjets\Service\PrincipalService;
use OCA\GestionProjets\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MatrixServiceTest extends TestCase {
	private function service(array $settings, bool $riotchat = false, array $linked = []): MatrixService {
		$s = $this->createMock(SettingsService::class);
		$s->method('get')->willReturnCallback(static fn ($k) => $settings[$k] ?? null);
		$s->method('getMatrixToken')->willReturn($settings['token'] ?? '');
		$principals = $this->createMock(PrincipalService::class);
		$principals->method('getUserDisplayName')->willReturnCallback(static fn ($u) => ucfirst((string)$u));
		$url = $this->createMock(IURLGenerator::class);
		$url->method('linkToRouteAbsolute')->willReturnCallback(static fn ($r, $p = []) => 'https://cloud/' . $r . '/' . implode('/', $p));
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn($riotchat);
		$apps->method('isEnabledForUser')->willReturn($riotchat);
		$accounts = $this->createMock(ChatAccountService::class);
		$accounts->method('externalFor')->willReturnCallback(static fn ($uid, $service) => $linked[$uid] ?? null);
		return new MatrixService($this->createMock(IClientService::class), $s, $this->createMock(ProjectMapper::class),
			$this->createMock(MemberMapper::class), $principals, $url, $apps, $this->createMock(LoggerInterface::class), $accounts, $this->createMock(\OCP\IUserManager::class));
	}

	private function project(?string $room = '!r:ex.fr'): Project {
		$p = new Project();
		$p->setId(5);
		$p->setName('Site <web>');
		$p->setMatrixRoomId($room);
		return $p;
	}

	public function testLinkedAccountWinsOverTemplate(): void {
		$m = $this->service(['matrix_user_template' => '@{uid}:exemple.fr'], false, ['bob' => '@robert.martin:matrix.exemple.fr']);
		$this->assertSame('@robert.martin:matrix.exemple.fr', $m->matrixUserId('bob'));
		$this->assertSame('@alice:exemple.fr', $m->matrixUserId('alice'));
	}

	public function testMatrixUserId(): void {
		$m = $this->service(['matrix_user_template' => '@{uid}:exemple.fr']);
		$this->assertSame('@jean.dupont:exemple.fr', $m->matrixUserId('Jean.Dupont'));
		$this->assertSame('@a_b:exemple.fr', $m->matrixUserId('a b'));
	}

	public function testIsConfigured(): void {
		$this->assertFalse($this->service(['matrix_enabled' => true, 'matrix_homeserver' => 'https://m', 'token' => ''])->isConfigured());
		$this->assertTrue($this->service(['matrix_enabled' => true, 'matrix_homeserver' => 'https://m', 'token' => 't'])->isConfigured());
	}

	public function testFormatEscapesHtml(): void {
		$task = new Task();
		$task->setId(9);
		$task->setTitle('Maquettes <b>');
		$msg = $this->service([])->format($this->project(), $task, 'alice', 'task_status', ['to' => 'done']);
		$this->assertSame('✅ Alice a passé « Maquettes <b> » à « Terminée »', $msg['text']);
		$this->assertStringContainsString('Maquettes &lt;b&gt;</a>', $msg['html']);
		$this->assertNull($this->service([])->format($this->project(), $task, 'alice', 'unknown_action', []));
	}

	public function testRoomUrl(): void {
		$this->assertNull($this->service([])->roomUrl($this->project(null), 'alice'));
		$this->assertSame('https://matrix.to/#/%21r%3Aex.fr', $this->service(['matrix_element_url' => ''])->roomUrl($this->project(), 'alice'));
		$this->assertSame('https://element.ex.fr/#/room/!r:ex.fr', $this->service(['matrix_element_url' => 'https://element.ex.fr/'])->roomUrl($this->project(), 'alice'));
		$this->assertSame('https://cloud/riotchat.app.index/#/room/!r:ex.fr', $this->service([], true)->roomUrl($this->project(), 'alice'));
	}
}
