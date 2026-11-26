<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Label;
use OCA\GestionProjets\Db\LabelMapper;
use OCA\GestionProjets\Db\Member;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskLabelMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Membres (utilisateurs et groupes) et étiquettes d'un projet.
 */
class MemberService {
	public function __construct(
		private MemberMapper $memberMapper,
		private ProjectMapper $projectMapper,
		private LabelMapper $labelMapper,
		private TaskLabelMapper $taskLabelMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private FolderService $folders,
		private EventService $events,
		private NotificationService $notifications,
		private ITimeFactory $time,
		private MatrixService $matrix,
		private MattermostService $mattermost,
		private RocketChatService $rocketchat,
		private PhotosService $photos,
	) {
	}

	public function add(int $projectId, string $userId, string $type, string $principal, string $role): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		if (!in_array($type, ['user', 'group'], true)) {
			throw new ValidationException('Type de membre invalide');
		}
		if (!isset(PermissionService::RANK[$role])) {
			throw new ValidationException('Rôle invalide');
		}
		if ($type === 'user' && !$this->principals->userExists($principal)) {
			throw new ValidationException('Utilisateur inconnu');
		}
		if ($type === 'group' && !$this->principals->groupExists($principal)) {
			throw new ValidationException('Groupe inconnu');
		}
		foreach ($this->memberMapper->findByProject($projectId) as $existing) {
			if ($existing->getType() === $type && $existing->getPrincipal() === $principal) {
				throw new ValidationException('Ce membre fait déjà partie du projet');
			}
		}
		$member = new Member();
		$member->setProjectId($projectId);
		$member->setType($type);
		$member->setPrincipal($principal);
		$member->setRole($role);
		$member->setCreatedAt($this->time->getTime());
		$member->setShareId($this->folders->shareWithMember($project, $member));
		$member = $this->memberMapper->insert($member);
		$this->permissions->clearCache();

		$data = $this->principals->serializeMember($member);
		$this->events->log($project, null, $userId, 'member_added', [
			'memberType' => $type, 'principal' => $principal, 'memberName' => $data['displayName'], 'role' => $role,
		]);
		$recipients = $type === 'user' ? [$principal] : $this->principals->expandMembers([$member]);
		$this->notifications->notify($recipients, 'member_added', $project, null, $userId, ['role' => $role]);
		$this->matrix->syncMembers($project, $recipients);
		$this->mattermost->syncMembers($project, $recipients);
		$this->rocketchat->syncMembers($project, $recipients);
		$this->photos->syncCollaborators($project);
		return $data;
	}

	public function updateRole(int $projectId, int $memberId, string $userId, string $role): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$member = $this->getMember($projectId, $memberId);
		if (!isset(PermissionService::RANK[$role])) {
			throw new ValidationException('Rôle invalide');
		}
		if ($member->getType() === 'user' && $member->getPrincipal() === $project->getOwnerId() && $role !== PermissionService::ROLE_MANAGER) {
			throw new ForbiddenException('Le propriétaire reste gestionnaire du projet');
		}
		$member->setRole($role);
		$member = $this->memberMapper->update($member);
		$this->folders->updateSharePermissions($member);
		$this->permissions->clearCache();
		$data = $this->principals->serializeMember($member);
		$this->events->log($project, null, $userId, 'member_role', ['memberName' => $data['displayName'], 'role' => $role]);
		return $data;
	}

	public function remove(int $projectId, int $memberId, string $userId): void {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$member = $this->getMember($projectId, $memberId);
		if ($member->getType() === 'user' && $member->getPrincipal() === $project->getOwnerId()) {
			throw new ForbiddenException('Le propriétaire ne peut pas être retiré du projet');
		}
		$this->folders->unshare($member);
		$this->memberMapper->delete($member);
		$this->permissions->clearCache();
		$this->photos->syncCollaborators($project);
		$this->events->log($project, null, $userId, 'member_removed', [
			'memberName' => $this->principals->serializeMember($member)['displayName'],
		]);
	}

	/**
	 * Transfert de propriété vers un autre utilisateur membre.
	 */
	public function transferOwnership(int $projectId, string $userId, string $newOwner): void {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		if ($project->getOwnerId() !== $userId) {
			throw new ForbiddenException('Seul le propriétaire peut transférer le projet');
		}
		$found = null;
		foreach ($this->memberMapper->findByProject($projectId) as $m) {
			if ($m->getType() === 'user' && $m->getPrincipal() === $newOwner) {
				$found = $m;
			}
		}
		if ($found === null) {
			throw new ValidationException('Le nouveau propriétaire doit être membre du projet');
		}
		$found->setRole(PermissionService::ROLE_MANAGER);
		$this->memberMapper->update($found);
		$project->setOwnerId($newOwner);
		$this->projectMapper->update($project);
		$this->permissions->clearCache();
		$this->events->log($project, null, $userId, 'owner_changed', ['owner' => $newOwner,
			'ownerName' => $this->principals->getUserDisplayName($newOwner)]);
	}

	private function getMember(int $projectId, int $memberId): Member {
		try {
			$member = $this->memberMapper->find($memberId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Membre introuvable');
		}
		if ((int)$member->getProjectId() !== $projectId) {
			throw new NotFoundException('Membre introuvable');
		}
		return $member;
	}

	// --- Étiquettes ---------------------------------------------------------

	public function createLabel(int $projectId, string $userId, string $name, string $color): Label {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$name = trim($name);
		if ($name === '') {
			throw new ValidationException('Nom d\'étiquette obligatoire');
		}
		$label = new Label();
		$label->setProjectId($projectId);
		$label->setName(mb_substr($name, 0, 100));
		$label->setColor(preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#888888');
		return $this->labelMapper->insert($label);
	}

	public function updateLabel(int $labelId, string $userId, array $input): Label {
		$label = $this->getLabel($labelId);
		$this->permissions->requireRole((int)$label->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if (isset($input['name']) && trim((string)$input['name']) !== '') {
			$label->setName(mb_substr(trim((string)$input['name']), 0, 100));
		}
		if (isset($input['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$input['color'])) {
			$label->setColor((string)$input['color']);
		}
		return $this->labelMapper->update($label);
	}

	public function deleteLabel(int $labelId, string $userId): void {
		$label = $this->getLabel($labelId);
		$this->permissions->requireRole((int)$label->getProjectId(), $userId, PermissionService::ROLE_MANAGER);
		$this->taskLabelMapper->deleteBy('label_id', (int)$label->getId());
		$this->labelMapper->delete($label);
	}

	private function getLabel(int $labelId): Label {
		try {
			return $this->labelMapper->find($labelId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Étiquette introuvable');
		}
	}
}
