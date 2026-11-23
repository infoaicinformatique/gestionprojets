<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\ProjectService;
use OCA\GestionProjets\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

/**
 * Widget de synthèse d'un projet, en lecture seule, destiné à être épinglé dans un salon Element / Matrix.
 *
 * Il est accessible par un jeton secret (et non par la session Nextcloud) car les navigateurs n'envoient pas
 * les cookies de session dans une iframe affichée par un autre site (Element sur un autre domaine, Element Desktop).
 */
class WidgetController extends Controller {
	public function __construct(
		IRequest $request,
		private ProjectMapper $projectMapper,
		private ProjectService $projects,
		private SettingsService $settings,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function show(string $token): TemplateResponse {
		$project = null;
		if (strlen($token) >= 20 && $this->settings->get('matrix_widget')) {
			try {
				$project = $this->projectMapper->findByWidgetToken($token);
			} catch (\Throwable) {
			}
		}
		if ($project === null) {
			$response = new TemplateResponse(Application::APP_ID, 'widget', ['notFound' => true], TemplateResponse::RENDER_AS_BLANK, Http::STATUS_NOT_FOUND);
		} else {
			$response = new TemplateResponse(Application::APP_ID, 'widget', $this->projects->widgetData($project), TemplateResponse::RENDER_AS_BLANK);
		}
		// Autorise l'affichage dans Element (web sur n'importe quel domaine, Element Desktop via vector://)
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameAncestorDomain('*');
		$csp->addAllowedFrameAncestorDomain('vector:');
		$response->setContentSecurityPolicy($csp);
		$response->addHeader('Cache-Control', 'no-store');
		$response->addHeader('Referrer-Policy', 'no-referrer');
		return $response;
	}
}
