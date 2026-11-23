<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use Sabre\CalDAV\ICalendarObject;
use Sabre\DAV\Exception\BadRequest;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAVACL\IACL;

/**
 * Événement CalDAV représentant une tâche. Il peut être déplacé, redimensionné ou renommé depuis
 * un client d'agenda par les membres disposant du droit d'édition ; la tâche est alors replanifiée
 * (avec propagation des dépendances) comme depuis l'application.
 */
class TaskCalendarObject implements ICalendarObject, IACL {
	public function __construct(
		private ProjectCalendar|MyTasksCalendar $calendar,
		private string $name,
		private Task $task,
	) {
	}

	private function canEdit(): bool {
		return $this->calendar->canEditTask($this->task);
	}

	public function getOwner() {
		// Utilisé notamment par le module de planification (iTIP) lors des suppressions
		return $this->calendar->getOwner();
	}

	public function getGroup() {
		return null;
	}

	public function getACL() {
		return $this->calendar->getTaskACL($this->task);
	}

	public function setACL(array $acl) {
		throw new Forbidden('Modification des droits non prise en charge');
	}

	public function getSupportedPrivilegeSet() {
		return null;
	}

	public function get() {
		return $this->calendar->getBackend()->toVCalendar($this->calendar->projectFor($this->task), $this->task, $this->calendar->getComponent(), $this->calendar->withHierarchy())->serialize();
	}

	public function put($data) {
		if (!$this->canEdit()) {
			throw new Forbidden('Vous ne pouvez pas modifier les tâches de ce projet');
		}
		if (is_resource($data)) {
			$data = stream_get_contents($data);
		}
		try {
			$this->calendar->getBackend()->applyChange($this->task, $this->calendar->getUid(), (string)$data, $this->calendar->getComponent(), $this->calendar->withHierarchy());
		} catch (ForbiddenException|NotFoundException $e) {
			throw new Forbidden($e->getMessage());
		} catch (ValidationException|\InvalidArgumentException $e) {
			throw new BadRequest($e->getMessage());
		}
		$reloaded = $this->calendar->getBackend()->reloadTask((int)$this->task->getId());
		if ($reloaded !== null) {
			$this->task = $reloaded;
		}
		return $this->getETag();
	}

	public function getContentType() {
		return 'text/calendar; charset=utf-8';
	}

	public function getETag() {
		return $this->calendar->getBackend()->etag($this->task, $this->calendar->getComponent());
	}

	public function getSize() {
		return strlen($this->get());
	}

	/**
	 * Suppression depuis l'application Tâches (liste VTODO) pour les membres ; refusée depuis l'agenda.
	 */
	public function delete() {
		if ($this->calendar->getComponent() !== 'VTODO' || !$this->calendar->withHierarchy() || !$this->canEdit()) {
			throw new Forbidden('Supprimez la tâche depuis l\'application Gestion de projets');
		}
		try {
			$this->calendar->getBackend()->deleteTask((int)$this->task->getId(), $this->calendar->getUid());
		} catch (ForbiddenException|NotFoundException $e) {
			throw new Forbidden($e->getMessage());
		}
	}

	public function getName() {
		return $this->name;
	}

	public function setName($name) {
		throw new Forbidden('Renommage non pris en charge');
	}

	public function getLastModified() {
		return (int)$this->task->getUpdatedAt();
	}
}
