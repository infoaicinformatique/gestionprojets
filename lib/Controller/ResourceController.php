<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ResourceService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class ResourceController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ResourceService $resources,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(): JSONResponse {
		return $this->handle(function () {
			$this->uid();
			return $this->resources->list();
		});
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		return $this->handle(fn () => $this->resources->serialize($this->resources->create($this->uid(), $this->input())), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		return $this->handle(fn () => $this->resources->serialize($this->resources->update($id, $this->uid(), $this->input())));
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->resources->delete($id, $this->uid());
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	public function workload(string $from = '', string $to = '', ?int $projectId = null): JSONResponse {
		// Sans période : le mois en cours et les deux suivants
		$from = $from !== '' ? $from : date('Y-m-01');
		$to = $to !== '' ? $to : date('Y-m-t', (int)strtotime('+2 months', (int)strtotime(date('Y-m-01'))));
		return $this->handle(fn () => $this->resources->workload($this->uid(), $from, $to, $projectId));
	}
}
