<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Service\TablesSyncService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Lignes de la table de suivi modifiées dans Tables (application facultative : classes référencées par leur nom).
 *
 * @template-implements IEventListener<Event>
 */
class TablesRowListener implements IEventListener {
	public const ADDED = 'OCA\\Tables\\Event\\RowAddedEvent';
	public const UPDATED = 'OCA\\Tables\\Event\\RowUpdatedEvent';
	public const DELETED = 'OCA\\Tables\\Event\\RowDeletedEvent';

	public function __construct(
		private TablesSyncService $sync,
	) {
	}

	public function handle(Event $event): void {
		if (!method_exists($event, 'getRow')) {
			return;
		}
		$kind = match (get_class($event)) {
			self::ADDED => 'added',
			self::DELETED => 'deleted',
			default => 'updated',
		};
		$this->sync->handle($event->getRow(), $kind);
	}
}
