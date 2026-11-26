<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\Risk;
use OCA\GestionProjets\Db\RiskMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Registre des risques (et problèmes : risques survenus) d'un projet.
 *
 * Criticité = probabilité × impact (1 à 5 chacun) : faible (1-3), moyenne (4-7), élevée (8-14), critique (15-25).
 */
class RiskService {
	public const CATEGORIES = ['technical', 'schedule', 'budget', 'resources', 'quality', 'external', 'legal', 'other'];
	/** open : identifié ; mitigating : traitement en cours ; occurred : survenu (problème) ; closed : clos */
	public const STATUSES = ['open', 'mitigating', 'occurred', 'closed'];
	/** Stratégies de réponse : éviter, réduire, transférer, accepter */
	public const STRATEGIES = ['avoid', 'reduce', 'transfer', 'accept'];
	public const LEVEL_LABELS = ['low' => 'faible', 'medium' => 'moyenne', 'high' => 'élevée', 'critical' => 'critique'];

	public function __construct(
		private RiskMapper $risks,
		private MemberMapper $memberMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private EventService $events,
		private NotificationService $notifications,
		private ITimeFactory $time,
	) {
	}

	public static function score(int $probability, int $impact): int {
		return max(1, min(5, $probability)) * max(1, min(5, $impact));
	}

	public static function level(int $score): string {
		return match (true) {
			$score >= 15 => 'critical',
			$score >= 8 => 'high',
			$score >= 4 => 'medium',
			default => 'low',
		};
	}

	public function serialize(Risk $r, string $today = ''): array {
		$score = self::score((int)$r->getProbability(), (int)$r->getImpact());
		$open = in_array($r->getStatus(), ['open', 'mitigating'], true);
		return $r->jsonSerialize() + [
			'score' => $score,
			'level' => self::level($score),
			'ownerName' => $r->getOwner() ? $this->principals->getUserDisplayName($r->getOwner()) : null,
			'reviewDue' => $open && $r->getReviewDate() && $today !== '' && $r->getReviewDate() <= $today,
		];
	}

	/**
	 * Registre du projet, du plus critique au moins critique (risques clos à la fin), et matrice 5 × 5 des risques ouverts.
	 */
	public function list(int $projectId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		$today = $this->time->getDateTime()->format('Y-m-d');
		$items = array_map(fn (Risk $r) => $this->serialize($r, $today), $this->risks->findBy('project_id', $projectId));
		usort($items, static function ($a, $b) {
			$ca = in_array($a['status'], ['closed'], true);
			$cb = in_array($b['status'], ['closed'], true);
			return [$ca, -$a['score'], $a['id']] <=> [$cb, -$b['score'], $b['id']];
		});
		return ['risks' => $items] + self::summary($items);
	}

	/**
	 * Matrice probabilité × impact des risques ouverts, et décompte par criticité.
	 *
	 * @param list<array{status: string, probability: int, impact: int, level: string, reviewDue?: bool}> $items
	 * @return array{matrix: array<int, array<int, int>>, counts: array<string, int>, occurred: int, reviewDue: int}
	 */
	public static function summary(array $items): array {
		$matrix = [];
		for ($p = 1; $p <= 5; $p++) {
			$matrix[$p] = array_fill(1, 5, 0);
		}
		$counts = ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
		$occurred = $reviewDue = 0;
		foreach ($items as $r) {
			if ($r['status'] === 'occurred') {
				$occurred++;
			}
			if (!in_array($r['status'], ['open', 'mitigating'], true)) {
				continue;
			}
			$matrix[(int)$r['probability']][(int)$r['impact']]++;
			$counts[$r['level']]++;
			if (!empty($r['reviewDue'])) {
				$reviewDue++;
			}
		}
		return ['matrix' => $matrix, 'counts' => $counts, 'occurred' => $occurred, 'reviewDue' => $reviewDue];
	}

	public function create(int $projectId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		$risk = new Risk();
		$risk->setProjectId($projectId);
		$risk->setCreatedBy($userId);
		$risk->setCreatedAt($this->time->getTime());
		$risk->setStatus('open');
		$risk->setCategory('other');
		$risk->setProbability(3);
		$risk->setImpact(3);
		$this->apply($project, $risk, $input);
		$risk->setUpdatedAt($this->time->getTime());
		$risk = $this->risks->insert($risk);
		$data = $this->serialize($risk);
		$this->events->log($project, null, $userId, 'risk_created', $this->details($data));
		if ($data['level'] === 'critical') {
			$this->events->log($project, null, $userId, 'risk_critical', $this->details($data), false);
		}
		$this->notifyOwner($project, $risk, $userId);
		return $data;
	}

	public function update(int $riskId, string $userId, array $input): array {
		$risk = $this->find($riskId);
		$project = $this->permissions->requireRole((int)$risk->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		$before = $this->serialize($risk);
		$this->apply($project, $risk, $input);
		$risk->setUpdatedAt($this->time->getTime());
		$risk = $this->risks->update($risk);
		$after = $this->serialize($risk);
		if ($before['status'] !== $after['status']) {
			$this->events->log($project, null, $userId, $after['status'] === 'occurred' ? 'risk_occurred' : 'risk_status',
				$this->details($after) + ['from' => $before['status']]);
		}
		if ($after['level'] === 'critical' && $before['level'] !== 'critical' && in_array($after['status'], ['open', 'mitigating'], true)) {
			$this->events->log($project, null, $userId, 'risk_critical', $this->details($after), false);
		}
		if ($after['owner'] && $after['owner'] !== $before['owner']) {
			$this->notifyOwner($project, $risk, $userId);
		}
		return $after;
	}

	public function delete(int $riskId, string $userId): void {
		$risk = $this->find($riskId);
		$project = $this->permissions->requireRole((int)$risk->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if ($risk->getCreatedBy() !== $userId && $this->permissions->getRole($project, $userId) !== PermissionService::ROLE_MANAGER) {
			throw new ForbiddenException('Seuls l\'auteur du risque et les gestionnaires du projet peuvent le supprimer');
		}
		$this->risks->delete($risk);
	}

	/**
	 * Crée la tâche de traitement du risque (affectée à son responsable) et la relie au risque.
	 */
	public function createMitigationTask(int $riskId, string $userId): array {
		$risk = $this->find($riskId);
		$this->permissions->requireRole((int)$risk->getProjectId(), $userId, PermissionService::ROLE_MEMBER);
		if ($risk->getTaskId()) {
			throw new ValidationException('Ce risque a déjà une tâche de traitement');
		}
		$task = \OCP\Server::get(TaskService::class)->create((int)$risk->getProjectId(), $userId, array_filter([
			'title' => mb_substr('Traiter le risque : ' . $risk->getTitle(), 0, 255),
			'description' => trim((string)$risk->getActionPlan()) ?: null,
			'endDate' => $risk->getReviewDate(),
			'priority' => self::level(self::score((int)$risk->getProbability(), (int)$risk->getImpact())) === 'critical' ? 3 : 2,
			'assignees' => $risk->getOwner() ? [$risk->getOwner()] : null,
		], static fn ($v) => $v !== null));
		$risk->setTaskId((int)$task['id']);
		if ($risk->getStatus() === 'open') {
			$risk->setStatus('mitigating');
		}
		$risk->setUpdatedAt($this->time->getTime());
		return $this->serialize($this->risks->update($risk));
	}

	private function find(int $riskId): Risk {
		try {
			return $this->risks->find($riskId);
		} catch (\Throwable) {
			throw new NotFoundException('Risque introuvable');
		}
	}

	private function apply(Project $project, Risk $risk, array $input): void {
		if (array_key_exists('title', $input)) {
			$title = trim((string)$input['title']);
			if ($title === '') {
				throw new ValidationException('Le titre du risque est obligatoire');
			}
			$risk->setTitle(mb_substr($title, 0, 255));
		} elseif ($risk->getTitle() === null) {
			throw new ValidationException('Le titre du risque est obligatoire');
		}
		foreach (['description', 'actionPlan'] as $k) {
			if (array_key_exists($k, $input)) {
				$v = trim((string)$input[$k]);
				$k === 'description' ? $risk->setDescription($v ?: null) : $risk->setActionPlan($v ?: null);
			}
		}
		foreach (['probability', 'impact'] as $k) {
			if (array_key_exists($k, $input)) {
				$v = (int)$input[$k];
				if ($v < 1 || $v > 5) {
					throw new ValidationException('Probabilité et impact : de 1 à 5');
				}
				$k === 'probability' ? $risk->setProbability($v) : $risk->setImpact($v);
			}
		}
		$enums = ['category' => self::CATEGORIES, 'status' => self::STATUSES, 'strategy' => self::STRATEGIES];
		foreach ($enums as $k => $allowed) {
			if (!array_key_exists($k, $input)) {
				continue;
			}
			$v = $input[$k] === null || $input[$k] === '' ? null : (string)$input[$k];
			if ($v !== null && !in_array($v, $allowed, true)) {
				throw new ValidationException('Valeur invalide pour ' . $k . ' : ' . $v);
			}
			match ($k) {
				'category' => $risk->setCategory($v ?? 'other'),
				'status' => $risk->setStatus($v ?? 'open'),
				'strategy' => $risk->setStrategy($v),
			};
		}
		if (array_key_exists('owner', $input)) {
			$owner = $input['owner'] ? (string)$input['owner'] : null;
			if ($owner !== null && $this->permissions->getRole($project, $owner) === null) {
				throw new ValidationException('Le responsable doit faire partie de l\'équipe du projet');
			}
			$risk->setOwner($owner);
		}
		if (array_key_exists('reviewDate', $input)) {
			$d = $input['reviewDate'] ? substr((string)$input['reviewDate'], 0, 10) : null;
			if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
				throw new ValidationException('Date de revue invalide');
			}
			$risk->setReviewDate($d);
			$risk->setRemindedOn(null);
		}
		if (array_key_exists('taskId', $input)) {
			$risk->setTaskId($input['taskId'] ? (int)$input['taskId'] : null);
		}
	}

	private function details(array $r): array {
		return ['riskId' => $r['id'], 'riskTitle' => $r['title'], 'level' => $r['level'], 'score' => $r['score'], 'status' => $r['status']];
	}

	private function notifyOwner(Project $project, Risk $risk, string $actor): void {
		if ($risk->getOwner()) {
			$this->notifications->notify([(string)$risk->getOwner()], 'risk_assigned', $project, null, $actor,
				['riskId' => $risk->getId(), 'riskTitle' => $risk->getTitle()]);
		}
	}

	/**
	 * Tâche de fond : rappel au responsable des risques dont la date de revue est atteinte.
	 */
	public function remindReviews(): int {
		$today = $this->time->getDateTime()->format('Y-m-d');
		$count = 0;
		foreach ($this->risks->findReviewDue($today) as $risk) {
			$risk->setRemindedOn($today);
			$this->risks->update($risk);
			if (!$risk->getOwner()) {
				continue;
			}
			try {
				$project = \OCP\Server::get(\OCA\GestionProjets\Db\ProjectMapper::class)->find((int)$risk->getProjectId());
			} catch (\Throwable) {
				continue;
			}
			$this->notifications->notify([(string)$risk->getOwner()], 'risk_review', $project, null, '',
				['riskId' => $risk->getId(), 'riskTitle' => $risk->getTitle(), 'reviewDate' => $risk->getReviewDate()]);
			$count++;
		}
		return $count;
	}
}
