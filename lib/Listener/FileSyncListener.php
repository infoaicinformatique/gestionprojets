<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Service\FileSyncService;
use OCA\GestionProjets\Service\NoteSyncService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeCopiedEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;

/**
 * Suivi des fichiers déposés, déplacés ou supprimés dans les dossiers de projet, et des textes qui citent des tâches.
 *
 * @template-implements IEventListener<Event>
 */
class FileSyncListener implements IEventListener {
	public function __construct(
		private FileSyncService $sync,
		private NoteSyncService $notes,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof NodeCreatedEvent) {
			$this->sync->created($event->getNode());
		} elseif ($event instanceof NodeCopiedEvent) {
			$this->sync->created($event->getTarget());
		} elseif ($event instanceof NodeRenamedEvent) {
			$this->sync->moved($event->getSource(), $event->getTarget());
		} elseif ($event instanceof NodeWrittenEvent) {
			// Notes, pages Collectives, documents : cases à cocher des tâches citées
			$node = $event->getNode();
			if ($node instanceof File) {
				$this->notes->written($node);
			}
		} elseif ($event instanceof NodeDeletedEvent) {
			$this->sync->deleted($event->getNode());
			$this->notes->deleted((int)$event->getNode()->getId());
		}
	}
}
