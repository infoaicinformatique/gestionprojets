<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\DependencyMapper;
use OCA\GestionProjets\Db\LabelMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Échanges de plannings avec MS Project (XML « MSPDI », que MS Project, ProjectLibre et GanttProject savent ouvrir et
 * enregistrer) et les tableurs (Excel .xlsx, CSV) : import dans un projet, export du planning du projet.
 */
class ExchangeService {
	private const MSP_NS = 'http://schemas.microsoft.com/project';
	/** Types de liens MS Project : 0 = fin-fin, 1 = fin-début, 2 = début-fin, 3 = début-début */
	private const MSP_LINKS = [0 => 'FF', 1 => 'FS', 2 => 'SF', 3 => 'SS'];
	/** Durées MS Project en dixièmes de minute, journée de 8 h */
	private const TENTHS_PER_DAY = 4800;
	private const MAX_SIZE = 10485760;

	private const COLUMNS = [
		'key' => ['n°', 'no', 'num', 'numero', 'id', 'uid', '#'],
		'title' => ['titre', 'tache', 'nom', 'name', 'task', 'task name', 'intitule', 'nom de la tache', 'libelle'],
		'startDate' => ['debut', 'start', 'date de debut', 'start date', 'commence le'],
		'endDate' => ['fin', 'echeance', 'finish', 'end', 'date de fin', 'due', 'due date', 'end date', 'termine le', 'date d\'echeance'],
		'status' => ['statut', 'status', 'etat'],
		'priority' => ['priorite', 'priority'],
		'assignees' => ['responsable', 'responsables', 'affecte', 'affecte a', 'assignee', 'assignees', 'assigned to', 'ressources', 'resource names', 'noms ressources'],
		'description' => ['description', 'notes', 'commentaire', 'commentaires', 'remarques'],
		'progress' => ['avancement', '% acheve', 'acheve', '% complete', 'progress', 'percent complete', 'avancement (%)', '%'],
		'level' => ['niveau', 'outline level', 'niveau hierarchique'],
		'parentKey' => ['parent', 'parent (n°)', 'tache parente', 'parent task'],
		'estimatedHours' => ['charge', 'charge (h)', 'heures', 'work', 'estimated hours', 'travail'],
		'type' => ['type', 'jalon', 'milestone'],
		'labels' => ['etiquettes', 'labels', 'tags', 'categories'],
	];

	private const STATUSES = [
		'todo' => ['a faire', 'todo', 'to do', 'non commence', 'not started', 'nouveau', 'new', 'ouvert', 'open'],
		'in_progress' => ['en cours', 'in progress', 'doing', 'commence', 'started'],
		'review' => ['en revue', 'review', 'a valider', 'in review'],
		'blocked' => ['bloquee', 'bloque', 'blocked', 'en attente', 'on hold'],
		'done' => ['terminee', 'termine', 'done', 'fait', 'completed', 'complete', 'clos', 'closed', 'fini'],
		'cancelled' => ['annulee', 'annule', 'cancelled', 'canceled', 'abandonne'],
	];

	public function __construct(
		private TaskService $tasks,
		private TaskMapper $taskMapper,
		private DependencyMapper $dependencyMapper,
		private AssignmentMapper $assignmentMapper,
		private ResourceService $resources,
		private LabelMapper $labelMapper,
		private PermissionService $permissions,
		private IUserManager $userManager,
		private LoggerInterface $logger,
	) {
	}

	// ----------------------------------------------------------------------------------------------------- import

	/**
	 * Importe un planning (MS Project XML, Excel .xlsx ou CSV) dans le projet.
	 *
	 * @return array{format: string, created: int, dependencies: int, skipped: int}
	 */
	public function importFile(int $projectId, string $userId, string $filename, string $content): array {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		if ($content === '' || strlen($content) > self::MAX_SIZE) {
			throw new ValidationException('Fichier vide ou trop volumineux (10 Mo au maximum)');
		}
		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		if ($ext === 'mpp') {
			throw new ValidationException('Fichier .mpp : dans MS Project, choisissez « Enregistrer sous » → « Format XML » (.xml), puis importez ce fichier');
		}
		if (str_starts_with($content, "PK\x03\x04")) {
			$format = 'excel';
			$parsed = ['tasks' => self::rowsToItems(self::readXlsx($content)), 'dependencies' => []];
		} elseif (str_contains(substr($content, 0, 4000), '<Project')) {
			$format = 'msproject';
			$parsed = self::parseMsProject($content);
		} elseif (in_array($ext, ['csv', 'txt', ''], true) || !str_starts_with(ltrim($content), '<')) {
			$format = 'csv';
			$parsed = ['tasks' => self::rowsToItems(self::readCsv($content)), 'dependencies' => []];
		} else {
			throw new ValidationException('Format non reconnu : fichier MS Project (.xml), Excel (.xlsx) ou CSV attendu');
		}
		$items = array_map(fn (array $i) => $this->resolveAssignees($i), $parsed['tasks']);
		if ($items === []) {
			throw new ValidationException('Aucune tâche trouvée dans le fichier (colonne « Titre » ou « Nom » requise pour un tableur)');
		}
		$result = $this->tasks->import($projectId, $userId, $items, $format);
		$ids = (array)$result['ids'];
		$deps = 0;
		$skipped = 0;
		foreach ($parsed['dependencies'] as $d) {
			$pred = $ids[(string)$d['predecessor']] ?? null;
			$succ = $ids[(string)$d['successor']] ?? null;
			if ($pred === null || $succ === null) {
				$skipped++;
				continue;
			}
			try {
				$this->tasks->addDependency($projectId, $userId, (int)$pred, (int)$succ, $d['type'], (int)$d['lag']);
				$deps++;
			} catch (\Throwable $e) {
				$skipped++;
				$this->logger->info('Dépendance importée ignorée : ' . $e->getMessage());
			}
		}
		return ['format' => $format, 'created' => (int)$result['created'], 'dependencies' => $deps, 'skipped' => $skipped];
	}

	/** Noms, identifiants ou e-mails des responsables → comptes Nextcloud existants */
	private function resolveAssignees(array $item): array {
		$out = [];
		foreach ((array)($item['assignees'] ?? []) as $who) {
			$who = trim((string)$who);
			if ($who === '') {
				continue;
			}
			if ($this->userManager->get($who) !== null) {
				$out[] = $this->userManager->get($who)->getUID();
				continue;
			}
			if (str_contains($who, '@') && count($users = $this->userManager->getByEmail($who)) === 1) {
				$out[] = $users[0]->getUID();
				continue;
			}
			$byName = $this->userManager->searchDisplayName($who, 2);
			if (count($byName) === 1) {
				$out[] = $byName[0]->getUID();
			}
		}
		$item['assignees'] = array_values(array_unique($out));
		return $item;
	}

	/** Texte sans accents, en minuscules, espaces réduits (comparaison des en-têtes et des statuts) */
	public static function plain(string $s): string {
		$s = mb_strtolower(trim($s));
		$s = (string)(@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s);
		return trim((string)preg_replace('/\s+/', ' ', str_replace(['’', '`'], '\'', $s)));
	}

	/**
	 * Fichier MS Project XML (MSPDI) → tâches (hiérarchie par niveau de plan) et dépendances.
	 *
	 * @return array{tasks: list<array>, dependencies: list<array{predecessor: string, successor: string, type: string, lag: int}>}
	 */
	public static function parseMsProject(string $xml): array {
		$prev = libxml_use_internal_errors(true);
		$doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
		libxml_use_internal_errors($prev);
		if ($doc === false) {
			throw new ValidationException('Fichier XML illisible');
		}
		$doc->registerXPathNamespace('p', self::MSP_NS);
		$q = static fn (\SimpleXMLElement $n, string $path) => $n->xpath($path) ?: [];
		$ns = in_array(self::MSP_NS, $doc->getNamespaces(true), true);
		$path = static fn (string $p) => $ns ? $p : str_replace('p:', '', $p);

		$resources = [];
		foreach ($q($doc, $path('//p:Resources/p:Resource')) as $r) {
			$r = $ns ? $r->children(self::MSP_NS) : $r;
			$email = trim((string)$r->EmailAddress);
			$resources[(string)$r->UID] = $email !== '' ? $email : trim((string)$r->Name);
		}
		$assigned = [];
		foreach ($q($doc, $path('//p:Assignments/p:Assignment')) as $a) {
			$a = $ns ? $a->children(self::MSP_NS) : $a;
			if (isset($resources[(string)$a->ResourceUID])) {
				$assigned[(string)$a->TaskUID][] = $resources[(string)$a->ResourceUID];
			}
		}

		$tasks = [];
		$deps = [];
		$stack = [];
		foreach ($q($doc, $path('//p:Tasks/p:Task')) as $t) {
			$t = $ns ? $t->children(self::MSP_NS) : $t;
			$uid = (string)$t->UID;
			$name = trim((string)$t->Name);
			$level = (int)$t->OutlineLevel;
			if ($uid === '' || $uid === '0' || $name === '' || (string)$t->IsNull === '1') {
				continue;
			}
			$level = max(1, $level);
			$stack = array_slice($stack, 0, $level - 1, true);
			$parent = $level > 1 ? ($stack[$level - 2] ?? null) : null;
			$stack[$level - 1] = $uid;
			$percent = (int)$t->PercentComplete;
			$milestone = (string)$t->Milestone === '1';
			$summary = (string)$t->Summary === '1';
			$priority = (int)((string)$t->Priority !== '' ? $t->Priority : 500);
			$work = self::isoDurationHours((string)$t->Work);
			$tasks[] = array_filter([
				'key' => $uid,
				'parentKey' => $parent,
				'title' => mb_substr($name, 0, 255),
				'type' => $milestone ? 'milestone' : ($summary ? 'phase' : 'task'),
				'startDate' => self::date((string)$t->Start),
				'endDate' => self::date($milestone ? (string)$t->Start : (string)$t->Finish),
				'status' => $percent >= 100 ? 'done' : ($percent > 0 ? 'in_progress' : 'todo'),
				'priority' => $priority >= 800 ? 3 : ($priority >= 600 ? 2 : ($priority <= 300 ? 0 : 1)),
				'description' => trim((string)$t->Notes) ?: null,
				'estimatedHours' => !$summary && $work > 0 ? $work : null,
				'assignees' => $assigned[$uid] ?? null,
			], static fn ($v) => $v !== null);
			foreach ($t->PredecessorLink as $link) {
				$type = self::MSP_LINKS[(int)$link->Type] ?? 'FS';
				$deps[] = [
					'predecessor' => (string)$link->PredecessorUID,
					'successor' => $uid,
					'type' => (string)$link->Type === '' ? 'FS' : $type,
					'lag' => (int)round(((int)$link->LinkLag) / self::TENTHS_PER_DAY),
				];
			}
		}
		return ['tasks' => $tasks, 'dependencies' => $deps];
	}

	/** « PT40H0M0S » → 40.0 */
	private static function isoDurationHours(string $d): float {
		if (!preg_match('/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?/', $d, $m)) {
			return 0.0;
		}
		return (float)(((int)($m[1] ?? 0)) * 8 + (int)($m[2] ?? 0) + ((int)($m[3] ?? 0)) / 60);
	}

	/**
	 * Date d'une cellule ou d'un champ : AAAA-MM-JJ[T…], JJ/MM/AAAA, JJ.MM.AA, ou numéro de série Excel.
	 */
	public static function date(string $v): ?string {
		$v = trim($v);
		if ($v === '') {
			return null;
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
			return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
		}
		if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})#', $v, $m)) {
			$y = (int)$m[3] < 100 ? 2000 + (int)$m[3] : (int)$m[3];
			return checkdate((int)$m[2], (int)$m[1], $y) ? sprintf('%04d-%02d-%02d', $y, (int)$m[2], (int)$m[1]) : null;
		}
		if (is_numeric($v) && (float)$v > 20000 && (float)$v < 80000) {
			// Excel : jours depuis le 30/12/1899
			return (new \DateTimeImmutable('1899-12-30'))->modify('+' . (int)floor((float)$v) . ' day')->format('Y-m-d');
		}
		return null;
	}

	/**
	 * Lignes d'un tableur (première ligne : en-têtes) → tâches. Hiérarchie par colonne « Parent » (n° d'une autre
	 * ligne) ou « Niveau » (1, 2, 3…).
	 *
	 * @param list<list<string>> $rows
	 * @return list<array>
	 */
	public static function rowsToItems(array $rows): array {
		$rows = array_values(array_filter($rows, static fn ($r) => array_filter($r, static fn ($c) => trim((string)$c) !== '') !== []));
		if (count($rows) < 2) {
			return [];
		}
		$map = [];
		foreach ($rows[0] as $i => $header) {
			$h = self::plain((string)$header);
			foreach (self::COLUMNS as $field => $aliases) {
				if (!isset($map[$field]) && in_array($h, $aliases, true)) {
					$map[$field] = $i;
					break;
				}
			}
		}
		if (!isset($map['title'])) {
			return [];
		}
		$items = [];
		$stack = [];
		foreach (array_slice($rows, 1) as $n => $row) {
			$cell = static fn (string $f) => isset($map[$f]) ? trim((string)($row[$map[$f]] ?? '')) : '';
			$title = $cell('title');
			if ($title === '') {
				continue;
			}
			$key = $cell('key') !== '' ? $cell('key') : 'ligne' . ($n + 2);
			$parent = $cell('parentKey') !== '' ? $cell('parentKey') : null;
			if ($parent === null && $cell('level') !== '') {
				$level = max(1, (int)$cell('level'));
				$stack = array_slice($stack, 0, $level - 1, true);
				$parent = $level > 1 ? ($stack[$level - 2] ?? null) : null;
				$stack[$level - 1] = $key;
			}
			$typeCell = self::plain($cell('type'));
			$type = in_array($typeCell, ['jalon', 'milestone', 'oui', 'yes', 'x', '1'], true) ? 'milestone'
				: (in_array($typeCell, ['phase', 'summary', 'groupe', 'recapitulative'], true) ? 'phase' : 'task');
			$progress = (int)round((float)str_replace([',', '%'], ['.', ''], $cell('progress')) * ((float)$cell('progress') > 0 && (float)$cell('progress') <= 1 && !str_contains($cell('progress'), '%') ? 100 : 1));
			$status = self::status($cell('status')) ?? ($progress >= 100 ? 'done' : ($progress > 0 ? 'in_progress' : null));
			$prio = self::plain($cell('priority'));
			$start = self::date($cell('startDate'));
			$end = self::date($cell('endDate'));
			$items[] = array_filter([
				'key' => $key,
				'parentKey' => $parent,
				'title' => mb_substr($title, 0, 255),
				'type' => $type,
				'startDate' => $start ?? ($type === 'milestone' ? $end : null),
				'endDate' => $end ?? ($type === 'milestone' ? $start : null),
				'status' => $status,
				'priority' => match (true) {
					in_array($prio, ['critique', 'urgente', 'urgent', 'critical', '3'], true) => 3,
					in_array($prio, ['haute', 'elevee', 'high', '2'], true) => 2,
					in_array($prio, ['basse', 'faible', 'low', '0'], true) => 0,
					$prio !== '' => 1,
					default => null,
				},
				'description' => $cell('description') !== '' ? $cell('description') : null,
				'estimatedHours' => is_numeric(str_replace(',', '.', $cell('estimatedHours'))) ? (float)str_replace(',', '.', $cell('estimatedHours')) : null,
				'assignees' => $cell('assignees') !== '' ? preg_split('/\s*[;,]\s*/u', $cell('assignees')) : null,
				'labels' => $cell('labels') !== '' ? preg_split('/\s*[;,]\s*/u', $cell('labels')) : null,
			], static fn ($v) => $v !== null);
		}
		return $items;
	}

	public static function status(string $v): ?string {
		$v = self::plain($v);
		foreach (self::STATUSES as $id => $aliases) {
			if ($v === $id || in_array($v, $aliases, true)) {
				return $id;
			}
		}
		return null;
	}

	/** @return list<list<string>> */
	public static function readCsv(string $content): array {
		$content = (string)preg_replace('/^\xEF\xBB\xBF/', '', $content);
		if (!mb_check_encoding($content, 'UTF-8')) {
			$content = (string)mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
		}
		$first = strtok($content, "\n") ?: '';
		$delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
		if (substr_count($first, "\t") > substr_count($first, $delimiter)) {
			$delimiter = "\t";
		}
		$rows = [];
		$fh = fopen('php://memory', 'r+');
		fwrite($fh, $content);
		rewind($fh);
		while (($row = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
			$rows[] = array_map('strval', $row);
		}
		fclose($fh);
		return $rows;
	}

	/**
	 * Première feuille d'un classeur Excel (.xlsx) → lignes de texte (dates laissées en numéro de série).
	 *
	 * @return list<list<string>>
	 */
	public static function readXlsx(string $content): array {
		$tmp = tempnam(sys_get_temp_dir(), 'gpx');
		file_put_contents($tmp, $content);
		$zip = new \ZipArchive();
		try {
			if ($zip->open($tmp) !== true) {
				throw new ValidationException('Classeur Excel illisible');
			}
			$shared = [];
			$xml = $zip->getFromName('xl/sharedStrings.xml');
			if ($xml !== false) {
				$doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
				foreach ($doc?->si ?? [] as $si) {
					$shared[] = isset($si->t) ? (string)$si->t : implode('', array_map('strval', $si->xpath('.//*[local-name()="t"]') ?: []));
				}
			}
			$sheetPath = 'xl/worksheets/sheet1.xml';
			$wb = $zip->getFromName('xl/workbook.xml');
			$rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
			if ($wb !== false && $rels !== false) {
				$w = simplexml_load_string($wb, \SimpleXMLElement::class, LIBXML_NONET);
				$first = $w?->sheets->sheet[0] ?? null;
				$rid = $first ? (string)$first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
				foreach (simplexml_load_string($rels, \SimpleXMLElement::class, LIBXML_NONET)?->Relationship ?? [] as $r) {
					if ((string)$r['Id'] === $rid) {
						$target = ltrim((string)$r['Target'], '/');
						$sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
					}
				}
			}
			$sheet = $zip->getFromName($sheetPath);
			if ($sheet === false) {
				throw new ValidationException('Feuille introuvable dans le classeur');
			}
			$doc = simplexml_load_string($sheet, \SimpleXMLElement::class, LIBXML_NONET);
			$rows = [];
			foreach ($doc?->sheetData->row ?? [] as $row) {
				$cells = [];
				foreach ($row->c as $c) {
					$col = self::column((string)$c['r']);
					$type = (string)$c['t'];
					$value = match ($type) {
						's' => $shared[(int)$c->v] ?? '',
						'inlineStr' => (string)($c->is->t ?? ''),
						default => (string)$c->v,
					};
					$cells[$col] = $value;
				}
				$line = [];
				for ($i = 0, $max = $cells === [] ? -1 : max(array_keys($cells)); $i <= $max; $i++) {
					$line[] = $cells[$i] ?? '';
				}
				$rows[] = $line;
			}
			return $rows;
		} finally {
			$zip->close();
			@unlink($tmp);
		}
	}

	/** « C12 » → 2 */
	private static function column(string $ref): int {
		$letters = preg_replace('/\d+/', '', strtoupper($ref)) ?: 'A';
		$n = 0;
		foreach (str_split($letters) as $ch) {
			$n = $n * 26 + (ord($ch) - 64);
		}
		return $n - 1;
	}

	// ----------------------------------------------------------------------------------------------------- export

	/**
	 * Tâches du projet dans l'ordre du plan (parents avant enfants), avec leur numéro et leur niveau.
	 *
	 * @return list<array{task: Task, level: int, n: int}>
	 */
	private function outline(int $projectId): array {
		$tasks = $this->taskMapper->findByProject($projectId);
		$children = [];
		foreach ($tasks as $t) {
			$children[(int)($t->getParentId() ?? 0)][] = $t;
		}
		foreach ($children as &$list) {
			usort($list, static fn ($a, $b) => [(int)$a->getSortOrder(), (int)$a->getId()] <=> [(int)$b->getSortOrder(), (int)$b->getId()]);
		}
		unset($list);
		$out = [];
		$walk = function (int $parent, int $level) use (&$walk, &$out, $children): void {
			foreach ($children[$parent] ?? [] as $t) {
				$out[] = ['task' => $t, 'level' => $level, 'n' => count($out) + 1];
				$walk((int)$t->getId(), $level + 1);
			}
		};
		$walk(0, 1);
		return $out;
	}

	/** @return array<int, list<string>> tâche → noms affichés des personnes affectées */
	private function assigneeNames(array $taskIds): array {
		$out = [];
		foreach ($this->assignmentMapper->findByIn('task_id', $taskIds) as $a) {
			try {
				$out[(int)$a->getTaskId()][] = $this->resources->serialize($this->resources->get((int)$a->getResourceId()))['displayName'];
			} catch (\Throwable) {
			}
		}
		return $out;
	}

	/**
	 * Planning du projet au format MS Project XML (MSPDI).
	 */
	public function exportMsProject(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$outline = $this->outline($projectId);
		$ids = array_map(static fn ($o) => (int)$o['task']->getId(), $outline);
		$names = $this->assigneeNames($ids);
		$x = new \XMLWriter();
		$x->openMemory();
		$x->setIndent(true);
		$x->startDocument('1.0', 'UTF-8', 'yes');
		$x->startElement('Project');
		$x->writeAttribute('xmlns', self::MSP_NS);
		$x->writeElement('Name', (string)$project->getName());
		$x->writeElement('Title', (string)$project->getName());
		if ($project->getStartDate()) {
			$x->writeElement('StartDate', $project->getStartDate() . 'T08:00:00');
		}
		$x->writeElement('MinutesPerDay', '480');
		$x->writeElement('MinutesPerWeek', '2400');
		$x->writeElement('DaysPerMonth', '20');
		$x->startElement('Tasks');
		$deps = [];
		foreach ($this->dependencyMapper->findBy('project_id', $projectId) as $d) {
			$deps[(int)$d->getSuccessorId()][] = $d;
		}
		$wbs = [];
		foreach ($outline as $o) {
			/** @var Task $t */
			$t = $o['task'];
			$wbs = array_slice($wbs, 0, $o['level']);
			$wbs[$o['level'] - 1] = ($wbs[$o['level'] - 1] ?? 0) + 1;
			$start = $t->getStartDate() ?: $t->getEndDate();
			$end = $t->getEndDate() ?: $t->getStartDate();
			$x->startElement('Task');
			$x->writeElement('UID', (string)$t->getId());
			$x->writeElement('ID', (string)$o['n']);
			$x->writeElement('Name', (string)$t->getTitle());
			$x->writeElement('OutlineNumber', implode('.', $wbs));
			$x->writeElement('OutlineLevel', (string)$o['level']);
			$x->writeElement('Priority', (string)([0 => 300, 1 => 500, 2 => 700, 3 => 900][(int)$t->getPriority()] ?? 500));
			if ($start) {
				$x->writeElement('Start', $start . 'T08:00:00');
				$x->writeElement('Finish', $end . ($t->getType() === 'milestone' ? 'T08:00:00' : 'T17:00:00'));
				$days = $t->getType() === 'milestone' ? 0 : SchedulingService::workingDaysBetween((string)$start, (string)$end);
				$x->writeElement('Duration', 'PT' . ($days * 8) . 'H0M0S');
				$x->writeElement('DurationFormat', '7');
			}
			if ($t->getEstimatedHours()) {
				$x->writeElement('Work', 'PT' . (int)round((float)$t->getEstimatedHours()) . 'H0M0S');
			}
			$x->writeElement('Milestone', $t->getType() === 'milestone' ? '1' : '0');
			$x->writeElement('Summary', $t->getType() === 'phase' ? '1' : '0');
			$x->writeElement('PercentComplete', (string)($t->getStatus() === 'done' ? 100 : (int)$t->getProgress()));
			if ($t->getDescription()) {
				$x->writeElement('Notes', (string)$t->getDescription());
			}
			foreach ($deps[(int)$t->getId()] ?? [] as $d) {
				$x->startElement('PredecessorLink');
				$x->writeElement('PredecessorUID', (string)$d->getPredecessorId());
				$x->writeElement('Type', (string)(array_search($d->getType(), self::MSP_LINKS, true) ?: 1));
				$x->writeElement('CrossProject', '0');
				$x->writeElement('LinkLag', (string)((int)$d->getLagDays() * self::TENTHS_PER_DAY));
				$x->writeElement('LagFormat', '7');
				$x->endElement();
			}
			$x->endElement();
		}
		$x->endElement();
		// Ressources et affectations : noms des personnes
		$resourceUid = [];
		$x->startElement('Resources');
		foreach ($names as $list) {
			foreach ($list as $name) {
				if (!isset($resourceUid[$name])) {
					$resourceUid[$name] = count($resourceUid) + 1;
					$x->startElement('Resource');
					$x->writeElement('UID', (string)$resourceUid[$name]);
					$x->writeElement('ID', (string)$resourceUid[$name]);
					$x->writeElement('Name', $name);
					$x->writeElement('Type', '1');
					$x->endElement();
				}
			}
		}
		$x->endElement();
		$x->startElement('Assignments');
		$n = 0;
		foreach ($names as $taskId => $list) {
			foreach ($list as $name) {
				$x->startElement('Assignment');
				$x->writeElement('UID', (string)++$n);
				$x->writeElement('TaskUID', (string)$taskId);
				$x->writeElement('ResourceUID', (string)$resourceUid[$name]);
				$x->writeElement('Units', '1');
				$x->endElement();
			}
		}
		$x->endElement();
		$x->endElement();
		$x->endDocument();
		return ['filename' => self::filename($project, 'xml'), 'mime' => 'application/xml', 'content' => $x->outputMemory()];
	}

	/**
	 * Planning du projet en classeur Excel : une ligne par tâche, dates au format date d'Excel.
	 */
	public function exportXlsx(int $projectId, string $userId): array {
		$project = $this->permissions->requireRole($projectId, $userId);
		$outline = $this->outline($projectId);
		$ids = array_map(static fn ($o) => (int)$o['task']->getId(), $outline);
		$names = $this->assigneeNames($ids);
		$numberOf = [];
		foreach ($outline as $o) {
			$numberOf[(int)$o['task']->getId()] = $o['n'];
		}
		$labels = [];
		foreach ($this->labelMapper->findBy('project_id', $projectId) as $l) {
			$labels[(int)$l->getId()] = (string)$l->getName();
		}
		$taskLabels = $this->tasks->labelsOf($ids);
		$statusLabel = ['todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée', 'done' => 'Terminée', 'cancelled' => 'Annulée'];
		$rows = [['N°', 'Niveau', 'Titre', 'Type', 'Statut', 'Priorité', 'Début', 'Fin', 'Avancement (%)', 'Charge (h)', 'Responsables', 'Parent (N°)', 'Étiquettes', 'Description']];
		foreach ($outline as $o) {
			/** @var Task $t */
			$t = $o['task'];
			$rows[] = [
				$o['n'], $o['level'], (string)$t->getTitle(),
				['task' => 'Tâche', 'milestone' => 'Jalon', 'phase' => 'Phase'][(string)$t->getType()] ?? 'Tâche',
				$statusLabel[(string)$t->getStatus()] ?? (string)$t->getStatus(),
				['Basse', 'Normale', 'Haute', 'Critique'][(int)$t->getPriority()] ?? 'Normale',
				['date' => $t->getStartDate()], ['date' => $t->getEndDate()],
				$t->getStatus() === 'done' ? 100 : (int)$t->getProgress(),
				$t->getEstimatedHours() !== null ? (float)$t->getEstimatedHours() : '',
				implode(', ', $names[(int)$t->getId()] ?? []),
				$t->getParentId() ? ($numberOf[(int)$t->getParentId()] ?? '') : '',
				implode(', ', array_map(static fn ($id) => $labels[$id] ?? '', $taskLabels[(int)$t->getId()] ?? [])),
				(string)($t->getDescription() ?? ''),
			];
		}
		return ['filename' => self::filename($project, 'xlsx'),
			'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'content' => self::writeXlsx($rows, (string)$project->getName())];
	}

	private static function filename(Project $project, string $ext): string {
		$base = trim((string)preg_replace('/[^\w\- ]+/u', '', (string)$project->getName())) ?: 'projet';
		return 'Planning - ' . $base . ' - ' . date('Y-m-d') . '.' . $ext;
	}

	/**
	 * Classeur .xlsx minimal : une feuille, texte en chaînes incluses, nombres, dates (format jj/mm/aaaa).
	 *
	 * @param list<list<mixed>> $rows
	 */
	public static function writeXlsx(array $rows, string $sheetName = 'Planning'): string {
		$esc = static fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
		$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
			. '<cols><col min="3" max="3" width="45" customWidth="1"/><col min="7" max="8" width="12" customWidth="1"/><col min="11" max="11" width="28" customWidth="1"/><col min="14" max="14" width="60" customWidth="1"/></cols>'
			. '<sheetData>';
		foreach ($rows as $r => $row) {
			$sheet .= '<row r="' . ($r + 1) . '">';
			foreach (array_values($row) as $c => $value) {
				$ref = self::letters($c) . ($r + 1);
				if (is_array($value)) {
					$d = $value['date'] ?? null;
					if ($d) {
						$serial = (int)round((strtotime($d . ' 12:00 UTC') - strtotime('1899-12-30 12:00 UTC')) / 86400);
						$sheet .= '<c r="' . $ref . '" s="1"><v>' . $serial . '</v></c>';
					}
				} elseif (is_int($value) || is_float($value)) {
					$sheet .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
				} elseif ((string)$value !== '') {
					$sheet .= '<c r="' . $ref . '" t="inlineStr"' . ($r === 0 ? ' s="2"' : '') . '><is><t xml:space="preserve">' . $esc((string)$value) . '</t></is></c>';
				}
			}
			$sheet .= '</row>';
		}
		$sheet .= '</sheetData></worksheet>';
		$files = [
			'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
			'_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $esc(mb_substr((string)preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheetName), 0, 31) ?: 'Planning') . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
			'xl/worksheets/sheet1.xml' => $sheet,
		];
		$tmp = tempnam(sys_get_temp_dir(), 'gpx');
		$zip = new \ZipArchive();
		$zip->open($tmp, \ZipArchive::OVERWRITE);
		foreach ($files as $name => $data) {
			$zip->addFromString($name, $data);
		}
		$zip->close();
		$content = (string)file_get_contents($tmp);
		@unlink($tmp);
		return $content;
	}

	private static function letters(int $index): string {
		$s = '';
		for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
			$s = chr(65 + (($n - 1) % 26)) . $s;
		}
		return $s;
	}
}
