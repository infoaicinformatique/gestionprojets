<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Paramètres d'administration de l'application.
 */
class SettingsService {
	public const DEFAULTS = [
		'creator_groups' => [],
		'folder_root' => 'Projets',
		'create_folder' => true,
		'share_folder' => true,
		'enable_talk' => true,
		'currency' => 'EUR',
		'hours_per_day' => 7.0,
		'working_days' => [1, 2, 3, 4, 5],
		'reminder_days' => 1,
	];

	public function __construct(
		private IAppConfig $appConfig,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
	) {
	}

	public function getAll(): array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, 'settings', '');
		$data = $raw !== '' ? json_decode($raw, true) : [];
		if (!is_array($data)) {
			$data = [];
		}
		return array_merge(self::DEFAULTS, array_intersect_key($data, self::DEFAULTS));
	}

	public function get(string $key): mixed {
		return $this->getAll()[$key] ?? null;
	}

	public function update(array $values): array {
		$current = $this->getAll();
		foreach (self::DEFAULTS as $key => $default) {
			if (!array_key_exists($key, $values)) {
				continue;
			}
			$v = $values[$key];
			$current[$key] = match (true) {
				is_bool($default) => (bool)$v,
				is_float($default) => max(0.5, min(24.0, (float)$v)),
				is_int($default) => max(0, (int)$v),
				is_array($default) => array_values(array_filter((array)$v, static fn ($x) => $x !== '' && $x !== null)),
				default => trim((string)$v) !== '' ? trim((string)$v) : $default,
			};
		}
		$current['working_days'] = array_values(array_unique(array_map('intval', array_filter(
			$current['working_days'], static fn ($d) => (int)$d >= 0 && (int)$d <= 6
		))));
		$current['folder_root'] = trim(str_replace(['..', '\\'], '', (string)$current['folder_root']), '/') ?: 'Projets';
		$this->appConfig->setValueString(Application::APP_ID, 'settings', json_encode($current));
		return $current;
	}

	public function canCreateProjects(string $userId): bool {
		$groups = $this->get('creator_groups');
		if (!is_array($groups) || $groups === [] || $this->groupManager->isAdmin($userId)) {
			return true;
		}
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return false;
		}
		$userGroups = $this->groupManager->getUserGroupIds($user);
		return array_intersect($groups, $userGroups) !== [];
	}
}
