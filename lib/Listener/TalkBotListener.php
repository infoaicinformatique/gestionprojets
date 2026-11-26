<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Service\TalkCommandService;
use OCA\GestionProjets\Service\TalkService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Messages des conversations où le bot « Gestion de projets » est actif (événement BotInvokeEvent de Talk,
 * écouté par nom de classe : Talk est facultatif) : réponse aux commandes.
 *
 * @template-implements IEventListener<Event>
 */
class TalkBotListener implements IEventListener {
	public const EVENT = 'OCA\Talk\Events\BotInvokeEvent';

	public function __construct(
		private TalkCommandService $commands,
	) {
	}

	public function handle(Event $event): void {
		if (!method_exists($event, 'getBotUrl') || !method_exists($event, 'getMessage') || !method_exists($event, 'addAnswer')) {
			return;
		}
		if ($event->getBotUrl() !== TalkService::BOT_URL) {
			// Bot déclaré en webhook (Talk 20) : messages reçus par TalkController::webhook
			return;
		}
		$answer = $this->commands->handle($event->getMessage());
		if ($answer !== null) {
			$event->addAnswer($answer, true);
		}
	}
}
