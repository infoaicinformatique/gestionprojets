<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\IConfig;

/**
 * Classement personnel des projets dans la barre latérale : dossiers et ordre des projets et des dossiers.
 *
 * Arbre enregistré par utilisateur : liste ordonnée d'éléments, soit un projet {type: project, id},
 * soit un dossier {type: folder, id, name, open, projects: [id…]} (un seul niveau de dossiers),
 * soit la place d'un dossier d'équipe {type: shared, id, open} (voir SharedFolderService).
 * Les projets absents de l'arbre (nouveaux projets) s'affichent à la suite.
 */
class ProjectLayoutService {
	public const MAX_FOLDERS = 100;
	public const MAX_ITEMS = 2000;

	public function __construct(
		private IConfig $config,
	) {
	}

	public function get(string $userId): array {
		$raw = $this->config->getUserValue($userId, Application::APP_ID, 'project_layout', '');
		$data = $raw !== '' ? json_decode($raw, true) : null;
		return ['items' => is_array($data) ? self::clean($data, false) : []];
	}

	public function save(string $userId, array $items): array {
		$clean = self::clean($items, true);
		$this->config->setUserValue($userId, Application::APP_ID, 'project_layout', json_encode($clean));
		return ['items' => $clean];
	}

	/**
	 * Valide l'arbre : identifiants, noms, doublons (un projet n'apparaît qu'une fois).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function clean(array $items, bool $strict): array {
		$out = [];
		$seen = [];
		$folderIds = [];
		$count = 0;
		$take = static function ($id) use (&$seen, &$count): ?int {
			$id = (int)$id;
			if ($id <= 0 || isset($seen[$id]) || ++$count > self::MAX_ITEMS) {
				return null;
			}
			$seen[$id] = true;
			return $id;
		};
		foreach (array_values($items) as $item) {
			if (!is_array($item)) {
				continue;
			}
			if (($item['type'] ?? '') === 'project') {
				$id = $take($item['id'] ?? 0);
				if ($id !== null) {
					$out[] = ['type' => 'project', 'id' => $id];
				}
			} elseif (($item['type'] ?? '') === 'shared') {
				// Dossier d'équipe : seule sa place et son état (ouvert / replié) sont personnels
				$fid = (string)($item['id'] ?? '');
				if (preg_match('/^[A-Za-z0-9_-]{1,40}$/', $fid) && !isset($folderIds['shared:' . $fid])) {
					$folderIds['shared:' . $fid] = true;
					$out[] = ['type' => 'shared', 'id' => $fid, 'open' => (bool)($item['open'] ?? true)];
				}
			} elseif (($item['type'] ?? '') === 'folder') {
				$fid = (string)($item['id'] ?? '');
				$name = trim((string)($item['name'] ?? ''));
				if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $fid) || isset($folderIds[$fid])) {
					if ($strict) {
						throw new ValidationException('Dossier invalide');
					}
					continue;
				}
				if ($name === '') {
					if ($strict) {
						throw new ValidationException('Donnez un nom au dossier');
					}
					$name = 'Dossier';
				}
				if (count($folderIds) >= self::MAX_FOLDERS) {
					throw new ValidationException('Trop de dossiers');
				}
				$folderIds[$fid] = true;
				$projects = [];
				foreach ((array)($item['projects'] ?? []) as $pid) {
					$id = $take($pid);
					if ($id !== null) {
						$projects[] = $id;
					}
				}
				$out[] = ['type' => 'folder', 'id' => $fid, 'name' => mb_substr($name, 0, 100), 'open' => (bool)($item['open'] ?? true), 'projects' => $projects];
			}
		}
		return $out;
	}
}
