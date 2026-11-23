<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Service\CalendarService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Flux iCalendar public (protégé par jeton secret) pour l'abonnement depuis Agenda.
 */
class CalendarController extends Controller {
	public function __construct(
		IRequest $request,
		private ProjectMapper $projectMapper,
		private CalendarService $calendar,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function feed(string $token): Response {
		if (strlen($token) < 20) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		try {
			$project = $this->projectMapper->findByCalendarToken($token);
		} catch (\Throwable) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		$response = new DataDownloadResponse($this->calendar->generate($project), 'projet-' . $project->getId() . '.ics', 'text/calendar; charset=utf-8');
		$response->addHeader('Content-Disposition', 'inline; filename="projet-' . $project->getId() . '.ics"');
		return $response;
	}
}
