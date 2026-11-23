<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Listener;

use OCA\GestionProjets\Service\FormService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Écoute OCA\Forms\Events\FormSubmittedEvent (application Formulaires, si installée).
 *
 * @template-implements IEventListener<Event>
 */
class FormSubmittedListener implements IEventListener {
	public const EVENT = 'OCA\\Forms\\Events\\FormSubmittedEvent';

	public function __construct(
		private FormService $forms,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (get_class($event) !== self::EVENT || !method_exists($event, 'getWebhookSerializable')) {
			return;
		}
		try {
			/** @var array{form: array, submission: array} $data */
			$data = $event->getWebhookSerializable();
			$form = $data['form'] ?? [];
			$submission = $data['submission'] ?? [];
			if (empty($form['id']) || empty($submission['id'])) {
				return;
			}
			$this->forms->handleSubmission((int)$form['id'], (string)($form['title'] ?? ''), (int)$submission['id'],
				(string)($submission['userId'] ?? ''));
		} catch (\Throwable $e) {
			$this->logger->error('Traitement de la réponse au formulaire impossible : ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
