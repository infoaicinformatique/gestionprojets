<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\ApprovalService;
use OCA\GestionProjets\Service\TaskService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Décisions de validation des tâches.
 */
class ApprovalController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ApprovalService $approvals,
		private TaskService $tasks,
		private \OCA\GestionProjets\Db\ProjectMapper $projects,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function decide(int $taskId, string $decision = '', string $comment = ''): JSONResponse {
		return $this->handle(fn () => $this->approvals->decide($taskId, $this->uid(), $decision, $comment));
	}

	/**
	 * Tâches qui attendent ma décision, tous projets confondus.
	 */
	#[NoAdminRequired]
	public function pending(): JSONResponse {
		return $this->handle(function () {
			$out = [];
			foreach ($this->approvals->pendingFor($this->uid()) as $t) {
				try {
					$p = $this->projects->find((int)$t->getProjectId());
					$out[] = $this->tasks->getDetail((int)$t->getId(), $this->uid())
						+ ['projectName' => $p->getName(), 'projectColor' => $p->getColor()];
				} catch (\Throwable) {
					// Plus membre du projet : ignorée
				}
			}
			return $out;
		});
	}
}
