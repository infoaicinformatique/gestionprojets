<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Résolution des rôles d'un utilisateur sur un projet.
 *
 * Rôles : manager (gestion complète), member (édition des tâches), viewer (lecture seule).
 * Les adhésions peuvent être directes ou via un groupe Nextcloud (y compris LDAP/AD).
 */
class PermissionService {
	public const ROLE_MANAGER = 'manager';
	public const ROLE_MEMBER = 'member';
	public const ROLE_VIEWER = 'viewer';

	public const RANK = [
		self::ROLE_VIEWER => 1,
		self::ROLE_MEMBER => 2,
		self::ROLE_MANAGER => 3,
	];

	/** @var array<string, string[]> */
	private array $groupCache = [];
	/** @var array<string, array<int, string>> */
	private array $roleCache = [];

	public function __construct(
		private ProjectMapper $projectMapper,
		private MemberMapper $memberMapper,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
	) {
	}

	/**
	 * @return string[]
	 */
	public function getUserGroupIds(string $userId): array {
		if (!isset($this->groupCache[$userId])) {
			$user = $this->userManager->get($userId);
			$this->groupCache[$userId] = $user ? $this->groupManager->getUserGroupIds($user) : [];
		}
		return $this->groupCache[$userId];
	}

	/**
	 * Rôles effectifs de l'utilisateur, indexés par identifiant de projet.
	 *
	 * @return array<int, string>
	 */
	public function getRoles(string $userId): array {
		if (isset($this->roleCache[$userId])) {
			return $this->roleCache[$userId];
		}
		$roles = [];
		foreach ($this->memberMapper->findForPrincipals($userId, $this->getUserGroupIds($userId)) as $m) {
			$pid = (int)$m->getProjectId();
			$role = (string)$m->getRole();
			if (!isset($roles[$pid]) || (self::RANK[$role] ?? 0) > (self::RANK[$roles[$pid]] ?? 0)) {
				$roles[$pid] = $role;
			}
		}
		return $this->roleCache[$userId] = $roles;
	}

	public function clearCache(): void {
		$this->roleCache = [];
		$this->groupCache = [];
	}

	public function getRole(Project $project, string $userId): ?string {
		if ($project->getOwnerId() === $userId) {
			return self::ROLE_MANAGER;
		}
		return $this->getRoles($userId)[(int)$project->getId()] ?? null;
	}

	/**
	 * @return int[]
	 */
	public function accessibleProjectIds(string $userId): array {
		return array_keys($this->getRoles($userId));
	}

	/**
	 * Vérifie l'accès et renvoie le projet.
	 *
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 */
	public function requireRole(int $projectId, string $userId, string $minRole = self::ROLE_VIEWER): Project {
		try {
			$project = $this->projectMapper->find($projectId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Projet introuvable');
		}
		$role = $this->getRole($project, $userId);
		if ($role === null) {
			// Ne pas divulguer l'existence du projet
			throw new NotFoundException('Projet introuvable');
		}
		if (self::RANK[$role] < self::RANK[$minRole]) {
			if ($minRole === self::ROLE_MEMBER && $project->getArchived()) {
				throw new ForbiddenException('Ce projet est archivé');
			}
			throw new ForbiddenException('Droits insuffisants sur ce projet');
		}
		if ($minRole !== self::ROLE_VIEWER && $minRole !== self::ROLE_MANAGER && $project->getArchived()) {
			throw new ForbiddenException('Ce projet est archivé (lecture seule)');
		}
		return $project;
	}

	public function can(Project $project, string $userId, string $minRole): bool {
		$role = $this->getRole($project, $userId);
		return $role !== null && self::RANK[$role] >= self::RANK[$minRole];
	}
}
