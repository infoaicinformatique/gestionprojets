<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Circuit de validation : une tâche peut avoir un validateur. La passer « En revue » lui demande sa décision ;
 * seul le validateur peut la terminer (approbation) ou la renvoyer « En cours » avec un motif (refus).
 */
class ApprovalService {
	public function __construct(
		private TaskMapper $taskMapper,
		private AssignmentMapper $assignmentMapper,
		private ResourceService $resources,
		private PermissionService $permissions,
		private NotificationService $notifications,
		private EventService $events,
		private ITimeFactory $time,
	) {
	}

	/**
	 * Refuse de terminer une tâche soumise à validation tant que son validateur ne l'a pas approuvée.
	 */
	public static function guard(Task $task, string $userId, array $input): void {
		$approver = $task->getApprover();
		if (!$approver || $userId === $approver || $task->getApprovalStatus() === 'approved' || $task->getStatus() === 'done') {
			return;
		}
		$closing = ($input['status'] ?? null) === 'done'
			|| (array_key_exists('progress', $input) && (int)$input['progress'] >= 100 && !array_key_exists('status', $input));
		if ($closing) {
			throw new ForbiddenException('Cette tâche doit être approuvée par son validateur : passez-la « En revue » pour lui demander sa décision');
		}
	}

	/**
	 * Le statut de la tâche a changé (TaskService::update) : demande de validation, ou retrait de la demande.
	 */
	public function statusChanged(Project $project, Task $task, string $before, string $userId): void {
		$approver = $task->getApprover();
		if (!$approver) {
			return;
		}
		$status = (string)$task->getStatus();
		if ($status === 'review' && $task->getApprovalStatus() !== 'pending') {
			$task->setApprovalStatus('pending');
			$task->setApprovalComment(null);
			$this->taskMapper->update($task);
			$this->events->log($project, $task, $userId, 'approval_requested', ['approver' => $approver]);
			$this->notifications->notify([$approver], 'approval_requested', $project, $task, $userId);
		} elseif ($before === 'review' && $status !== 'done' && $task->getApprovalStatus() === 'pending') {
			// Demande retirée (tâche remise en cours avant la décision)
			$task->setApprovalStatus(null);
			$this->taskMapper->update($task);
		} elseif ($before === 'done' && $status !== 'done' && $task->getApprovalStatus() === 'approved') {
			// Tâche rouverte : une nouvelle validation sera nécessaire
			$task->setApprovalStatus(null);
			$this->taskMapper->update($task);
		}
	}

	/**
	 * Décision du validateur : « approve » termine la tâche, « reject » la renvoie en cours avec un motif.
	 */
	public function decide(int $taskId, string $userId, string $decision, string $comment): array {
		$task = $this->taskMapper->find($taskId);
		$project = $this->permissions->requireRole((int)$task->getProjectId(), $userId);
		if ($task->getApprover() !== $userId) {
			throw new ForbiddenException('Seul le validateur de la tâche peut l\'approuver ou la refuser');
		}
		if (!in_array($decision, ['approve', 'reject'], true)) {
			throw new ValidationException('Décision inconnue');
		}
		$comment = trim($comment);
		if ($decision === 'reject' && $comment === '') {
			throw new ValidationException('Indiquez le motif du refus');
		}
		$tasks = \OCP\Server::get(TaskService::class);
		$task->setApprovalStatus($decision === 'approve' ? 'approved' : 'rejected');
		$task->setApprovalComment($comment !== '' ? mb_substr($comment, 0, 2000) : null);
		$task->setApprovalBy($userId);
		$task->setApprovalAt($this->time->getTime());
		$this->taskMapper->update($task);
		$result = $tasks->update($taskId, $userId, ['status' => $decision === 'approve' ? 'done' : 'in_progress']);
		if ($decision === 'reject') {
			// Le passage « En cours » ne doit pas effacer le refus
			$task = $this->taskMapper->find($taskId);
			$task->setApprovalStatus('rejected');
			$task->setApprovalComment(mb_substr($comment, 0, 2000));
			$this->taskMapper->update($task);
		}
		$action = $decision === 'approve' ? 'task_approved' : 'task_rejected';
		$this->events->log($project, $task, $userId, $action, ['comment' => $comment]);
		$this->notifications->notify($this->people($task), $action, $project, $task, $userId, ['comment' => $comment]);
		return $tasks->getDetail($taskId, $userId) + ['shifted' => $result['shifted'] ?? []];
	}

	/** @return string[] personnes à prévenir de la décision : personnes affectées et auteur de la tâche */
	private function people(Task $task): array {
		$uids = [];
		foreach ($this->assignmentMapper->findBy('task_id', (int)$task->getId()) as $a) {
			try {
				$uid = $this->resources->get((int)$a->getResourceId())->getUserId();
			} catch (\Throwable) {
				$uid = null;
			}
			if ($uid) {
				$uids[] = (string)$uid;
			}
		}
		if ($task->getCreatedBy()) {
			$uids[] = (string)$task->getCreatedBy();
		}
		return array_values(array_unique($uids));
	}

	/**
	 * Tâches en attente de la décision de l'utilisateur, tous projets confondus.
	 *
	 * @return Task[]
	 */
	public function pendingFor(string $userId): array {
		return array_values(array_filter($this->taskMapper->findBy('approver', $userId),
			static fn (Task $t) => $t->getApprovalStatus() === 'pending'));
	}
}
