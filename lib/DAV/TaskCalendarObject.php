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
		private ProjectCalendar $calendar,
		private string $name,
		private Task $task,
	) {
	}

	public function getOwner() {
		return null;
	}

	public function getGroup() {
		return null;
	}

	public function getACL() {
		return $this->calendar->getACL();
	}

	public function setACL(array $acl) {
		throw new Forbidden('Modification des droits non prise en charge');
	}

	public function getSupportedPrivilegeSet() {
		return null;
	}

	public function get() {
		return $this->calendar->getBackend()->toVCalendar($this->calendar->getProject(), $this->task)->serialize();
	}

	public function put($data) {
		if (!$this->calendar->canEdit()) {
			throw new Forbidden('Vous ne pouvez pas modifier les tâches de ce projet');
		}
		if (is_resource($data)) {
			$data = stream_get_contents($data);
		}
		try {
			$this->calendar->getBackend()->applyChange($this->task, $this->calendar->getUid(), (string)$data);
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
		return $this->calendar->getBackend()->etag($this->task);
	}

	public function getSize() {
		return strlen($this->get());
	}

	public function delete() {
		throw new Forbidden('Supprimez la tâche depuis l\'application Gestion de projets');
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
