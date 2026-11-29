<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Notification;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\WebPushService;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IApp;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;

/**
 * Relaie les notifications de Gestion de projets aux appareils abonnés à la web-app (Web Push) : affectations,
 * retards, validations, automatisations, récapitulatif… avec un lien vers l'écran mobile de la tâche ou du projet.
 */
class PushApp implements IApp {
	public function __construct(
		private WebPushService $push,
		private IManager $manager,
		private IFactory $l10nFactory,
		private IUserManager $userManager,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function notify(INotification $notification): void {
		if ($notification->getApp() !== Application::APP_ID) {
			return;
		}
		$uid = $notification->getUser();
		try {
			$lang = $this->l10nFactory->getUserLanguage($this->userManager->get($uid));
			$prepared = $this->manager->prepare(clone $notification, $lang);
			$params = $notification->getSubjectParameters();
			$route = match ($notification->getObjectType()) {
				'task', 'request' => '/task/' . $notification->getObjectId(),
				'project' => '/project/' . $notification->getObjectId(),
				'timesheet' => '/me',
				default => !empty($params['projectId']) ? '/project/' . (int)$params['projectId'] : '/',
			};
			$this->push->sendToUser($uid, [
				'title' => $prepared->getParsedSubject(),
				'body' => $prepared->getParsedMessage(),
				'url' => $this->urlGenerator->linkToRoute('gestionprojets.page.mobile') . '#' . $route,
				'tag' => $notification->getObjectType() . '-' . $notification->getObjectId() . '-' . $notification->getSubject(),
			]);
		} catch (\Throwable $e) {
			$this->logger->info('Web Push : notification non relayée : ' . $e->getMessage());
		}
	}

	public function markProcessed(INotification $notification): void {
	}

	public function getCount(INotification $notification): int {
		return 0;
	}
}
