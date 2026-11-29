<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\ResourceService;
use OCA\GestionProjets\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Talk\IBroker;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IInitialState $initialState,
		private SettingsService $settings,
		private ResourceService $resources,
		private IUserSession $userSession,
		private IBroker $talkBroker,
		private \OCP\App\IAppManager $appManager,
		private \OCP\EventDispatcher\IEventDispatcher $dispatcher,
		private \OCA\GestionProjets\Service\TagService $tags,
		private \OCP\IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$uid = $this->userSession->getUser()?->getUID() ?? '';
		$settings = $this->settings->getAll();
		$this->initialState->provideInitialState('config', [
			'canCreateProjects' => $this->settings->canCreateProjects($uid),
			'canManageResources' => $this->resources->canManage($uid),
			'currency' => $settings['currency'],
			'hoursPerDay' => $settings['hours_per_day'],
			'workingDays' => $settings['working_days'],
			'talkEnabled' => $settings['enable_talk'] && $this->talkBroker->hasBackend(),
			'matrixEnabled' => (bool)$settings['matrix_enabled'],
			'mattermostEnabled' => (bool)$settings['mattermost_enabled'],
			'rocketchatEnabled' => (bool)$settings['rocketchat_enabled'],
			'deckEnabled' => $settings['deck_integration'] && $this->appManager->isEnabledForUser('deck'),
			'calendarEnabled' => (bool)$settings['calendar_integration'],
			'collectivesStatusPage' => $settings['collectives_integration'] && $settings['collectives_status_page'] && $this->appManager->isEnabledForUser('collectives'),
			'collectivesEnabled' => $settings['collectives_integration'] && $this->appManager->isEnabledForUser('collectives')
				&& $this->appManager->isEnabledForUser('circles'),
			'collectivesPages' => $settings['collectives_pages'],
			'tasksEnabled' => $settings['calendar_integration'] && $settings['tasks_integration'],
			'tasksAppEnabled' => $this->appManager->isEnabledForUser('tasks'),
			'notesEnabled' => $settings['notes_integration'] && $this->appManager->isEnabledForUser('notes'),
			'photosEnabled' => $settings['photos_integration'] && $this->appManager->isEnabledForUser('photos'),
			'analyticsEnabled' => $settings['analytics_integration'] && $this->appManager->isEnabledForUser('analytics'),
			'recognizeEnabled' => $this->tags->recognizeInstalled() && $this->appManager->isEnabledForUser('recognize'),
			'recognizeTagging' => $this->tags->recognizeTagging(),
			'newsEnabled' => $settings['news_integration'] && $this->appManager->isEnabledForUser('news'),
			'whiteboardEnabled' => $settings['whiteboard_integration'] && $this->appManager->isEnabledForUser('whiteboard'),
			'contactsAddressbook' => (bool)$settings['contacts_addressbook'],
			'meetingsEnabled' => (bool)$settings['meetings_integration'],
			'mapsEnabled' => $settings['maps_integration'] && $this->appManager->isEnabledForUser('maps'),
			'pollsEnabled' => $settings['polls_integration'] && $this->appManager->isEnabledForUser('polls'),
			'bookmarksEnabled' => $settings['bookmarks_integration'] && $this->appManager->isEnabledForUser('bookmarks'),
			'passwordsEnabled' => $settings['passwords_integration'] && $this->appManager->isEnabledForUser('passwords'),
			'cospendEnabled' => $settings['cospend_integration'] && $this->appManager->isEnabledForUser('cospend'),
			'textEnabled' => $settings['text_integration'] && $this->appManager->isEnabledForUser('text'),
			'mailEnabled' => $this->appManager->isEnabledForUser('mail'),
			'webmailEnabled' => $this->appManager->isEnabledForUser('webmail'),
			'contactsEnabled' => $this->appManager->isEnabledForUser('contacts'),
			'formsEnabled' => $settings['forms_integration'] && $this->appManager->isEnabledForUser('forms'),
			'tablesEnabled' => $settings['tables_integration'] && $this->appManager->isEnabledForUser('tables'),
			'calendarAppEnabled' => $this->appManager->isEnabledForUser('calendar'),
		]);
		// Visionneuse (images, PDF, vidéos, documents) et éditeur riche de l'application Text, s'ils sont installés
		foreach (['OCA\\Viewer\\Event\\LoadViewer', 'OCA\\Text\\Event\\LoadEditor'] as $eventClass) {
			if (class_exists($eventClass)) {
				$this->dispatcher->dispatchTyped(new $eventClass());
			}
		}
		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		$response = new TemplateResponse(Application::APP_ID, 'main');
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain('data:');
		$csp->addAllowedImageDomain('blob:');
		// Recherche d'adresse pour la carte du projet (même service que l'application Maps)
		$csp->addAllowedConnectDomain('https://nominatim.openstreetmap.org');
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function project(int $id): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function projectView(int $id, string $view): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function task(int $id, int $taskId): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function section(string $section): TemplateResponse {
		return $this->index();
	}

	/**
	 * Web-app mobile (à installer sur l'écran d'accueil du téléphone) : page sans l'en-tête de Nextcloud, avec son
	 * manifeste, ses icônes et son service worker (hors connexion, notifications push).
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function mobile(): TemplateResponse {
		$uid = $this->userSession->getUser()?->getUID() ?? '';
		$push = \OCP\Server::get(\OCA\GestionProjets\Service\WebPushService::class);
		$this->initialState->provideInitialState('mobile', [
			'uid' => $uid,
			'displayName' => $this->userSession->getUser()?->getDisplayName() ?? $uid,
			'version' => $this->appManager->getAppVersion(Application::APP_ID),
			'canCreateProjects' => $this->settings->canCreateProjects($uid),
			'canManageResources' => $this->resources->canManage($uid),
			'pushSupported' => \OCA\GestionProjets\Service\WebPushService::isSupported(),
			'vapidKey' => \OCA\GestionProjets\Service\WebPushService::isSupported() ? $push->publicKey() : '',
			'swUrl' => $this->urlGenerator->linkToRoute('gestionprojets.mobile.serviceWorker'),
			'desktopUrl' => $this->urlGenerator->linkToRoute('gestionprojets.page.index'),
			'logoutUrl' => $this->urlGenerator->linkToRoute('core.login.logout', ['requesttoken' => \OCP\Util::callRegister()]),
			'hoursPerDay' => $this->settings->get('hours_per_day'),
		]);
		$icon = fn (string $f) => $this->urlGenerator->imagePath(Application::APP_ID, $f);
		Util::addHeader('link', ['rel' => 'manifest', 'href' => $this->urlGenerator->linkToRoute('gestionprojets.mobile.manifest'), 'crossorigin' => 'use-credentials']);
		Util::addHeader('link', ['rel' => 'apple-touch-icon', 'href' => $icon('pwa-180.png')]);
		Util::addHeader('meta', ['name' => 'apple-mobile-web-app-capable', 'content' => 'yes']);
		Util::addHeader('meta', ['name' => 'mobile-web-app-capable', 'content' => 'yes']);
		Util::addHeader('meta', ['name' => 'apple-mobile-web-app-status-bar-style', 'content' => 'default']);
		Util::addHeader('meta', ['name' => 'apple-mobile-web-app-title', 'content' => 'Projets']);
		Util::addHeader('meta', ['name' => 'theme-color', 'content' => '#0082c9']);
		Util::addHeader('meta', ['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1, viewport-fit=cover']);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-mobile');
		$response = new TemplateResponse(Application::APP_ID, 'mobile', [], TemplateResponse::RENDER_AS_BASE);
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain('data:');
		$csp->addAllowedImageDomain('blob:');
		$csp->addAllowedMediaDomain('blob:');
		$csp->addAllowedWorkerSrcDomain("'self'");
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	/** Fiche d'un équipement ouverte depuis son QR code */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function equipment(string $token): TemplateResponse|RedirectResponse {
		// Scanné avec l'appareil photo d'un téléphone : fiche de la web-app mobile
		$ua = (string)$this->request->getHeader('User-Agent');
		if ($this->request->getParam('desktop') === null && preg_match('/iPhone|iPod|Android.*Mobile|Mobile.*Firefox/i', $ua) === 1
			&& preg_match('/^[A-Za-z0-9_-]+$/', $token) === 1) {
			return new RedirectResponse($this->urlGenerator->linkToRoute('gestionprojets.page.mobile') . '#/eq/' . $token);
		}
		return $this->index();
	}
}
