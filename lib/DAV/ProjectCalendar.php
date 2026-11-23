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
 * Agenda CalDAV d'un projet : un événement (journée entière) par tâche datée.
 */
class ProjectCalendar extends ExternalCalendar {
	/** @var Task[]|null */
	private ?array $tasks = null;

	public function __construct(
		private string $principalUri,
		string $calendarUri,
		private Project $project,
		private string $uid,
		private CalendarBackend $backend,
		private string $component = 'VEVENT',
	) {
		parent::__construct(Application::APP_ID, $calendarUri);
	}

	/**
	 * VEVENT : agenda (une tâche datée = un événement) ; VTODO : liste de tâches (application Tâches).
	 */
	public function getComponent(): string {
		return $this->component;
	}

	public function getProject(): Project {
		return $this->project;
	}

	public function getUid(): string {
		return $this->uid;
	}

	public function getBackend(): CalendarBackend {
		return $this->backend;
	}

	public function canEdit(): bool {
		return $this->backend->canEdit($this->project, $this->uid);
	}

	public function canEditTask(Task $task): bool {
		return $this->canEdit();
	}

	public function projectFor(Task $task): Project {
		return $this->project;
	}

	/** Liste de tâches complète : phases et sous-tâches (RELATED-TO) */
	public function withHierarchy(): bool {
		return true;
	}

	public function getTaskACL(Task $task): array {
		return $this->getACL();
	}

	public function getOwner() {
		return $this->principalUri;
	}

	/**
	 * Attendu par le module de planification (iTIP) de Nextcloud lors des modifications.
	 */
	public function getPrincipalURI(): string {
		return $this->principalUri;
	}

	public function isShared(): bool {
		return false;
	}

	public function getACL() {
		$acl = [
			['privilege' => '{DAV:}read', 'principal' => $this->principalUri, 'protected' => true],
			// Nécessaire pour masquer/afficher l'agenda ou changer sa couleur localement
			['privilege' => '{DAV:}write-properties', 'principal' => $this->principalUri, 'protected' => true],
		];
		if ($this->canEdit()) {
			$acl[] = ['privilege' => '{DAV:}write-content', 'principal' => $this->principalUri, 'protected' => true];
			// Création d'événements (= tâches) depuis Agenda ou Mail
			$acl[] = ['privilege' => '{DAV:}bind', 'principal' => $this->principalUri, 'protected' => true];
			if ($this->component === 'VTODO') {
				// Suppression des tâches depuis l'application Tâches
				$acl[] = ['privilege' => '{DAV:}unbind', 'principal' => $this->principalUri, 'protected' => true];
			}
		}
		return $acl;
	}

	public function setACL(array $acl) {
		throw new Forbidden('Modification des droits non prise en charge');
	}

	public function getSupportedPrivilegeSet() {
		return null;
	}

	/**
	 * @return Task[]
	 */
	private function tasks(): array {
		if ($this->tasks === null) {
			$this->tasks = [];
			foreach ($this->backend->getTasks($this->project, $this->component) as $t) {
				$this->tasks[$this->backend->objectName($t)] = $t;
			}
		}
		return $this->tasks;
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
			throw new NotFound('Événement introuvable');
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

	/**
	 * Création d'un événement depuis un client d'agenda (application Agenda, « Créer un événement »
	 * depuis un e-mail dans Mail…) : une tâche est créée dans le projet.
	 */
	public function createFile($name, $data = null) {
		if (!$this->canEdit()) {
			throw new Forbidden('Vous ne pouvez pas créer de tâche dans ce projet');
		}
		if (is_resource($data)) {
			$data = stream_get_contents($data);
		}
		try {
			$this->backend->createFromCalendar($this->project, $this->uid, (string)$data, $this->component);
		} catch (\OCA\GestionProjets\Exception\ForbiddenException $e) {
			throw new Forbidden($e->getMessage());
		} catch (\Throwable $e) {
			throw new \Sabre\DAV\Exception\BadRequest($e->getMessage());
		}
		$this->tasks = null;
		// Pas d'ETag : le nom de l'objet change (task-<id>.ics), le client resynchronise l'agenda
		return null;
	}

	public function delete() {
		throw new Forbidden('Cet agenda est géré par l\'application Gestion de projets');
	}

	public function getLastModified() {
		return (int)$this->project->getUpdatedAt();
	}

	public function getGroup() {
		return null;
	}

	public function propPatch(PropPatch $propPatch) {
		// Le nom et la couleur suivent le projet ; la visibilité est gérée par Nextcloud (oc_properties)
		$propPatch->handle(['{DAV:}displayname', '{http://apple.com/ns/ical/}calendar-color'], static fn () => true);
	}

	public function getProperties($properties) {
		return [
			'{DAV:}displayname' => ($this->component === 'VTODO' ? 'Tâches : ' : 'Projet : ') . $this->project->getName(),
			'{http://apple.com/ns/ical/}calendar-color' => (string)$this->project->getColor(),
			'{' . Plugin::NS_CALDAV . '}supported-calendar-component-set' => new SupportedCalendarComponentSet([$this->component]),
		];
	}
}
