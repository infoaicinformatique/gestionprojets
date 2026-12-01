<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\EventService;
use OCA\GestionProjets\Service\PermissionService;
use OCA\GestionProjets\Service\ProjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class ProjectController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ProjectService $projects,
		private PermissionService $permissions,
		private EventService $events,
		private \OCA\GestionProjets\Service\MeetingService $meetings,
		private \OCA\GestionProjets\Service\CollectiveStatusService $collectiveStatus,
		private \OCP\IURLGenerator $urlGenerator,
		private \OCA\GestionProjets\Service\RequestFollowupService $requests,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(): JSONResponse {
		return $this->handle(fn () => $this->projects->listForUser($this->uid()));
	}

	#[NoAdminRequired]
	public function show(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->getDetail($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		return $this->handle(function () {
			$project = $this->projects->create($this->uid(), $this->input());
			return $this->projects->getDetail((int)$project->getId(), $this->uid());
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->projects->update($id, $this->uid(), $this->input());
			return $this->projects->getDetail($id, $this->uid());
		});
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->projects->delete($id, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function stats(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->getStats($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function duplicate(int $id, string $name = '', int $shiftDays = 0): JSONResponse {
		return $this->handle(function () use ($id, $name, $shiftDays) {
			$copy = $this->projects->duplicate($id, $this->uid(), $name !== '' ? $name : 'Copie', $shiftDays);
			return $this->projects->getDetail((int)$copy->getId(), $this->uid());
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function templates(): JSONResponse {
		return $this->handle(fn () => $this->projects->templates($this->uid()));
	}

	#[NoAdminRequired]
	public function saveTemplate(int $id, string $name = ''): JSONResponse {
		return $this->handle(function () use ($id, $name) {
			$t = $this->projects->saveAsTemplate($id, $this->uid(), $name !== '' ? $name : 'Modèle');
			return ['id' => (int)$t->getId(), 'name' => $t->getName()];
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function fromTemplate(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$copy = $this->projects->fromTemplate($id, $this->uid(), $this->input());
			return $this->projects->getDetail((int)$copy->getId(), $this->uid());
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function talk(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->createTalkRoom($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function matrix(int $id, ?string $room = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setupMatrixRoom($id, $this->uid(), $room));
	}

	#[NoAdminRequired]
	public function mattermost(int $id, ?string $channel = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setupMattermostChannel($id, $this->uid(), $channel));
	}

	#[NoAdminRequired]
	public function unlinkMattermost(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->unlinkMattermostChannel($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function rocketchat(int $id, ?string $room = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setupRocketchatRoom($id, $this->uid(), $room));
	}

	#[NoAdminRequired]
	public function unlinkRocketchat(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->unlinkRocketchatRoom($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function matrixWidget(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->addMatrixWidget($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function regenerateWidget(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->regenerateWidgetToken($id, $this->uid()));
	}

	/**
	 * Demandes reçues par le formulaire du projet (Forms).
	 */
	#[NoAdminRequired]
	public function requests(int $id): JSONResponse {
		return $this->handle(fn () => $this->requests->list($id, $this->uid()));
	}

	/**
	 * Met à jour tout de suite la page « Suivi du projet » du collectif.
	 */
	#[NoAdminRequired]
	public function collectiveStatusPage(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$project = $this->permissions->requireRole($id, $this->uid(), PermissionService::ROLE_MEMBER);
			if (!$project->getCollectiveId() || !$this->collectiveStatus->isEnabled()) {
				throw new \OCA\GestionProjets\Exception\ValidationException('Aucun collectif associé au projet, ou page de suivi désactivée');
			}
			$this->collectiveStatus->update($project, true);
			return ['url' => $this->urlGenerator->getAbsoluteURL('/index.php/apps/collectives/' . rawurlencode((string)$project->getCollectivePath())
				. '/' . rawurlencode(\OCA\GestionProjets\Service\CollectiveStatusService::PAGE))];
		});
	}

	#[NoAdminRequired]
	public function deck(int $id, ?int $boardId = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setDeckBoard($id, $this->uid(), $boardId));
	}

	#[NoAdminRequired]
	public function collective(int $id, ?int $collectiveId = null, ?string $path = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setCollective($id, $this->uid(), $collectiveId, $path));
	}

	#[NoAdminRequired]
	public function form(int $id, ?int $formId = null, ?string $hash = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setForm($id, $this->uid(), $formId, $hash));
	}

	#[NoAdminRequired]
	public function photos(int $id, ?string $album = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setPhotosAlbum($id, $this->uid(), $album));
	}

	/**
	 * @param list<array{url?: string, title?: string}> $feeds
	 */
	#[NoAdminRequired]
	public function newsFeeds(int $id, array $feeds = []): JSONResponse {
		return $this->handle(fn () => $this->projects->setNewsFeeds($id, $this->uid(), $feeds));
	}

	#[NoAdminRequired]
	public function meetings(int $id): JSONResponse {
		return $this->handle(fn () => $this->meetings->upcoming($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function createMeeting(int $id): JSONResponse {
		return $this->handle(fn () => $this->meetings->create($id, $this->uid(), $this->request->getParams()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function createMap(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->createMap($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function unlinkMap(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->unlinkMap($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function places(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->getPlaces($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function polls(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->getPolls($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function bookmarks(int $id, ?int $folderId = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setBookmarks($id, $this->uid(), $folderId));
	}

	#[NoAdminRequired]
	public function cospend(int $id, ?string $cospendId = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setCospend($id, $this->uid(), $cospendId));
	}

	#[NoAdminRequired]
	public function team(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->getTeamUsers($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function expenses(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->getExpenses($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function table(int $id, ?int $tableId = null): JSONResponse {
		return $this->handle(fn () => $this->projects->setTable($id, $this->uid(), $tableId));
	}

	#[NoAdminRequired]
	public function unlinkMatrix(int $id): JSONResponse {
		return $this->handle(fn () => $this->projects->unlinkMatrixRoom($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function regenerateCalendar(int $id): JSONResponse {
		return $this->handle(fn () => ['calendarUrl' => $this->projects->regenerateCalendarToken($id, $this->uid())]);
	}

	/**
	 * Timeline d'activité du projet (ou d'une tâche).
	 */
	#[NoAdminRequired]
	public function events(int $id, ?int $taskId = null, ?int $before = null, int $limit = 50): JSONResponse {
		return $this->handle(function () use ($id, $taskId, $before, $limit) {
			$this->permissions->requireRole($id, $this->uid());
			return $this->events->list($id, $taskId, $before, $limit);
		});
	}
}
