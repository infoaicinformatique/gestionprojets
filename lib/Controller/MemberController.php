<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\MemberService;
use OCA\GestionProjets\Service\PrincipalService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class MemberController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private MemberService $members,
		private PrincipalService $principals,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function create(int $id, string $type, string $principal, string $role = 'member'): JSONResponse {
		return $this->handle(fn () => $this->members->add($id, $this->uid(), $type, $principal, $role), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id, int $memberId, string $role): JSONResponse {
		return $this->handle(fn () => $this->members->updateRole($id, $memberId, $this->uid(), $role));
	}

	#[NoAdminRequired]
	public function destroy(int $id, int $memberId): JSONResponse {
		return $this->handle(function () use ($id, $memberId) {
			$this->members->remove($id, $memberId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function transfer(int $id, string $userId): JSONResponse {
		return $this->handle(function () use ($id, $userId) {
			$this->members->transferOwnership($id, $this->uid(), $userId);
			return ['status' => 'ok'];
		});
	}

	/**
	 * Recherche d'utilisateurs / groupes Nextcloud (LDAP inclus).
	 */
	#[NoAdminRequired]
	public function principals(string $search = '', bool $groups = true): JSONResponse {
		return $this->handle(function () use ($search, $groups) {
			$this->uid();
			return $this->principals->search($search, 20, $groups);
		});
	}

	#[NoAdminRequired]
	public function createLabel(int $id, string $name, string $color = '#888888'): JSONResponse {
		return $this->handle(fn () => $this->members->createLabel($id, $this->uid(), $name, $color)->jsonSerialize(), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function updateLabel(int $labelId): JSONResponse {
		return $this->handle(fn () => $this->members->updateLabel($labelId, $this->uid(), $this->input())->jsonSerialize());
	}

	#[NoAdminRequired]
	public function destroyLabel(int $labelId): JSONResponse {
		return $this->handle(function () use ($labelId) {
			$this->members->deleteLabel($labelId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
