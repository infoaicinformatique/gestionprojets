<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\LabelMapper;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Rule;
use OCA\GestionProjets\Db\RuleMapper;
use OCA\GestionProjets\Db\RuleRun;
use OCA\GestionProjets\Db\RuleRunMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Règles d'automatisation d'un projet : « quand » (déclencheur) une tâche est créée, change de statut, reçoit une
 * étiquette, est affectée, est en retard de N jours ou arrive à échéance dans N jours, « si » (conditions) elle
 * remplit les critères, « alors » (actions) changer la priorité ou le statut, affecter, étiqueter, ajouter une
 * checklist, prévenir des personnes ou publier dans les messageries du projet.
 *
 * Les actions passent par TaskService (droits, historique, notifications) au nom de l'auteur de la règle ;
 * une règle ne peut pas en déclencher d'autres en cascade (une seule profondeur).
 */
class RuleService {
	public const TRIGGERS = ['task_created', 'status_changed', 'label_added', 'assigned', 'overdue', 'due_soon'];
	public const ACTIONS = ['set_priority', 'set_status', 'assign', 'add_label', 'add_checklist', 'notify', 'chat', 'set_due'];

	private static int $depth = 0;

	public function __construct(
		private RuleMapper $mapper,
		private RuleRunMapper $runMapper,
		private TaskMapper $taskMapper,
		private ProjectMapper $projectMapper,
		private LabelMapper $labelMapper,
		private MemberMapper $memberMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private NotificationService $notifications,
		private EventService $events,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	// ---------------------------------------------------------------- gestion

	public function list(int $projectId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		$rules = $this->mapper->findBy('project_id', $projectId, 'name');
		$tasks = [];
		$runs = array_map(function (RuleRun $r) use (&$tasks) {
			try {
				$tasks[(int)$r->getTaskId()] ??= (string)$this->taskMapper->find((int)$r->getTaskId())->getTitle();
			} catch (DoesNotExistException) {
				$tasks[(int)$r->getTaskId()] = null;
			}
			return ['ruleId' => (int)$r->getRuleId(), 'taskId' => (int)$r->getTaskId(), 'taskTitle' => $tasks[(int)$r->getTaskId()],
				'ranAt' => (int)$r->getRanAt(), 'summary' => $r->getSummary()];
		}, $this->runMapper->recent(array_map(static fn (Rule $r) => (int)$r->getId(), $rules)));
		return ['rules' => array_map([$this, 'serialize'], $rules), 'runs' => $runs];
	}

	public function save(int $projectId, string $userId, array $input, ?int $ruleId = null): array {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		if ($ruleId !== null) {
			$rule = $this->rule($ruleId, $projectId);
		} else {
			$rule = new Rule();
			$rule->setProjectId($projectId);
			$rule->setCreatedBy($userId);
			$rule->setCreatedAt($this->time->getTime());
			$rule->setRunCount(0);
			$rule->setEnabled(true);
		}
		if (array_key_exists('name', $input)) {
			$rule->setName(trim(mb_substr((string)$input['name'], 0, 255)));
		}
		if (array_key_exists('enabled', $input)) {
			$rule->setEnabled((bool)$input['enabled']);
		}
		if (array_key_exists('trigger', $input)) {
			if (!in_array($input['trigger'], self::TRIGGERS, true)) {
				throw new ValidationException('Déclencheur inconnu');
			}
			$rule->setTriggerType((string)$input['trigger']);
			$rule->setTriggerValue(isset($input['triggerValue']) && $input['triggerValue'] !== '' ? mb_substr((string)$input['triggerValue'], 0, 255) : null);
		}
		if (array_key_exists('conditions', $input)) {
			$rule->setConditions(json_encode(self::cleanConditions((array)$input['conditions']), JSON_UNESCAPED_UNICODE));
		}
		if (array_key_exists('actions', $input)) {
			$actions = self::cleanActions((array)$input['actions']);
			if ($actions === []) {
				throw new ValidationException('Ajoutez au moins une action');
			}
			$rule->setActions(json_encode($actions, JSON_UNESCAPED_UNICODE));
		}
		if (!$rule->getName() || !$rule->getTriggerType() || !$rule->getActions()) {
			throw new ValidationException('Nom, déclencheur et actions obligatoires');
		}
		if (in_array($rule->getTriggerType(), ['overdue', 'due_soon'], true) && (int)$rule->getTriggerValue() < 0) {
			$rule->setTriggerValue('0');
		}
		$rule = $ruleId !== null ? $this->mapper->update($rule) : $this->mapper->insert($rule);
		return $this->serialize($rule);
	}

	public function delete(int $projectId, int $ruleId, string $userId): void {
		$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$rule = $this->rule($ruleId, $projectId);
		$this->runMapper->deleteBy('rule_id', $ruleId);
		$this->mapper->delete($rule);
	}

	// ---------------------------------------------------------------- moteur

	/**
	 * Événement sur une tâche (appelé par TaskService).
	 *
	 * @param array{status?: string, labels?: int[], assigned?: bool} $context
	 */
	public function onTaskEvent(string $event, Project $project, Task $task, array $context = []): void {
		if ($event === 'task_created' || $event === 'status_changed') {
			// Délais des contrats de maintenance (y compris quand une règle change le statut)
			\OCP\Server::get(ContractService::class)->onTaskEvent($event, $project, $task);
		}
		if ($event === 'status_changed') {
			// Demandeur prévenu par e-mail (demandes reçues par e-mail ou au nom d'un contact)
			\OCP\Server::get(MailInboxService::class)->onStatusChanged($project, $task);
		}
		if (self::$depth > 0) {
			return; // pas de cascade : les actions d'une règle ne déclenchent pas d'autres règles
		}
		try {
			$rules = $this->mapper->findEnabled((int)$project->getId(), [$event]);
		} catch (\Throwable $e) {
			return; // table absente pendant une mise à jour
		}
		foreach ($rules as $rule) {
			if (!$this->triggerMatches($rule, $event, $context)) {
				continue;
			}
			$this->run($rule, $project, $task);
		}
	}

	/**
	 * Déclencheurs dans le temps (tâche de fond) : en retard de N jours, échéance dans N jours. Une fois par tâche.
	 */
	public function runTimed(): int {
		$count = 0;
		$today = new \DateTimeImmutable($this->time->getDateTime()->format('Y-m-d'));
		$projects = [];
		foreach ($this->mapper->findTimed() as $rule) {
			$pid = (int)$rule->getProjectId();
			try {
				$projects[$pid] ??= $this->projectMapper->find($pid);
			} catch (DoesNotExistException) {
				continue;
			}
			$project = $projects[$pid];
			if ($project->getArchived()) {
				continue;
			}
			$days = max(0, (int)$rule->getTriggerValue());
			foreach ($this->taskMapper->findByProject($pid) as $task) {
				if (!$task->getEndDate() || in_array($task->getStatus(), ['done', 'cancelled'], true)) {
					continue;
				}
				$end = new \DateTimeImmutable((string)$task->getEndDate());
				$hit = $rule->getTriggerType() === 'overdue'
					? $end < $today && (int)$end->diff($today)->days >= max(1, $days)
					: $end >= $today && (int)$today->diff($end)->days <= $days;
				if ($hit && !$this->runMapper->exists((int)$rule->getId(), (int)$task->getId()) && $this->run($rule, $project, $task)) {
					$count++;
				}
			}
		}
		return $count;
	}

	private function triggerMatches(Rule $rule, string $event, array $context): bool {
		$value = (string)$rule->getTriggerValue();
		return match ($event) {
			'status_changed' => $value === '' || ($context['status'] ?? null) === $value,
			'label_added' => $value === '' || in_array((int)$value, $context['labels'] ?? [], true),
			default => true,
		};
	}

	/** Conditions, puis actions ; renvoie true si la règle a agi */
	private function run(Rule $rule, Project $project, Task $task): bool {
		$conditions = json_decode((string)$rule->getConditions(), true) ?: [];
		$labels = \OCP\Server::get(TaskService::class)->labelsOf([(int)$task->getId()])[(int)$task->getId()] ?? [];
		if (!self::conditionsMatch($conditions, $task, $labels)) {
			return false;
		}
		$actor = $this->actor($rule, $project);
		$done = [];
		self::$depth++;
		try {
			foreach (json_decode((string)$rule->getActions(), true) ?: [] as $action) {
				try {
					$text = $this->apply($action, $rule, $project, $task, $actor, $labels);
					if ($text !== null) {
						$done[] = $text;
					}
				} catch (\Throwable $e) {
					$done[] = '⚠ ' . $e->getMessage();
					$this->logger->info('Règle « ' . $rule->getName() . ' » : action ' . ($action['type'] ?? '?') . ' impossible : ' . $e->getMessage());
				}
			}
		} finally {
			self::$depth--;
		}
		$run = new RuleRun();
		$run->setRuleId((int)$rule->getId());
		$run->setTaskId((int)$task->getId());
		$run->setRanAt($this->time->getTime());
		$run->setSummary(mb_substr(implode(' · ', $done), 0, 1000));
		$this->runMapper->insert($run);
		$rule->setRunCount((int)$rule->getRunCount() + 1);
		$rule->setLastRun($this->time->getTime());
		$this->mapper->update($rule);
		$this->events->log($project, $task, $actor, 'rule_applied', ['rule' => $rule->getName(), 'summary' => implode(' · ', $done)], false);
		return true;
	}

	/** @param int[] $labels */
	public static function conditionsMatch(array $c, Task $task, array $labels): bool {
		if (!empty($c['labels']) && array_intersect(array_map('intval', $c['labels']), $labels) === []) {
			return false;
		}
		if (isset($c['minPriority']) && $c['minPriority'] !== null && (int)$task->getPriority() < (int)$c['minPriority']) {
			return false;
		}
		if (!empty($c['statuses']) && !in_array($task->getStatus(), $c['statuses'], true)) {
			return false;
		}
		if (!empty($c['types']) && !in_array($task->getType(), $c['types'], true)) {
			return false;
		}
		if (!empty($c['titleContains']) && mb_stripos((string)$task->getTitle(), (string)$c['titleContains']) === false) {
			return false;
		}
		if (!empty($c['hasEquipment']) && !$task->getEquipmentId()) {
			return false;
		}
		return true;
	}

	/** @param int[] $labels */
	private function apply(array $a, Rule $rule, Project $project, Task $task, string $actor, array $labels): ?string {
		$tasks = \OCP\Server::get(TaskService::class);
		$id = (int)$task->getId();
		switch ($a['type']) {
			case 'set_priority':
				$tasks->update($id, $actor, ['priority' => (int)$a['value']]);
				return 'priorité → ' . (['basse', 'normale', 'haute', 'critique'][(int)$a['value']] ?? $a['value']);
			case 'set_status':
				$tasks->update($id, $actor, ['status' => (string)$a['value']]);
				return 'statut → ' . $a['value'];
			case 'set_due':
				$due = $this->time->getDateTime()->modify('+' . max(0, (int)$a['value']) . ' days')->format('Y-m-d');
				$input = ['endDate' => $due];
				if ($task->getStartDate() && $task->getStartDate() > $due) {
					$input['startDate'] = $due;
				}
				$tasks->update($id, $actor, $input);
				return 'échéance → ' . date('d/m/Y', (int)strtotime($due));
			case 'assign':
				$current = array_map(static fn ($x) => ['resourceId' => $x['resourceId'], 'allocation' => $x['allocation']],
					$tasks->getDetail($id, $actor)['assignees'] ?? []);
				$current[] = ['userId' => (string)$a['value'], 'allocation' => 100];
				$tasks->update($id, $actor, ['assignees' => $current]);
				return 'affectée à ' . $this->principals->getUserDisplayName((string)$a['value']);
			case 'add_label':
				if (!in_array((int)$a['value'], $labels, true)) {
					$tasks->update($id, $actor, ['labels' => array_merge($labels, [(int)$a['value']])]);
				}
				return 'étiquette ajoutée';
			case 'add_checklist':
				$existing = array_map(static fn ($i) => mb_strtolower((string)$i['title']), $tasks->getDetail($id, $actor)['checklistItems'] ?? []);
				$added = 0;
				foreach ((array)$a['value'] as $item) {
					if (!in_array(mb_strtolower((string)$item), $existing, true)) {
						$tasks->addChecklistItem($id, $actor, (string)$item);
						$added++;
					}
				}
				return $added . ' point(s) de checklist';
			case 'notify':
				$users = $this->recipients((string)$a['to'], $project, $task);
				if ($users !== []) {
					$this->notifications->notify($users, 'rule_notice', $project, $task, '', [
						'ruleName' => $rule->getName(), 'message' => $this->render((string)($a['message'] ?? ''), $project, $task),
					]);
				}
				return count($users) . ' personne(s) prévenue(s)';
			case 'chat':
				$message = $this->render((string)($a['message'] ?? '') ?: '⚙ {task} ({project})', $project, $task);
				$sent = [];
				if (\OCP\Server::get(MatrixService::class)->postMessage($project, $message)) {
					$sent[] = 'Element';
				}
				if ($project->getTalkToken() && \OCP\Server::get(TalkService::class)->send((string)$project->getTalkToken(), $message)) {
					$sent[] = 'Talk';
				}
				if (\OCP\Server::get(MattermostService::class)->postMessage($project, $message)) {
					$sent[] = 'Mattermost';
				}
				if (\OCP\Server::get(RocketChatService::class)->postMessage($project, $message)) {
					$sent[] = 'Rocket.Chat';
				}
				return $sent !== [] ? 'publié dans ' . implode(', ', $sent) : 'aucune messagerie reliée';
		}
		return null;
	}

	/** @return string[] */
	private function recipients(string $to, Project $project, Task $task): array {
		$tasks = \OCP\Server::get(TaskService::class);
		return array_values(array_unique(array_filter(match ($to) {
			'assignees' => array_map(static fn ($a) => $a['resource']['userId'] ?? null, $tasks->serializeMany([$task])[0]['assignees'] ?? []),
			'managers' => array_merge([(string)$project->getOwnerId()], $this->principals->expandMembers(array_filter(
				$this->memberMapper->findByProject((int)$project->getId()), static fn ($m) => $m->getRole() === PermissionService::ROLE_MANAGER))),
			'owner' => [(string)$project->getOwnerId()],
			'team' => array_merge([(string)$project->getOwnerId()], $this->principals->expandMembers($this->memberMapper->findByProject((int)$project->getId()))),
			default => [$to],
		})));
	}

	/** Variables des messages : {task}, {project}, {status}, {due}, {url} */
	public function render(string $template, Project $project, Task $task): string {
		$url = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $project->getId(), 'taskId' => $task->getId()]);
		$text = strtr($template, [
			'{task}' => (string)$task->getTitle(),
			'{project}' => (string)$project->getName(),
			'{status}' => (string)$task->getStatus(),
			'{due}' => $task->getEndDate() ? date('d/m/Y', (int)strtotime((string)$task->getEndDate())) : '',
			'{url}' => $url,
		]);
		return str_contains($template, '{url}') ? $text : $text . "\n" . $url;
	}

	/** Les actions sont faites au nom de l'auteur de la règle, ou du propriétaire du projet s'il n'y a plus accès */
	private function actor(Rule $rule, Project $project): string {
		$by = (string)$rule->getCreatedBy();
		return $by !== '' && $this->permissions->can($project, $by, PermissionService::ROLE_MEMBER) ? $by : (string)$project->getOwnerId();
	}

	private function rule(int $ruleId, int $projectId): Rule {
		try {
			/** @var Rule $r */
			$r = $this->mapper->find($ruleId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Règle introuvable');
		}
		if ((int)$r->getProjectId() !== $projectId) {
			throw new NotFoundException('Règle introuvable');
		}
		return $r;
	}

	public static function cleanConditions(array $c): array {
		return array_filter([
			'labels' => array_values(array_map('intval', (array)($c['labels'] ?? []))),
			'minPriority' => isset($c['minPriority']) && $c['minPriority'] !== '' && $c['minPriority'] !== null ? max(0, min(3, (int)$c['minPriority'])) : null,
			'statuses' => array_values(array_intersect((array)($c['statuses'] ?? []), TaskService::STATUSES)),
			'types' => array_values(array_intersect((array)($c['types'] ?? []), TaskService::TYPES)),
			'titleContains' => trim(mb_substr((string)($c['titleContains'] ?? ''), 0, 100)),
			'hasEquipment' => !empty($c['hasEquipment']),
		], static fn ($v) => $v !== null && $v !== '' && $v !== [] && $v !== false);
	}

	public static function cleanActions(array $actions): array {
		$out = [];
		foreach (array_slice($actions, 0, 10) as $a) {
			if (!is_array($a) || !in_array($a['type'] ?? '', self::ACTIONS, true)) {
				continue;
			}
			$type = $a['type'];
			$value = $a['value'] ?? null;
			$clean = match ($type) {
				'set_priority' => ['value' => max(0, min(3, (int)$value))],
				'set_status' => in_array($value, TaskService::STATUSES, true) ? ['value' => $value] : null,
				'set_due' => ['value' => max(0, min(365, (int)$value))],
				'assign' => is_string($value) && $value !== '' ? ['value' => $value] : null,
				'add_label' => (int)$value > 0 ? ['value' => (int)$value] : null,
				'add_checklist' => ($items = array_values(array_filter(array_map('trim', is_array($value) ? $value : explode("\n", (string)$value))))) !== []
					? ['value' => array_slice($items, 0, 30)] : null,
				'notify' => ($to = (string)($a['to'] ?? '')) !== '' ? ['to' => $to, 'message' => mb_substr((string)($a['message'] ?? ''), 0, 500)] : null,
				'chat' => ['message' => mb_substr((string)($a['message'] ?? ''), 0, 1000)],
				default => null,
			};
			if ($clean !== null) {
				$out[] = ['type' => $type] + $clean;
			}
		}
		return $out;
	}

	public function serialize(Rule $r): array {
		return [
			'id' => (int)$r->getId(),
			'projectId' => (int)$r->getProjectId(),
			'name' => $r->getName(),
			'enabled' => (bool)$r->getEnabled(),
			'trigger' => $r->getTriggerType(),
			'triggerValue' => $r->getTriggerValue(),
			'conditions' => (object)(json_decode((string)$r->getConditions(), true) ?: []),
			'actions' => json_decode((string)$r->getActions(), true) ?: [],
			'createdBy' => $r->getCreatedBy(),
			'createdByName' => $this->principals->getUserDisplayName($r->getCreatedBy()),
			'runCount' => (int)$r->getRunCount(),
			'lastRun' => $r->getLastRun(),
		];
	}
}
