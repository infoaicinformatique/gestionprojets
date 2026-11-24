<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCP\IURLGenerator;

/**
 * Texte du point du matin publié dans la conversation Talk du projet.
 */
class TalkDigestService {
	public function __construct(
		private IURLGenerator $urlGenerator,
	) {
	}

	/**
	 * @param Task[] $tasks tâches du projet
	 * @param bool $commands rappeler les commandes du bot (Talk ; pas dans Element)
	 */
	public function build(Project $project, array $tasks, string $today, bool $commands = true): ?string {
		$tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
		$late = [];
		$due = [];
		foreach ($tasks as $t) {
			if (in_array($t->getStatus(), ['done', 'cancelled'], true) || $t->getType() === 'phase' || !$t->getEndDate()) {
				continue;
			}
			if ($t->getEndDate() < $today) {
				$late[] = $t;
			} elseif ($t->getEndDate() <= $tomorrow) {
				$due[] = $t;
			}
		}
		if ($late === [] && $due === []) {
			return null;
		}
		$sort = static fn (Task $a, Task $b) => strcmp((string)$a->getEndDate(), (string)$b->getEndDate());
		usort($late, $sort);
		usort($due, $sort);
		$lines = ['☀️ **Point du jour — ' . $project->getName() . '**'];
		if ($due !== []) {
			$lines[] = '**Échéances aujourd\'hui et demain**';
			foreach (array_slice($due, 0, 10) as $t) {
				$lines[] = '• ' . ($t->getEndDate() === $today ? 'aujourd\'hui' : 'demain') . ' — #' . $t->getId() . ' '
					. ($t->getType() === 'milestone' ? '◆ ' : '') . $t->getTitle();
			}
		}
		if ($late !== []) {
			$lines[] = '**⚠️ En retard (' . count($late) . ')**';
			foreach (array_slice($late, 0, 10) as $t) {
				$days = (int)((strtotime($today) - strtotime((string)$t->getEndDate())) / 86400);
				$lines[] = '• #' . $t->getId() . ' ' . $t->getTitle() . ' — ' . $days . ' j de retard';
			}
			if (count($late) > 10) {
				$lines[] = '… et ' . (count($late) - 10) . ' autre(s)';
			}
		}
		if ($commands) {
			$lines[] = '`!fait <numéro>` pour terminer une tâche · `!échéances` pour la suite';
		}
		$lines[] = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]);
		return implode("\n", $lines);
	}
}
