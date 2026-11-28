<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\RuleService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class RuleController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private RuleService $rules,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id): JSONResponse {
		return $this->handle(fn () => $this->rules->list($id, $this->uid()));
	}

	#[NoAdminRequired]
	public function create(int $id): JSONResponse {
		return $this->handle(fn () => $this->rules->save($id, $this->uid(), $this->input()), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function update(int $id, int $ruleId): JSONResponse {
		return $this->handle(fn () => $this->rules->save($id, $this->uid(), $this->input(), $ruleId));
	}

	#[NoAdminRequired]
	public function destroy(int $id, int $ruleId): JSONResponse {
		return $this->handle(function () use ($id, $ruleId) {
			$this->rules->delete($id, $ruleId, $this->uid());
			return ['status' => 'ok'];
		});
	}
}
