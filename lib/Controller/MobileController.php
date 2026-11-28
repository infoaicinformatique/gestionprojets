<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\WebPushService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Web-app mobile : manifeste, service worker et abonnements aux notifications push.
 */
class MobileController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private WebPushService $push,
		private IURLGenerator $urlGenerator,
		private IAppManager $appManager,
		private IL10N $l,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	/** Manifeste de la web-app (icône, nom, couleurs, page de démarrage) */
	#[PublicPage]
	#[NoCSRFRequired]
	public function manifest(): JSONResponse {
		$icon = fn (string $f) => $this->urlGenerator->imagePath(Application::APP_ID, $f);
		$start = $this->urlGenerator->linkToRoute('gestionprojets.page.mobile');
		$response = new JSONResponse([
			'id' => $start,
			'name' => 'Gestion de projets',
			'short_name' => 'Projets',
			'description' => 'Tâches, équipements et interventions sur le terrain',
			'start_url' => $start,
			'scope' => $start,
			'display' => 'standalone',
			'orientation' => 'portrait',
			'background_color' => '#ffffff',
			'theme_color' => '#0082c9',
			'lang' => 'fr',
			'icons' => [
				['src' => $icon('pwa-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
				['src' => $icon('pwa-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
				['src' => $icon('pwa-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
			],
			'shortcuts' => [
				['name' => 'Aujourd\'hui', 'url' => $start . '#/'],
				['name' => 'Scanner un équipement', 'url' => $start . '#/scan'],
			],
		]);
		$response->addHeader('Content-Type', 'application/manifest+json; charset=utf-8');
		$response->cacheFor(3600);
		return $response;
	}

	/** Service worker (servi par l'application pour que sa portée couvre la web-app) */
	#[PublicPage]
	#[NoCSRFRequired]
	public function serviceWorker(): DataDisplayResponse {
		$source = (string)file_get_contents(__DIR__ . '/../../templates/sw.js');
		$js = strtr($source, [
			'__VERSION__' => (string)$this->appManager->getAppVersion(Application::APP_ID),
			'__MOBILE_URL__' => $this->urlGenerator->linkToRoute('gestionprojets.page.mobile'),
			'__API_PREFIX__' => $this->urlGenerator->linkTo('', 'index.php') . '/apps/gestionprojets/api/',
			'__ICON__' => $this->urlGenerator->imagePath(Application::APP_ID, 'pwa-192.png'),
		]);
		$response = new DataDisplayResponse($js, Http::STATUS_OK, [
			'Content-Type' => 'application/javascript; charset=utf-8',
			'Cache-Control' => 'no-cache',
			'Service-Worker-Allowed' => $this->urlGenerator->linkToRoute('gestionprojets.page.mobile'),
		]);
		// Les requêtes faites par le service worker suivent la politique de son propre script
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedConnectDomain("'self'");
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	#[NoAdminRequired]
	public function pushState(): JSONResponse {
		return $this->handle(fn () => [
			'supported' => WebPushService::isSupported(),
			'publicKey' => WebPushService::isSupported() ? $this->push->publicKey() : null,
			'subscriptions' => $this->push->subscriptions($this->uid()),
		]);
	}

	#[NoAdminRequired]
	public function subscribe(array $subscription = []): JSONResponse {
		return $this->handle(fn () => $this->push->subscribe($this->uid(), $subscription, (string)$this->request->getHeader('User-Agent')));
	}

	#[NoAdminRequired]
	public function unsubscribe(string $endpoint = ''): JSONResponse {
		return $this->handle(function () use ($endpoint) {
			$this->push->unsubscribe($this->uid(), $endpoint);
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 600)]
	public function test(): JSONResponse {
		return $this->handle(fn () => ['sent' => $this->push->sendToUser($this->uid(), [
			'title' => $this->l->t('Gestion de projets'),
			'body' => $this->l->t('Les notifications fonctionnent sur cet appareil 👍'),
			'url' => $this->urlGenerator->linkToRoute('gestionprojets.page.mobile') . '#/me',
			'tag' => 'test',
		])]);
	}
}
