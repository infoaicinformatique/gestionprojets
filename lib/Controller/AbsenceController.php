<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\AbsenceService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class AbsenceController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private AbsenceService $absences,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(string $from, string $to, string $users = ''): JSONResponse {
		$ids = $users !== '' ? array_values(array_filter(explode(',', $users))) : null;
		return $this->handle(fn () => $this->absences->list($this->uid(), $from, $to, $ids));
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		return $this->handle(fn () => $this->absences->create($this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $absenceId): JSONResponse {
		return $this->handle(fn () => $this->absences->update($absenceId, $this->uid(), $this->input()));
	}

	#[NoAdminRequired]
	public function destroy(int $absenceId): JSONResponse {
		return $this->handle(function () use ($absenceId) {
			$this->absences->delete($absenceId, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function availability(int $id, string $from, string $to): JSONResponse {
		return $this->handle(fn () => $this->absences->availability($id, $this->uid(), $from, $to));
	}

	#[NoAdminRequired]
	public function calendar(): JSONResponse {
		return $this->handle(fn () => $this->absences->calendarSettings($this->uid()));
	}

	#[NoAdminRequired]
	public function saveCalendar(string $calendar = ''): JSONResponse {
		return $this->handle(fn () => $this->absences->saveCalendar($this->uid(), $calendar));
	}

	#[NoAdminRequired]
	public function import(): JSONResponse {
		return $this->handle(fn () => ['imported' => $this->absences->import($this->uid())] + $this->absences->calendarSettings($this->uid()));
	}
}
