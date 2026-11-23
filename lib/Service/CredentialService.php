<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Credential;
use OCA\GestionProjets\Db\CredentialMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Accès du projet (intégration Passwords).
 *
 * Le mot de passe est créé et partagé avec l'équipe dans l'application Passwords, depuis le navigateur et
 * avec la session de l'utilisateur : le serveur de Gestion de projets ne voit jamais le secret. Il ne garde que
 * l'identifiant du mot de passe chez son propriétaire, le libellé, l'adresse et l'identifiant du partage
 * Passwords de chaque destinataire, pour que chacun retrouve sa copie du mot de passe.
 */
class CredentialService {
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	public function __construct(
		private CredentialMapper $mapper,
		private MemberMapper $memberMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private EventService $events,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function list(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$isManager = $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER);
		return array_values(array_map(fn (Credential $c) => $this->serialize($c, $userId, $isManager),
			$this->mapper->findBy('project_id', $projectId, 'label')));
	}

	/**
	 * @param array<string, string> $shares identifiant de partage Passwords par utilisateur
	 */
	public function create(int $projectId, string $userId, string $passwordId, string $label, ?string $url, array $shares): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		if (!preg_match(self::UUID, $passwordId)) {
			throw new ValidationException('Identifiant de mot de passe invalide');
		}
		$label = trim($label);
		if ($label === '') {
			throw new ValidationException('Le libellé est obligatoire');
		}
		$c = new Credential();
		$c->setProjectId($projectId);
		$c->setOwnerId($userId);
		$c->setPasswordId($passwordId);
		$c->setLabel(mb_substr($label, 0, 255));
		$c->setUrl($this->cleanUrl($url));
		$c->setShares(json_encode($this->cleanShares($projectId, $userId, $shares)));
		$c->setCreatedAt($this->time->getTime());
		$c = $this->mapper->insert($c);
		$this->events->log($project, null, $userId, 'credential_added', ['label' => $c->getLabel()], false);
		return $this->serialize($c, $userId, $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER));
	}

	/**
	 * Ajoute les partages créés pour de nouveaux membres (propriétaire de l'accès uniquement).
	 *
	 * @param array<string, string> $shares
	 */
	public function addShares(int $id, string $userId, array $shares): array {
		$c = $this->find($id);
		$project = $this->permissions->requireRole((int)$c->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if ($c->getOwnerId() !== $userId) {
			throw new ForbiddenException('Seul le propriétaire du mot de passe peut le partager');
		}
		$c->setShares(json_encode($this->cleanShares((int)$c->getProjectId(), $userId, $shares) + $c->getShareMap()));
		$this->mapper->update($c);
		return $this->serialize($c, $userId, $this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER));
	}

	public function delete(int $id, string $userId): void {
		$c = $this->find($id);
		$project = $this->permissions->requireRole((int)$c->getProjectId(), $userId);
		if ($c->getOwnerId() !== $userId && !$this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER)) {
			throw new ForbiddenException('Seuls le propriétaire et les gestionnaires peuvent retirer un accès');
		}
		$this->mapper->delete($c);
	}

	private function find(int $id): Credential {
		try {
			/** @var Credential */
			return $this->mapper->find($id);
		} catch (\Throwable $e) {
			throw new ValidationException('Accès introuvable');
		}
	}

	private function cleanUrl(?string $url): ?string {
		$url = trim((string)$url);
		if ($url === '') {
			return null;
		}
		if (!preg_match('#^https?://#i', $url)) {
			$url = 'https://' . $url;
		}
		return filter_var($url, FILTER_VALIDATE_URL) ? mb_substr($url, 0, 2048) : null;
	}

	/**
	 * Ne garde que les partages destinés à des personnes de l'équipe.
	 *
	 * @param array<string, string> $shares
	 * @return array<string, string>
	 */
	private function cleanShares(int $projectId, string $owner, array $shares): array {
		$team = array_flip($this->principals->expandMembers($this->memberMapper->findByProject($projectId)));
		$clean = [];
		foreach ($shares as $uid => $shareId) {
			$uid = (string)$uid;
			if ($uid !== $owner && isset($team[$uid]) && is_string($shareId) && preg_match(self::UUID, $shareId)) {
				$clean[$uid] = $shareId;
			}
		}
		return $clean;
	}

	private function serialize(Credential $c, string $userId, bool $isManager): array {
		$data = $c->jsonSerialize();
		$data['ownerDisplayName'] = $this->principals->getUserDisplayName((string)$c->getOwnerId());
		$data['isOwner'] = $c->getOwnerId() === $userId;
		$data['myShareId'] = $c->getShareMap()[$userId] ?? null;
		$data['canDelete'] = $data['isOwner'] || $isManager;
		return $data;
	}
}
