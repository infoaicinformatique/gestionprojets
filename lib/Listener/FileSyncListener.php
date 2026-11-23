<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Service\FileSyncService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeCopiedEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;

/**
 * Suivi des fichiers déposés, déplacés ou supprimés dans les dossiers de projet.
 *
 * @template-implements IEventListener<Event>
 */
class FileSyncListener implements IEventListener {
	public function __construct(
		private FileSyncService $sync,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof NodeCreatedEvent) {
			$this->sync->created($event->getNode());
		} elseif ($event instanceof NodeCopiedEvent) {
			$this->sync->created($event->getTarget());
		} elseif ($event instanceof NodeRenamedEvent) {
			$this->sync->moved($event->getSource(), $event->getTarget());
		} elseif ($event instanceof NodeDeletedEvent) {
			$this->sync->deleted($event->getNode());
		}
	}
}
