<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Reference;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Service\PermissionService;
use OCP\Collaboration\Reference\ADiscoverableReferenceProvider;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;
use OCP\Collaboration\Reference\Reference;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Aperçus de liens (Text, Talk, Collectives, Mail…) et intégration au Smart Picker.
 */
class ProjectReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider {
	private const STATUS = [
		'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée',
		'done' => 'Terminée', 'cancelled' => 'Annulée', 'planned' => 'Planifié', 'active' => 'Actif',
		'on_hold' => 'En pause', 'completed' => 'Terminé',
	];

	public function __construct(
		private IURLGenerator $urlGenerator,
		private IL10N $l,
		private ProjectMapper $projectMapper,
		private TaskMapper $taskMapper,
		private PermissionService $permissions,
		private ?string $userId,
	) {
	}

	public function getId(): string {
		return 'gestionprojets';
	}

	public function getTitle(): string {
		return $this->l->t('Projets et tâches');
	}

	public function getOrder(): int {
		return 30;
	}

	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function getSupportedSearchProviderIds(): array {
		return ['gestionprojets-projects', 'gestionprojets-tasks'];
	}

	private function pattern(): string {
		$base = rtrim($this->urlGenerator->getAbsoluteURL('/'), '/');
		return '#^' . preg_quote($base, '#') . '(?:/index\.php)?/apps/gestionprojets/projects/(\d+)(?:/tasks/(\d+))?(?:[/?\#].*)?$#';
	}

	public function matchReference(string $referenceText): bool {
		return preg_match($this->pattern(), $referenceText) === 1;
	}

	public function resolveReference(string $referenceText): ?IReference {
		if ($this->userId === null || !preg_match($this->pattern(), $referenceText, $m)) {
			return null;
		}
		try {
			$project = $this->permissions->requireRole((int)$m[1], $this->userId);
		} catch (\Throwable) {
			return null;
		}
		$reference = new Reference($referenceText);
		$reference->setImageUrl($this->getIconUrl());
		if (!empty($m[2])) {
			try {
				$task = $this->taskMapper->find((int)$m[2]);
			} catch (\Throwable) {
				return null;
			}
			if ((int)$task->getProjectId() !== (int)$project->getId()) {
				return null;
			}
			$reference->setTitle((string)$task->getTitle());
			$desc = $project->getName() . ' · ' . (self::STATUS[$task->getStatus()] ?? $task->getStatus())
				. ' · ' . (int)$task->getProgress() . ' %';
			if ($task->getEndDate()) {
				$desc .= ' · échéance ' . date('d/m/Y', strtotime($task->getEndDate()));
			}
			$reference->setDescription($desc);
		} else {
			$reference->setTitle((string)$project->getName());
			$desc = (self::STATUS[$project->getStatus()] ?? $project->getStatus());
			if ($project->getStartDate() && $project->getEndDate()) {
				$desc .= ' · du ' . date('d/m/Y', strtotime($project->getStartDate())) . ' au ' . date('d/m/Y', strtotime($project->getEndDate()));
			}
			if ($project->getDescription()) {
				$desc .= ' — ' . mb_substr(strip_tags((string)$project->getDescription()), 0, 160);
			}
			$reference->setDescription($desc);
		}
		$reference->setUrl($referenceText);
		return $reference;
	}

	public function getCachePrefix(string $referenceId): string {
		return $this->userId ?? '';
	}

	public function getCacheKey(string $referenceId): ?string {
		return $referenceId;
	}
}
