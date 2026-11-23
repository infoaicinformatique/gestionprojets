<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Db\MemberMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;

/**
 * @template-implements IEventListener<GroupDeletedEvent>
 */
class GroupDeletedListener implements IEventListener {
	public function __construct(
		private MemberMapper $memberMapper,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof GroupDeletedEvent) {
			return;
		}
		foreach ($this->memberMapper->findByPrincipal('group', $event->getGroup()->getGID()) as $m) {
			$this->memberMapper->delete($m);
		}
	}
}
