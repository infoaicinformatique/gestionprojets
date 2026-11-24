<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use OCA\DAV\CalDAV\Integration\ExternalCalendar;
use OCA\DAV\CalDAV\Plugin;
use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use Sabre\CalDAV\CalendarQueryValidator;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\PropPatch;
use Sabre\VObject\Reader;

/**
 * Liste de tâches « Mes tâches de projet » (CalDAV VTODO) : les tâches affectées à l'utilisateur dans
 * tous ses projets, avec le nom du projet en catégorie. Les cocher, changer l'échéance, la priorité ou
 * l'avancement modifie la tâche du projet. Pas de création ni de suppression : elles se font dans la liste
 * du projet ou dans l'application.
 */
class MyTasksCalendar extends ExternalCalendar {
	public const URI = 'my-tasks';

	/** @var array<string, Task>|null */
	private ?array $tasks = null;
	/** @var array<int, Project> */
	private array $projects = [];

	public function __construct(
		private string $principalUri,
		private string $uid,
		private CalendarBackend $backend,
	) {
		parent::__construct(Application::APP_ID, self::URI);
	}

	public function getComponent(): string {
		return 'VTODO';
	}

	public function getUid(): string {
		return $this->uid;
	}

	public function getBackend(): CalendarBackend {
		return $this->backend;
	}

	public function withHierarchy(): bool {
		return false;
	}

	/**
	 * @return array<string, Task>
	 */
	private function tasks(): array {
		if ($this->tasks === null) {
			$data = $this->backend->getMyTasks($this->uid);
			$this->projects = $data['projects'];
			$this->tasks = [];
			foreach ($data['tasks'] as $t) {
				$this->tasks[$this->backend->objectName($t)] = $t;
			}
		}
		return $this->tasks;
	}

	public function projectFor(Task $task): Project {
		$this->tasks();
		$project = $this->projects[(int)$task->getProjectId()] ?? null;
		if ($project === null) {
			throw new NotFound('Projet introuvable');
		}
		return $project;
	}

	public function canEditTask(Task $task): bool {
		return $this->backend->canEdit($this->projectFor($task), $this->uid);
	}

	public function getOwner() {
		return $this->principalUri;
	}

	public function getPrincipalURI(): string {
		return $this->principalUri;
	}

	public function isShared(): bool {
		return false;
	}

	public function getACL() {
		return [
			['privilege' => '{DAV:}read', 'principal' => $this->principalUri, 'protected' => true],
			['privilege' => '{DAV:}write-properties', 'principal' => $this->principalUri, 'protected' => true],
			// Les tâches se cochent et se replanifient (droits vérifiés tâche par tâche) ; ni création ni suppression
			['privilege' => '{DAV:}write-content', 'principal' => $this->principalUri, 'protected' => true],
		];
	}

	public function getTaskACL(Task $task): array {
		$acl = array_slice($this->getACL(), 0, 2);
		if ($this->canEditTask($task)) {
			$acl[] = ['privilege' => '{DAV:}write-content', 'principal' => $this->principalUri, 'protected' => true];
		}
		return $acl;
	}

	public function setACL(array $acl) {
		throw new Forbidden('Modification des droits non prise en charge');
	}

	public function getSupportedPrivilegeSet() {
		return null;
	}

	public function getChildren() {
		$out = [];
		foreach ($this->tasks() as $name => $task) {
			$out[] = new TaskCalendarObject($this, $name, $task);
		}
		return $out;
	}

	public function getChild($name) {
		$task = $this->tasks()[$name] ?? null;
		if ($task === null) {
			throw new NotFound('Tâche introuvable');
		}
		return new TaskCalendarObject($this, $name, $task);
	}

	public function childExists($name) {
		return isset($this->tasks()[$name]);
	}

	public function calendarQuery(array $filters) {
		$validator = new CalendarQueryValidator();
		$result = [];
		foreach ($this->tasks() as $name => $task) {
			$object = new TaskCalendarObject($this, $name, $task);
			$vObject = Reader::read($object->get());
			if ($validator->validate($vObject, $filters)) {
				$result[] = $object->getName();
			}
			$vObject->destroy();
		}
		return $result;
	}

	public function createFile($name, $data = null) {
		throw new Forbidden('Créez la tâche dans la liste « Tâches : <projet> » ou dans Gestion de projets');
	}

	public function delete() {
		throw new Forbidden('Cette liste est gérée par l\'application Gestion de projets');
	}

	public function getLastModified() {
		$last = 0;
		foreach ($this->tasks() as $t) {
			$last = max($last, (int)$t->getUpdatedAt());
		}
		return $last;
	}

	public function getGroup() {
		return null;
	}

	public function propPatch(PropPatch $propPatch) {
		$propPatch->handle(['{DAV:}displayname', '{http://apple.com/ns/ical/}calendar-color'], static fn () => true);
	}

	public function getProperties($properties) {
		return [
			'{DAV:}displayname' => 'Mes tâches de projet',
			'{http://apple.com/ns/ical/}calendar-color' => '#0082c9',
			'{' . Plugin::NS_CALDAV . '}supported-calendar-component-set' => new SupportedCalendarComponentSet(['VTODO']),
		];
	}
}
