<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\IURLGenerator;

/**
 * Documents Markdown du projet, édités avec l'application Text (édition collaborative),
 * rangés dans le dossier du projet et enregistrés comme pièces jointes.
 */
class DocumentService {
	public const TEMPLATES = ['blank', 'charter', 'specification', 'meeting', 'retrospective'];

	public function __construct(
		private AttachmentService $attachments,
		private TaskService $tasks,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private FolderService $folders,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function create(int $projectId, ?int $taskId, string $userId, string $title, string $template): array {
		$title = trim($title);
		if ($title === '') {
			throw new ValidationException('Le titre du document est obligatoire');
		}
		if (!in_array($template, self::TEMPLATES, true)) {
			$template = 'blank';
		}
		$task = null;
		if ($taskId !== null) {
			[$task, $project] = $this->tasks->requireTask($taskId, $userId, PermissionService::ROLE_MEMBER);
			if ((int)$project->getId() !== $projectId) {
				throw new ValidationException('Tâche d\'un autre projet');
			}
		} else {
			$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		}
		$folder = $this->folders->getAttachmentFolder($project, $task);
		$name = $folder->getNonExistingName(FolderService::sanitizeName($title) . '.md');
		$file = $folder->newFile($name, $this->content($project, $task, $title, $template, $userId));
		return $this->attachments->recordNode($project, $task, $userId, $file, (string)$project->getFolderOwner());
	}

	private function content(Project $project, ?Task $task, string $title, string $template, string $userId): string {
		$link = $task !== null
			? $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()])
			: $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		$context = $task !== null ? $task->getTitle() . ' — ' . $project->getName() : (string)$project->getName();
		$head = '# ' . $title . "\n\n"
			. '> ' . $context . ' · ' . $this->principals->getUserDisplayName($userId) . ' · ' . date('d/m/Y') . "\n"
			. '> ' . $link . "\n\n";
		return $head . match ($template) {
			'charter' => "## Contexte\n\n\n## Objectifs\n\n- \n\n## Périmètre\n\n**Inclus :**\n\n- \n\n**Exclus :**\n\n- \n\n"
				. "## Livrables\n\n| Livrable | Échéance | Responsable |\n|---|---|---|\n|  |  |  |\n\n"
				. "## Parties prenantes\n\n- \n\n## Risques\n\n| Risque | Probabilité | Impact | Parade |\n|---|---|---|---|\n|  |  |  |  |\n\n"
				. "## Budget et ressources\n\n\n## Critères de réussite\n\n- [ ] \n",
			'specification' => "## Objet\n\n\n## Besoins fonctionnels\n\n1. \n\n## Contraintes techniques\n\n- \n\n"
				. "## Critères d'acceptation\n\n- [ ] \n\n## Questions ouvertes\n\n- \n",
			'meeting' => "**Participants :** \n\n## Ordre du jour\n\n1. \n\n## Points abordés\n\n- \n\n## Décisions\n\n- \n\n## Actions\n\n- [ ] \n",
			'retrospective' => "## Ce qui a bien fonctionné\n\n- \n\n## Ce qui peut être amélioré\n\n- \n\n## Actions d'amélioration\n\n- [ ] \n",
			default => "\n",
		};
	}
}
