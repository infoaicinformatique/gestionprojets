<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;

/**
 * Dossiers d'équipe : dossiers de projets communs à tous les utilisateurs, affichés dans la barre latérale avec
 * les projets auxquels chacun a accès. Créés, renommés et remplis par ceux qui peuvent créer des projets ;
 * ranger un projet demande en plus d'en être responsable. Chacun place ces dossiers où il veut dans sa liste
 * (classement personnel), leur contenu et son ordre sont communs.
 */
class SharedFolderService {
	public const MAX_FOLDERS = 200;

	public function __construct(
		private IAppConfig $appConfig,
		private SettingsService $settings,
		private PermissionService $permissions,
		private ISecureRandom $random,
	) {
	}

	/** @return list<array{id: string, name: string, projects: list<int>}> */
	private function load(): array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, 'shared_folders', '');
		$data = $raw !== '' ? json_decode($raw, true) : [];
		$out = [];
		foreach (is_array($data) ? $data : [] as $f) {
			if (is_array($f) && isset($f['id'], $f['name']) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string)$f['id'])) {
				$out[] = ['id' => (string)$f['id'], 'name' => (string)$f['name'], 'projects' => array_values(array_map('intval', (array)($f['projects'] ?? [])))];
			}
		}
		return $out;
	}

	/** @param list<array{id: string, name: string, projects: list<int>}> $folders */
	private function store(array $folders): void {
		$this->appConfig->setValueString(Application::APP_ID, 'shared_folders', json_encode(array_values($folders)));
	}

	public function canManage(string $userId): bool {
		return $this->settings->canCreateProjects($userId);
	}

	private function requireManage(string $userId): void {
		if (!$this->canManage($userId)) {
			throw new ForbiddenException('Vous ne pouvez pas gérer les dossiers d\'équipe');
		}
	}

	/** Dossiers vus par l'utilisateur : seulement les projets auxquels il a accès. */
	public function list(string $userId): array {
		$visible = array_flip($this->permissions->accessibleProjectIds($userId));
		$folders = [];
		foreach ($this->load() as $f) {
			$f['projects'] = array_values(array_filter($f['projects'], static fn ($id) => isset($visible[$id])));
			$folders[] = $f;
		}
		return ['folders' => $folders, 'canManage' => $this->canManage($userId)];
	}

	public function create(string $userId, string $name): array {
		$this->requireManage($userId);
		$folders = $this->load();
		if (count($folders) >= self::MAX_FOLDERS) {
			throw new ValidationException('Trop de dossiers');
		}
		$folders[] = ['id' => 's' . $this->random->generate(10, ISecureRandom::CHAR_ALPHANUMERIC), 'name' => self::name($name), 'projects' => []];
		$this->store($folders);
		return $this->list($userId);
	}

	public function rename(string $userId, string $folderId, string $name): array {
		$this->requireManage($userId);
		$folders = $this->load();
		$folders[$this->index($folders, $folderId)]['name'] = self::name($name);
		$this->store($folders);
		return $this->list($userId);
	}

	public function delete(string $userId, string $folderId): array {
		$this->requireManage($userId);
		$folders = $this->load();
		array_splice($folders, $this->index($folders, $folderId), 1);
		$this->store($folders);
		return $this->list($userId);
	}

	/** Range un projet dans un dossier d'équipe (le retire d'un autre), ou l'en sort si $folderId est null. */
	public function place(string $userId, int $projectId, ?string $folderId): array {
		$this->requireManage($userId);
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$folders = $this->load();
		$target = $folderId !== null ? $this->index($folders, $folderId) : null;
		foreach ($folders as $i => $f) {
			$folders[$i]['projects'] = array_values(array_filter($f['projects'], static fn ($id) => $id !== $projectId));
		}
		if ($target !== null) {
			$folders[$target]['projects'][] = $projectId;
		}
		$this->store($folders);
		return $this->list($userId);
	}

	/** Monte (-1) ou descend (1) un projet dans son dossier d'équipe, parmi les projets visibles de l'utilisateur. */
	public function move(string $userId, int $projectId, int $dir): array {
		$this->requireManage($userId);
		$visible = array_flip($this->permissions->accessibleProjectIds($userId));
		$folders = $this->load();
		foreach ($folders as $i => $f) {
			$idx = array_search($projectId, $f['projects'], true);
			if ($idx === false) {
				continue;
			}
			$list = $f['projects'];
			$step = $dir < 0 ? -1 : 1;
			for ($j = $idx + $step; $j >= 0 && $j < count($list); $j += $step) {
				if (isset($visible[$list[$j]])) {
					array_splice($list, $idx, 1);
					array_splice($list, $j, 0, [$projectId]);
					$folders[$i]['projects'] = $list;
					$this->store($folders);
					break;
				}
			}
			return $this->list($userId);
		}
		throw new NotFoundException('Ce projet n\'est dans aucun dossier d\'équipe');
	}

	/** Projet supprimé : retiré des dossiers. */
	public function forgetProject(int $projectId): void {
		$folders = $this->load();
		$changed = false;
		foreach ($folders as $i => $f) {
			if (in_array($projectId, $f['projects'], true)) {
				$folders[$i]['projects'] = array_values(array_filter($f['projects'], static fn ($id) => $id !== $projectId));
				$changed = true;
			}
		}
		if ($changed) {
			$this->store($folders);
		}
	}

	/** @param list<array{id: string, name: string, projects: list<int>}> $folders */
	private function index(array $folders, string $folderId): int {
		foreach ($folders as $i => $f) {
			if ($f['id'] === $folderId) {
				return $i;
			}
		}
		throw new NotFoundException('Dossier d\'équipe introuvable');
	}

	private static function name(string $name): string {
		$name = trim($name);
		if ($name === '') {
			throw new ValidationException('Donnez un nom au dossier');
		}
		return mb_substr($name, 0, 100);
	}
}
