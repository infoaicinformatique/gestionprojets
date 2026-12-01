<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\SavedView;
use OCA\GestionProjets\Db\SavedViewMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Vues enregistrées de la liste des tâches : filtres et regroupement sous un nom. Chacun peut enregistrer ses vues ;
 * les membres peuvent les partager avec l'équipe. Une vue partagée est modifiable par son auteur et les gestionnaires.
 */
class SavedViewService {
	/** Clés de configuration conservées */
	public const KEYS = ['search', 'statuses', 'assignee', 'label', 'completion', 'hideDone', 'mine', 'groupBy'];
	/** Tâches affichées : non terminées (par défaut), terminées, toutes */
	public const COMPLETION = ['open', 'done', 'all'];
	public const GROUPS = ['', 'assignee', 'label', 'status', 'priority', 'due'];

	public function __construct(
		private SavedViewMapper $mapper,
		private PermissionService $permissions,
		private ITimeFactory $time,
	) {
	}

	public function list(int $projectId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		return array_map(fn (SavedView $v) => $v->jsonSerialize(), $this->mapper->findVisible($projectId, $userId));
	}

	public function create(int $projectId, string $userId, string $name, array $config, bool $shared): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		if ($shared && !$this->permissions->can($project, $userId, PermissionService::ROLE_MEMBER)) {
			throw new ForbiddenException('Seuls les membres peuvent partager une vue avec l\'équipe');
		}
		$v = new SavedView();
		$v->setProjectId($projectId);
		$v->setUserId($userId);
		$v->setName(self::name($name));
		$v->setShared($shared);
		$v->setConfig(json_encode(self::config($config)));
		$v->setCreatedAt($this->time->getTime());
		return $this->mapper->insert($v)->jsonSerialize();
	}

	public function update(int $viewId, string $userId, array $input): array {
		$v = $this->editable($viewId, $userId);
		if (array_key_exists('name', $input)) {
			$v->setName(self::name((string)$input['name']));
		}
		if (array_key_exists('config', $input) && is_array($input['config'])) {
			$v->setConfig(json_encode(self::config($input['config'])));
		}
		if (array_key_exists('shared', $input)) {
			$v->setShared((bool)$input['shared']);
		}
		return $this->mapper->update($v)->jsonSerialize();
	}

	public function delete(int $viewId, string $userId): void {
		$this->mapper->delete($this->editable($viewId, $userId));
	}

	private function editable(int $viewId, string $userId): SavedView {
		try {
			/** @var SavedView $v */
			$v = $this->mapper->find($viewId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Vue introuvable');
		}
		$project = $this->permissions->requireRole((int)$v->getProjectId(), $userId);
		if ($v->getUserId() !== $userId && !$this->permissions->can($project, $userId, PermissionService::ROLE_MANAGER)) {
			throw new ForbiddenException('Seuls l\'auteur de la vue et les gestionnaires peuvent la modifier');
		}
		return $v;
	}

	private static function name(string $name): string {
		$name = trim($name);
		if ($name === '') {
			throw new ValidationException('Le nom de la vue est obligatoire');
		}
		return mb_substr($name, 0, 128);
	}

	/** Configuration nettoyée : seules les clés connues, avec des types attendus */
	public static function config(array $c): array {
		$c = array_intersect_key($c, array_flip(self::KEYS));
		return [
			'search' => mb_substr((string)($c['search'] ?? ''), 0, 200),
			'statuses' => array_values(array_map('strval', (array)($c['statuses'] ?? []))),
			'assignee' => isset($c['assignee']) && $c['assignee'] !== '' ? $c['assignee'] : null,
			'label' => isset($c['label']) && $c['label'] !== '' ? (int)$c['label'] : null,
			// « hideDone » : case des vues enregistrées avant le choix « non terminées / terminées / toutes »
			'completion' => in_array($c['completion'] ?? null, self::COMPLETION, true) ? (string)$c['completion']
				: (array_key_exists('hideDone', $c) ? ((bool)$c['hideDone'] ? 'open' : 'all') : 'open'),
			'mine' => (bool)($c['mine'] ?? false),
			'groupBy' => in_array($c['groupBy'] ?? '', self::GROUPS, true) ? (string)$c['groupBy'] : '',
		];
	}
}
