<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Analytics;

use OCA\Analytics\Datasource\IDatasource;
use OCA\Analytics\Datasource\IReportTemplateProvider;
use OCA\GestionProjets\Db\AttachmentMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Db\TimeEntryMapper;
use OCA\GestionProjets\Service\CospendService;
use OCA\GestionProjets\Service\PermissionService;
use OCA\GestionProjets\Service\PrincipalService;
use OCA\GestionProjets\Service\ProjectService;
use OCA\GestionProjets\Service\TagService;
use OCP\IUserSession;

/**
 * Source de données « Gestion de projets » pour l'application Analytics.
 *
 * Chaque jeu de données ne contient que les projets auxquels l'utilisateur du rapport a accès.
 * Format attendu par Analytics : dimensions puis valeur numérique en dernière colonne.
 */
class ProjectsDatasource implements IDatasource, IReportTemplateProvider {
	/** Identifiant de la source (Analytics le préfixe de « 99 » : 9947) */
	public const ID = 47;

	private const STATUS = [
		'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue',
		'blocked' => 'Bloquée', 'done' => 'Terminée', 'cancelled' => 'Annulée',
	];

	private const DATASETS = [
		'portfolio' => 'Portefeuille : indicateurs par projet',
		'status' => 'Tâches par statut',
		'time' => 'Temps passé par personne',
		'monthly' => 'Temps passé par mois',
		'expenses' => 'Dépenses par catégorie (Cospend)',
		'tags' => 'Images par étiquette (Recognize)',
	];

	public function __construct(
		private IUserSession $userSession,
		private PermissionService $permissions,
		private ProjectMapper $projectMapper,
		private ProjectService $projects,
		private TaskMapper $taskMapper,
		private TimeEntryMapper $timeEntryMapper,
		private AttachmentMapper $attachmentMapper,
		private PrincipalService $principals,
		private CospendService $cospend,
		private TagService $tags,
	) {
	}

	public function getName(): string {
		return 'Gestion de projets';
	}

	public function getId(): int {
		return self::ID;
	}

	public function getTemplate(): array {
		$datasets = [];
		foreach (self::DATASETS as $key => $label) {
			$datasets[] = $key . '-' . $label;
		}
		$projects = ['all-Tous mes projets'];
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid !== null) {
			foreach ($this->accessibleProjects($uid) as $p) {
				$projects[] = $p->getId() . '-' . str_replace(['/', '-'], ' ', (string)$p->getName());
			}
		}
		return [
			['id' => 'data', 'name' => 'Données', 'type' => 'tf', 'placeholder' => implode('/', $datasets)],
			['id' => 'project', 'name' => 'Projet', 'type' => 'tf', 'placeholder' => implode('/', $projects)],
			['id' => 'archived', 'name' => 'Projets archivés', 'type' => 'tf', 'placeholder' => 'false-Exclus/true-Inclus'],
			['id' => 'timestamp', 'name' => 'Horodatage du chargement', 'type' => 'tf', 'placeholder' => 'false-Non/true-Oui'],
		];
	}

	public function getReportTemplates(): array {
		$report = fn (string $name, string $sub, string $data, string $chart, string $d1, string $d2) => [
			'name' => $name,
			'report' => [
				'name' => $name,
				'subheader' => $sub,
				'parent' => '0',
				'type' => (int)('99' . self::ID),
				'dataset' => 0,
				'link' => json_encode(['data' => $data, 'project' => 'all', 'archived' => 'false', 'timestamp' => 'false']),
				'visualization' => 'ct',
				'chart' => $chart,
				'dimension1' => $d1,
				'dimension2' => $d2,
				'value' => 'false',
			],
			'options' => [
				'chartoptions' => '',
				'dataoptions' => '[]',
				'filteroptions' => '{}',
				'tableoptions' => '',
			],
		];
		return [
			'gestionprojets_status' => $report('Tâches des projets par statut', 'Gestion de projets', 'status', 'column', 'Projet', 'Statut'),
			'gestionprojets_time' => $report('Temps passé par personne', 'Gestion de projets', 'time', 'column', 'Personne', 'Projet'),
			'gestionprojets_monthly' => $report('Temps passé par mois', 'Gestion de projets', 'monthly', 'line', 'Mois', 'Projet'),
		];
	}

	public function readData($option): array {
		$uid = (string)($option['user_id'] ?? $this->userSession->getUser()?->getUID() ?? '');
		$dataset = (string)($option['data'] ?? 'portfolio');
		$projects = $this->accessibleProjects($uid, ($option['archived'] ?? 'false') === 'true');
		$filter = (string)($option['project'] ?? 'all');
		if ($filter !== '' && $filter !== 'all') {
			$projects = array_values(array_filter($projects, static fn (Project $p) => (string)$p->getId() === $filter));
		}
		[$header, $data] = match ($dataset) {
			'status' => $this->status($projects),
			'time' => $this->time($projects),
			'monthly' => $this->monthly($projects),
			'expenses' => $this->expenses($projects),
			'tags' => $this->tagsData($projects),
			default => $this->portfolio($projects, $uid),
		};
		return [
			'header' => $header,
			'dimensions' => array_slice($header, 0, count($header) - 1),
			'data' => $data,
			'error' => 0,
		];
	}

	/**
	 * @return Project[]
	 */
	private function accessibleProjects(string $uid, bool $archived = false): array {
		if ($uid === '') {
			return [];
		}
		$projects = $this->projectMapper->findByIds($this->permissions->accessibleProjectIds($uid));
		if (!$archived) {
			$projects = array_filter($projects, static fn (Project $p) => !$p->getArchived());
		}
		usort($projects, static fn (Project $a, Project $b) => strcasecmp((string)$a->getName(), (string)$b->getName()));
		return array_values($projects);
	}

	private function portfolio(array $projects, string $uid): array {
		$data = [];
		foreach ($projects as $p) {
			$s = $this->projects->getStats((int)$p->getId(), $uid);
			$name = (string)$p->getName();
			$data[] = [$name, 'Avancement (%)', (float)$s['tasks']['progress']];
			$data[] = [$name, 'Tâches', (float)$s['tasks']['total']];
			$data[] = [$name, 'Tâches terminées', (float)$s['tasks']['done']];
			$data[] = [$name, 'Tâches en retard', (float)$s['tasks']['overdue']];
			$data[] = [$name, 'Heures estimées', (float)$s['estimatedHours']];
			$data[] = [$name, 'Heures passées', (float)$s['spentHours']];
			$data[] = [$name, 'Coût', (float)$s['cost']];
			if ($s['budget'] !== null) {
				$data[] = [$name, 'Budget', (float)$s['budget']];
			}
		}
		return [['Projet', 'Indicateur', 'Valeur'], $data];
	}

	private function status(array $projects): array {
		$data = [];
		foreach ($projects as $p) {
			$counts = [];
			foreach ($this->taskMapper->findByProject((int)$p->getId()) as $t) {
				$counts[$t->getStatus()] = ($counts[$t->getStatus()] ?? 0) + 1;
			}
			foreach (self::STATUS as $key => $label) {
				if (isset($counts[$key])) {
					$data[] = [(string)$p->getName(), $label, (float)$counts[$key]];
				}
			}
		}
		return [['Projet', 'Statut', 'Tâches'], $data];
	}

	private function time(array $projects): array {
		$sum = [];
		foreach ($projects as $p) {
			foreach ($this->timeEntryMapper->findForProject((int)$p->getId()) as $e) {
				$key = $e->getUserId() . "\n" . $p->getName();
				$sum[$key] = ($sum[$key] ?? 0.0) + (float)$e->getHours();
			}
		}
		$data = [];
		foreach ($sum as $key => $hours) {
			[$user, $project] = explode("\n", $key, 2);
			$data[] = [$this->principals->getUserDisplayName($user), $project, round($hours, 2)];
		}
		usort($data, static fn ($a, $b) => strcasecmp($a[0], $b[0]));
		return [['Personne', 'Projet', 'Heures'], $data];
	}

	private function monthly(array $projects): array {
		$sum = [];
		foreach ($projects as $p) {
			foreach ($this->timeEntryMapper->findForProject((int)$p->getId()) as $e) {
				$key = substr((string)$e->getDate(), 0, 7) . "\n" . $p->getName();
				$sum[$key] = ($sum[$key] ?? 0.0) + (float)$e->getHours();
			}
		}
		ksort($sum);
		$data = [];
		foreach ($sum as $key => $hours) {
			[$month, $project] = explode("\n", $key, 2);
			$data[] = [$month, $project, round($hours, 2)];
		}
		return [['Mois', 'Projet', 'Heures'], $data];
	}

	private function expenses(array $projects): array {
		$data = [];
		foreach ($projects as $p) {
			foreach (($this->cospend->getExpenses($p)['byCategory'] ?? []) as $c) {
				$data[] = [(string)$c['name'], (string)$p->getName(), (float)$c['amount']];
			}
		}
		return [['Catégorie', 'Projet', 'Montant'], $data];
	}

	private function tagsData(array $projects): array {
		$data = [];
		foreach ($projects as $p) {
			$fileIds = array_map(static fn ($a) => (int)$a->getFileId(), $this->attachmentMapper->findBy('project_id', (int)$p->getId()));
			$counts = [];
			foreach ($this->tags->forFiles($fileIds) as $info) {
				foreach ($info['tags'] as $tag) {
					$counts[$tag] = ($counts[$tag] ?? 0) + 1;
				}
			}
			arsort($counts);
			foreach ($counts as $tag => $n) {
				$data[] = [(string)$tag, (string)$p->getName(), (float)$n];
			}
		}
		return [['Étiquette', 'Projet', 'Fichiers'], $data];
	}
}
