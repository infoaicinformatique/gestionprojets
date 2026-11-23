<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Member;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Accès aux utilisateurs et groupes Nextcloud (tous backends : base locale, LDAP/AD, SAML…).
 */
class PrincipalService {
	/** @var array<string, string> */
	private array $nameCache = [];

	public function __construct(
		private IUserManager $userManager,
		private IGroupManager $groupManager,
		private IUserSession $userSession,
	) {
	}

	public function getUserDisplayName(?string $userId): string {
		if ($userId === null || $userId === '') {
			return '';
		}
		if (!isset($this->nameCache[$userId])) {
			$this->nameCache[$userId] = $this->userManager->getDisplayName($userId) ?? $userId;
		}
		return $this->nameCache[$userId];
	}

	public function getGroupDisplayName(string $groupId): string {
		$group = $this->groupManager->get($groupId);
		return $group ? $group->getDisplayName() : $groupId;
	}

	public function getUser(string $userId): ?\OCP\IUser {
		return $this->userManager->get($userId);
	}

	public function userExists(string $userId): bool {
		return $this->userManager->userExists($userId);
	}

	public function groupExists(string $groupId): bool {
		return $this->groupManager->groupExists($groupId);
	}

	/**
	 * Recherche d'utilisateurs et de groupes (respecte les backends configurés).
	 *
	 * @return list<array{type: string, id: string, displayName: string, subline: string}>
	 */
	public function search(string $term, int $limit = 15, bool $includeGroups = true): array {
		$term = trim($term);
		$result = [];
		$seen = [];
		foreach ($this->userManager->searchDisplayName($term, $limit) as $user) {
			if (!$user->isEnabled()) {
				continue;
			}
			$seen[$user->getUID()] = true;
			$result[] = [
				'type' => 'user',
				'id' => $user->getUID(),
				'displayName' => $user->getDisplayName(),
				'subline' => (string)($user->getEMailAddress() ?? $user->getUID()),
			];
		}
		if ($includeGroups) {
			foreach ($this->groupManager->search($term, $limit) as $group) {
				$result[] = [
					'type' => 'group',
					'id' => $group->getGID(),
					'displayName' => $group->getDisplayName(),
					'subline' => 'Groupe',
				];
			}
		}
		return $result;
	}

	/**
	 * Liste des identifiants utilisateurs correspondant à une liste d'adhésions.
	 *
	 * @param Member[] $members
	 * @return string[]
	 */
	public function expandMembers(array $members): array {
		$users = [];
		foreach ($members as $m) {
			if ($m->getType() === 'user') {
				$users[(string)$m->getPrincipal()] = true;
			} elseif ($m->getType() === 'group') {
				$group = $this->groupManager->get((string)$m->getPrincipal());
				if ($group === null) {
					continue;
				}
				foreach ($group->getUsers() as $u) {
					$users[$u->getUID()] = true;
				}
			}
		}
		return array_map('strval', array_keys($users));
	}

	public function currentUserId(): ?string {
		return $this->userSession->getUser()?->getUID();
	}

	public function serializeMember(Member $m): array {
		$data = $m->jsonSerialize();
		$data['displayName'] = $m->getType() === 'group'
			? $this->getGroupDisplayName((string)$m->getPrincipal())
			: $this->getUserDisplayName((string)$m->getPrincipal());
		return $data;
	}
}
