<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Service\DeckSyncService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Événements des cartes Deck (application facultative : classes référencées par leur nom).
 *
 * @template-implements IEventListener<Event>
 */
class DeckCardListener implements IEventListener {
	public const CREATED = 'OCA\\Deck\\Event\\CardCreatedEvent';
	public const UPDATED = 'OCA\\Deck\\Event\\CardUpdatedEvent';
	public const DELETED = 'OCA\\Deck\\Event\\CardDeletedEvent';

	public function __construct(
		private DeckSyncService $sync,
	) {
	}

	public function handle(Event $event): void {
		if (!method_exists($event, 'getCard')) {
			return;
		}
		$kind = match (get_class($event)) {
			self::CREATED => 'created',
			self::DELETED => 'deleted',
			default => 'updated',
		};
		// Affectations et étiquettes : événement sans état précédent de la carte
		$assignment = $kind === 'updated' && method_exists($event, 'getCardBefore') && $event->getCardBefore() === null;
		$this->sync->handle($event->getCard(), $kind, $assignment);
	}
}
