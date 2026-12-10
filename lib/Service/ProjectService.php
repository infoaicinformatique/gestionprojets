<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\AssignmentMapper;
use OCA\GestionProjets\Db\AttachmentMapper;
use OCA\GestionProjets\Db\ChecklistItemMapper;
use OCA\GestionProjets\Db\DependencyMapper;
use OCA\GestionProjets\Db\EventMapper;
use OCA\GestionProjets\Db\LabelMapper;
use OCA\GestionProjets\Db\Member;
use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\ResourceMapper;
use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Db\TaskLabelMapper;
use OCA\GestionProjets\Db\TaskMapper;
use OCA\GestionProjets\Db\TimeEntryMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Comments\ICommentsManager;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;
use OCP\Talk\IBroker;
use Psr\Log\LoggerInterface;

class ProjectService {
	public const STATUSES = ['planned', 'active', 'on_hold', 'completed', 'cancelled'];
	/** Modules (onglets) qu'un projet peut masquer ; la synthèse et la liste des tâches restent toujours visibles */
	public const MODULES = ['meeting', 'kanban', 'gantt', 'calendar', 'risks', 'equipment', 'files', 'notes', 'links',
		'activity', 'time', 'finance', 'workload', 'members', 'automations', 'sla', 'portal'];

	public function __construct(
		private ProjectMapper $projectMapper,
		private MemberMapper $memberMapper,
		private TaskMapper $taskMapper,
		private AssignmentMapper $assignmentMapper,
		private DependencyMapper $dependencyMapper,
		private AttachmentMapper $attachmentMapper,
		private TimeEntryMapper $timeEntryMapper,
		private EventMapper $eventMapper,
		private LabelMapper $labelMapper,
		private TaskLabelMapper $taskLabelMapper,
		private ChecklistItemMapper $checklistMapper,
		private ResourceMapper $resourceMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private FolderService $folders,
		private EventService $events,
		private SettingsService $settings,
		private ICommentsManager $commentsManager,
		private IBroker $talkBroker,
		private IURLGenerator $urlGenerator,
		private ISecureRandom $random,
		private ITimeFactory $time,
		private IDBConnection $db,
		private LoggerInterface $logger,
		private MatrixService $matrix,
		private MattermostService $mattermost,
		private \OCA\GestionProjets\Db\BaselineTaskMapper $baselineTasks,
		private RocketChatService $rocketchat,
		private TalkService $talk,
		private \OCA\GestionProjets\Db\StakeholderMapper $stakeholderMapper,
		private CospendService $cospend,
		private \OCA\GestionProjets\Db\CredentialMapper $credentialMapper,
		private MapsService $maps,
		private PollsService $polls,
	) {
	}

	/**
	 * @return array[]
	 */
	public function listForUser(string $userId): array {
		$roles = $this->permissions->getRoles($userId);
		$projects = $this->projectMapper->findByIds(array_keys($roles));
		$today = $this->time->getDateTime()->format('Y-m-d');
		$out = [];
		try {
			$weather = \OCP\Server::get(WeatherService::class)->latest(array_map(static fn ($p) => (int)$p->getId(), $projects));
		} catch (\Throwable) {
			$weather = [];
		}
		foreach ($projects as $p) {
			if ($p->getIsTemplate()) {
				continue; // modèles : listés à part
			}
			$data = $this->serialize($p, $userId, $roles[(int)$p->getId()] ?? null);
			$data['weather'] = $weather[(int)$p->getId()] ?? null;
			$tasks = $this->taskMapper->findByProject((int)$p->getId());
			$data['stats'] = $this->computeTaskStats($tasks, $today);
			$data['progress'] = $data['stats']['progress'];
			$data['baselineSlip'] = $p->getBaselineId() ? $this->baselineSlip((int)$p->getBaselineId(), $tasks) : null;
			$out[] = $data;
		}
		return $out;
	}

	/**
	 * Écart de fin du projet par rapport à son planning de référence, en jours (positif : retard).
	 *
	 * @param \OCA\GestionProjets\Db\Task[] $tasks
	 */
	private function baselineSlip(int $baselineId, array $tasks): ?int {
		$base = array_filter(array_map(static fn ($r) => $r->getEndDate() ?: $r->getStartDate(),
			$this->baselineTasks->findBy('baseline_id', $baselineId)));
		$current = array_filter(array_map(static fn ($t) => $t->getStatus() === 'cancelled' ? null : ($t->getEndDate() ?: $t->getStartDate()), $tasks));
		return $base && $current ? BaselineService::days(max($base), max($current)) : null;
	}

	public function serialize(Project $p, string $userId, ?string $role = null): array {
		$data = $p->jsonSerialize();
		$data['role'] = $role ?? $this->permissions->getRole($p, $userId);
		$data['ownerDisplayName'] = $this->principals->getUserDisplayName($p->getOwnerId());
		$data['hasFolder'] = (bool)$p->getFolderId();
		$data['talkUrl'] = $p->getTalkToken()
			? $this->urlGenerator->getAbsoluteURL('/index.php/call/' . $p->getTalkToken())
			: null;
		$data['matrixUrl'] = $this->matrix->roomUrl($p, $userId);
		$data['mattermostUrl'] = $this->mattermost->channelUrl($p);
		$data['rocketchatUrl'] = $this->rocketchat->roomUrl($p);
		return $data;
	}

	public function getDetail(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId);
		$data = $this->serialize($project, $userId);
		$data['members'] = array_map(fn (Member $m) => $this->principals->serializeMember($m),
			$this->memberMapper->findByProject($id));
		$data['labels'] = array_map(static fn ($l) => $l->jsonSerialize(), $this->labelMapper->findBy('project_id', $id));
		$data['folderPath'] = $this->folders->getFolderPathFor($project, $userId);
		$data['folderId'] = $project->getFolderId();
		// Seul le propriétaire du dossier peut ajouter ses fichiers à un album Photos
		$data['isFolderOwner'] = $project->getFolderOwner() === $userId;
		if ($data['role'] === PermissionService::ROLE_MANAGER) {
			$data['calendarUrl'] = $this->getCalendarUrl($project);
			if ($this->settings->get('matrix_widget')) {
				$data['widgetUrl'] = $this->getWidgetUrl($project);
			}
		}
		$data['widgetEnabled'] = (bool)$this->settings->get('matrix_widget');
		$data['deckUrl'] = $project->getDeckBoardId()
			? $this->urlGenerator->getAbsoluteURL('/index.php/apps/deck/board/' . $project->getDeckBoardId())
			: null;
		$data['talkAvailable'] = $this->settings->get('enable_talk') && $this->talkBroker->hasBackend();
		$data['matrixAvailable'] = $this->matrix->isConfigured();
		$data['mattermostAvailable'] = $this->mattermost->isConfigured();
		$data['rocketchatAvailable'] = $this->rocketchat->isConfigured();
		$data['talkBotName'] = $this->settings->get('talk_bot') && $this->talk->ensureBot() ? TalkService::BOT_NAME : null;
		$data['formUrl'] = $project->getFormHash() ? $this->urlGenerator->getAbsoluteURL('/index.php/apps/forms/' . $project->getFormHash()) : null;
		$data['formResultsUrl'] = $project->getFormHash() && $data['role'] === PermissionService::ROLE_MANAGER
			? $this->urlGenerator->getAbsoluteURL('/index.php/apps/forms/' . $project->getFormHash() . '/results') : null;
		if ($project->getPhotosAlbum()) {
			// Le propriétaire de l'album le voit dans « Albums », les autres dans « Albums partagés »
			$data['photosUrl'] = $project->getPhotosOwner() === $userId
				? $this->urlGenerator->getAbsoluteURL('/index.php/apps/photos/albums/' . rawurlencode((string)$project->getPhotosAlbum()))
				: $this->urlGenerator->getAbsoluteURL('/index.php/apps/photos/sharedalbums/'
					. rawurlencode($project->getPhotosAlbum() . ' (' . $project->getPhotosOwner() . ')'));
		}
		$data['mapUrl'] = $project->getMapFolderId() ? $this->maps->mapUrl((int)$project->getMapFolderId()) : null;
		$data['bookmarksUrl'] = $project->getBookmarksFolderId()
			? $this->urlGenerator->getAbsoluteURL('/index.php/apps/bookmarks/folders/' . $project->getBookmarksFolderId())
			: null;
		$data['cospendUrl'] = $project->getCospendProjectId() ? $this->cospend->projectUrl((string)$project->getCospendProjectId()) : null;
		$data['tableUrl'] = $project->getTableId() ? $this->urlGenerator->getAbsoluteURL('/index.php/apps/tables/#/table/' . $project->getTableId()) : null;
		$data['collectiveUrl'] = $project->getCollectiveId()
			? $this->urlGenerator->getAbsoluteURL('/index.php/apps/collectives/' . rawurlencode((string)$project->getCollectivePath()))
			: null;
		return $data;
	}

	public function create(string $userId, array $input): Project {
		if (!$this->settings->canCreateProjects($userId)) {
			throw new ForbiddenException('Vous n\'êtes pas autorisé à créer des projets');
		}
		$project = new Project();
		$project->setOwnerId($userId);
		$project->setStatus('planned');
		$project->setColor('#0082c9');
		$project->setArchived(false);
		$this->applyInput($project, $input, true);
		$now = $this->time->getTime();
		$project->setCreatedAt($now);
		$project->setUpdatedAt($now);
		$project->setCalendarToken($this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC));
		$template = !empty($input['_template']);
		$project->setIsTemplate($template);
		if ($template) {
			// Modèle : hors du portefeuille et des tâches de fond (archivé), sans dossier
			$project->setArchived(true);
		} else {
			$this->folders->createProjectFolder($project);
		}
		$project = $this->projectMapper->insert($project);

		$owner = new Member();
		$owner->setProjectId((int)$project->getId());
		$owner->setType('user');
		$owner->setPrincipal($userId);
		$owner->setRole(PermissionService::ROLE_MANAGER);
		$owner->setCreatedAt($now);
		$this->memberMapper->insert($owner);
		$this->permissions->clearCache();

		$this->events->log($project, null, $userId, 'project_created', ['name' => $project->getName()]);
		return $project;
	}

	public function update(int $id, string $userId, array $input): Project {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$oldName = $project->getName();
		$oldStatus = $project->getStatus();
		$changes = $this->applyInput($project, $input, false);
		if ($changes === []) {
			return $project;
		}
		$project->setUpdatedAt($this->time->getTime());
		$project = $this->projectMapper->update($project);
		if ($oldName !== $project->getName()) {
			$this->folders->renameProjectFolder($project);
			$this->projectMapper->update($project);
		}
		$action = in_array('status', $changes, true) && $oldStatus !== $project->getStatus() ? 'project_status' : 'project_updated';
		$action = in_array('archived', $changes, true) ? ($project->getArchived() ? 'project_archived' : 'project_restored') : $action;
		$this->events->log($project, null, $userId, $action, ['fields' => $changes, 'status' => $project->getStatus()]);
		return $project;
	}

	/**
	 * @return string[] champs modifiés
	 */
	private function applyInput(Project $project, array $input, bool $creating): array {
		$changes = [];
		if ($creating || array_key_exists('name', $input)) {
			$name = trim((string)($input['name'] ?? ''));
			if ($name === '') {
				throw new ValidationException('Le nom du projet est obligatoire');
			}
			if ($name !== $project->getName()) {
				$project->setName(mb_substr($name, 0, 255));
				$changes[] = 'name';
			}
		}
		foreach (['code' => 32, 'description' => 100000] as $field => $max) {
			if (array_key_exists($field, $input)) {
				$v = $input[$field] === null ? null : mb_substr(trim((string)$input[$field]), 0, $max);
				$setter = 'set' . ucfirst($field);
				$getter = 'get' . ucfirst($field);
				if ($v !== $project->$getter()) {
					$project->$setter($v);
					$changes[] = $field;
				}
			}
		}
		if (array_key_exists('color', $input) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$input['color'])) {
			if ($input['color'] !== $project->getColor()) {
				$project->setColor((string)$input['color']);
				$changes[] = 'color';
			}
		}
		if (array_key_exists('status', $input)) {
			if (!in_array($input['status'], self::STATUSES, true)) {
				throw new ValidationException('Statut de projet invalide');
			}
			if ($input['status'] !== $project->getStatus()) {
				$project->setStatus($input['status']);
				$changes[] = 'status';
			}
		}
		foreach (['startDate', 'endDate'] as $field) {
			if (array_key_exists($field, $input)) {
				$v = $input[$field] ?: null;
				if ($v !== null && !SchedulingService::isValidDate($v)) {
					throw new ValidationException('Date invalide');
				}
				$getter = 'get' . ucfirst($field);
				if ($v !== $project->$getter()) {
					$project->{'set' . ucfirst($field)}($v);
					$changes[] = $field;
				}
			}
		}
		if ($project->getStartDate() && $project->getEndDate() && $project->getEndDate() < $project->getStartDate()) {
			throw new ValidationException('La date de fin doit être postérieure à la date de début');
		}
		if (array_key_exists('budget', $input)) {
			$v = $input['budget'] === null || $input['budget'] === '' ? null : max(0.0, (float)$input['budget']);
			if ($v !== $project->getBudget()) {
				$project->setBudget($v);
				$changes[] = 'budget';
			}
		}
		if (array_key_exists('hiddenModules', $input)) {
			$hidden = array_values(array_unique(array_intersect(array_map('strval', (array)$input['hiddenModules']), self::MODULES)));
			sort($hidden);
			$v = $hidden !== [] ? (string)json_encode($hidden) : null;
			if ($v !== $project->getHiddenModules()) {
				$project->setHiddenModules($v);
				$changes[] = 'modules';
			}
		}
		if (!$creating && array_key_exists('archived', $input) && (bool)$input['archived'] !== (bool)$project->getArchived()) {
			$project->setArchived((bool)$input['archived']);
			$changes[] = 'archived';
		}
		return $changes;
	}

	public function delete(int $id, string $userId): void {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		if ($project->getOwnerId() !== $userId) {
			throw new ForbiddenException('Seul le propriétaire peut supprimer le projet');
		}
		$this->deleteProjectData($project);
	}

	/**
	 * Supprime un projet et toutes ses données (les fichiers restent dans Nextcloud Files).
	 */
	public function deleteProjectData(Project $project): void {
		$id = (int)$project->getId();
		try {
			\OCP\Server::get(SharedFolderService::class)->forgetProject($id);
		} catch (\Throwable) {
		}
		foreach ($this->memberMapper->findByProject($id) as $m) {
			$this->folders->unshare($m);
		}
		$tasks = $this->taskMapper->findByProject($id);
		$taskIds = array_map(static fn (Task $t) => (int)$t->getId(), $tasks);

		$this->db->beginTransaction();
		try {
			$this->assignmentMapper->deleteByIn('task_id', $taskIds);
			$this->taskLabelMapper->deleteByIn('task_id', $taskIds);
			$this->checklistMapper->deleteByIn('task_id', $taskIds);
			$this->dependencyMapper->deleteBy('project_id', $id);
			$this->attachmentMapper->deleteBy('project_id', $id);
			$this->timeEntryMapper->deleteBy('project_id', $id);
			$this->eventMapper->deleteBy('project_id', $id);
			$this->labelMapper->deleteBy('project_id', $id);
			$this->stakeholderMapper->deleteBy('project_id', $id);
			$this->credentialMapper->deleteBy('project_id', $id);
			$this->taskMapper->deleteByProject($id);
			$this->memberMapper->deleteByProject($id);
			$this->projectMapper->delete($project);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		foreach ($taskIds as $tid) {
			try {
				$this->commentsManager->deleteCommentsAtObject(\OCA\GestionProjets\AppInfo\Application::COMMENT_OBJECT_TYPE, (string)$tid);
			} catch (\Throwable) {
			}
		}
		if ($project->getTalkToken()) {
			try {
				$this->talkBroker->deleteConversation((string)$project->getTalkToken());
			} catch (\Throwable) {
			}
		}
	}

	/**
	 * Statistiques des tâches (hors phases).
	 *
	 * @param Task[] $tasks
	 */
	public function computeTaskStats(array $tasks, string $today): array {
		$parentIds = [];
		foreach ($tasks as $t) {
			if ($t->getParentId()) {
				$parentIds[(int)$t->getParentId()] = true;
			}
		}
		$stats = ['total' => 0, 'done' => 0, 'inProgress' => 0, 'overdue' => 0, 'blocked' => 0, 'milestones' => 0, 'progress' => 0];
		$weighted = 0.0;
		$weights = 0.0;
		foreach ($tasks as $t) {
			if (isset($parentIds[(int)$t->getId()]) || $t->getStatus() === 'cancelled') {
				continue;
			}
			if ($t->getType() === 'milestone') {
				$stats['milestones']++;
			}
			$stats['total']++;
			$status = $t->getStatus();
			if ($status === 'done') {
				$stats['done']++;
			} elseif ($status === 'in_progress' || $status === 'review') {
				$stats['inProgress']++;
			} elseif ($status === 'blocked') {
				$stats['blocked']++;
			}
			if ($status !== 'done' && $t->getEndDate() && $t->getEndDate() < $today) {
				$stats['overdue']++;
			}
			$w = 1.0;
			if ($t->getEstimatedHours()) {
				$w = max(0.1, (float)$t->getEstimatedHours());
			} elseif ($t->getStartDate() && $t->getEndDate()) {
				$w = max(1, SchedulingService::toDay($t->getEndDate()) - SchedulingService::toDay($t->getStartDate()) + 1);
			}
			$weights += $w;
			$weighted += $w * ($status === 'done' ? 100 : (int)$t->getProgress());
		}
		$stats['progress'] = $weights > 0 ? (int)round($weighted / $weights) : 0;
		return $stats;
	}

	/**
	 * Tableau de bord détaillé du projet.
	 */
	public function getStats(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId);
		$tasks = $this->taskMapper->findByProject($id);
		$today = $this->time->getDateTime()->format('Y-m-d');
		$stats = $this->computeTaskStats($tasks, $today);

		$byStatus = [];
		$byPriority = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
		$estimated = 0.0;
		$upcoming = [];
		$in14 = (new \DateTimeImmutable($today))->modify('+14 days')->format('Y-m-d');
		foreach ($tasks as $t) {
			$byStatus[$t->getStatus()] = ($byStatus[$t->getStatus()] ?? 0) + 1;
			$byPriority[(int)$t->getPriority()] = ($byPriority[(int)$t->getPriority()] ?? 0) + 1;
			$estimated += (float)$t->getEstimatedHours();
			if ($t->getStatus() !== 'done' && $t->getEndDate() && $t->getEndDate() <= $in14) {
				$upcoming[] = $t->jsonSerialize();
			}
		}
		usort($upcoming, static fn ($a, $b) => strcmp((string)$a['endDate'], (string)$b['endDate']));

		// Temps passé et coût
		$entries = $this->timeEntryMapper->findForProject($id);
		$spent = 0.0;
		$cost = 0.0;
		$rates = [];
		foreach ($this->resourceMapper->findAll() as $r) {
			if ($r->getUserId()) {
				$rates[$r->getUserId()] = (float)$r->getCostRate();
			}
		}
		$byUser = [];
		foreach ($entries as $e) {
			$spent += (float)$e->getHours();
			$cost += (float)$e->getHours() * ($rates[$e->getUserId()] ?? 0.0);
			$byUser[$e->getUserId()] = ($byUser[$e->getUserId()] ?? 0) + (float)$e->getHours();
		}
		$timeByUser = [];
		foreach ($byUser as $uid => $h) {
			$timeByUser[] = ['userId' => $uid, 'displayName' => $this->principals->getUserDisplayName((string)$uid), 'hours' => round($h, 2)];
		}
		usort($timeByUser, static fn ($a, $b) => $b['hours'] <=> $a['hours']);

		// Dépenses saisies dans Cospend : ajoutées au coût du projet
		$laborCost = $cost;
		$expenses = $this->cospend->getTotal($project);
		$cost += $expenses;

		// Avancement prévu (selon les dates du projet) pour indicateur de santé
		$planned = null;
		if ($project->getStartDate() && $project->getEndDate()) {
			$s = SchedulingService::toDay($project->getStartDate());
			$e = SchedulingService::toDay($project->getEndDate());
			$n = SchedulingService::toDay($today);
			$planned = $e > $s ? (int)max(0, min(100, round(($n - $s) / ($e - $s) * 100))) : 100;
		}
		$health = 'good';
		if ($stats['overdue'] > 0 || ($planned !== null && $stats['progress'] + 15 < $planned)) {
			$health = 'warning';
		}
		if (($planned !== null && $stats['progress'] + 30 < $planned) || ($project->getBudget() && $cost > (float)$project->getBudget())) {
			$health = 'critical';
		}

		return [
			'tasks' => $stats,
			'byStatus' => $byStatus,
			'byPriority' => $byPriority,
			'estimatedHours' => round($estimated, 2),
			'spentHours' => round($spent, 2),
			'cost' => round($cost, 2),
			'laborCost' => round($laborCost, 2),
			'expenses' => $project->getCospendProjectId() ? round($expenses, 2) : null,
			'budget' => $project->getBudget(),
			'currency' => $this->settings->get('currency'),
			'plannedProgress' => $planned,
			'health' => $health,
			'upcoming' => array_slice($upcoming, 0, 10),
			'timeByUser' => $timeByUser,
			'attachments' => count($this->attachmentMapper->findBy('project_id', $id)),
		];
	}

	public function createTalkRoom(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		if (!$this->settings->get('enable_talk') || !$this->talkBroker->hasBackend()) {
			throw new ValidationException('Nextcloud Talk n\'est pas disponible');
		}
		if (!$project->getTalkToken()) {
			$moderators = [];
			foreach ($this->principals->expandMembers($this->memberMapper->findByProject($id)) as $uid) {
				$user = $this->principals->getUser($uid);
				if ($user !== null) {
					$moderators[] = $user;
				}
			}
			$this->talk->ensureBot(true);
			$conversation = $this->talkBroker->createConversation((string)$project->getName(), $moderators);
			$project->setTalkToken($conversation->getId());
			$this->projectMapper->update($project);
			$this->events->log($project, null, $userId, 'talk_created', []);
		}
		return $this->serialize($project, $userId);
	}

	/**
	 * Crée ou associe le salon Element / Matrix du projet.
	 */
	public function setupMatrixRoom(int $id, string $userId, ?string $existingRoom): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		if ($existingRoom !== null && trim($existingRoom) !== '') {
			$this->matrix->linkRoom($project, $existingRoom);
		} elseif (!$project->getMatrixRoomId()) {
			$this->matrix->createRoom($project);
		}
		$this->events->log($project, null, $userId, 'matrix_linked', ['roomId' => $project->getMatrixRoomId()], false);
		if ($this->settings->get('matrix_widget')) {
			try {
				$this->matrix->addWidget($project, $this->getWidgetUrl($project));
			} catch (\Throwable $e) {
				// Salon associé dont le bot n'est pas administrateur : le widget pourra être ajouté à la main
				$this->logger->warning('Ajout du widget Matrix impossible : ' . $e->getMessage());
			}
		}
		return $this->getDetail($id, $userId);
	}

	/**
	 * Ajoute ou actualise le widget du projet dans son salon Element.
	 */
	public function addMatrixWidget(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		if (!$this->settings->get('matrix_widget')) {
			throw new ValidationException('Les widgets de projet sont désactivés par l\'administrateur');
		}
		$this->matrix->addWidget($project, $this->getWidgetUrl($project));
		return $this->getDetail($id, $userId);
	}

	/**
	 * Révoque le lien du widget (nouveau jeton) et met à jour le salon si besoin.
	 */
	public function regenerateWidgetToken(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$url = $this->getWidgetUrl($project, true);
		if ($project->getMatrixRoomId() && $this->matrix->isConfigured() && $this->settings->get('matrix_widget')) {
			try {
				$this->matrix->addWidget($project, $url);
			} catch (\Throwable $e) {
				$this->logger->warning('Mise à jour du widget Matrix impossible : ' . $e->getMessage());
			}
		}
		return $this->getDetail($id, $userId);
	}

	/**
	 * Associe (ou dissocie) un tableau Deck au projet.
	 */
	public function setDeckBoard(int $id, string $userId, ?int $boardId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MEMBER);
		$project->setDeckBoardId($boardId ?: null);
		$this->projectMapper->update($project);
		if ($boardId) {
			$this->events->log($project, null, $userId, 'deck_synced', ['boardId' => $boardId], false);
		}
		return $this->getDetail($id, $userId);
	}

	/**
	 * Associe (ou dissocie) un collectif (application Collectives) au projet.
	 */
	public function setCollective(int $id, string $userId, ?int $collectiveId, ?string $path): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$project->setCollectiveId($collectiveId ?: null);
		$project->setCollectivePath($collectiveId ? mb_substr(trim((string)$path), 0, 255) : null);
		$this->projectMapper->update($project);
		if ($collectiveId) {
			$this->events->log($project, null, $userId, 'collective_linked', [], false);
		}
		return $this->getDetail($id, $userId);
	}

	/**
	 * Associe (ou dissocie) le formulaire de demandes du projet (application Formulaires).
	 */
	public function setForm(int $id, string $userId, ?int $formId, ?string $hash): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$project->setFormId($formId ?: null);
		$project->setFormHash($formId && $hash ? mb_substr(preg_replace('/[^A-Za-z0-9]/', '', $hash) ?? '', 0, 64) : null);
		$this->projectMapper->update($project);
		if ($formId) {
			$this->events->log($project, null, $userId, 'form_linked', [], false);
		}
		return $this->getDetail($id, $userId);
	}

	/**
	 * Associe (ou dissocie) l'album collaboratif Photos du projet.
	 */
	public function setPhotosAlbum(int $id, string $userId, ?string $album): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MEMBER);
		$album = $album !== null ? mb_substr(trim($album), 0, 255) : null;
		$project->setPhotosAlbum($album ?: null);
		$project->setPhotosOwner($album ? $userId : null);
		$this->projectMapper->update($project);
		return $this->getDetail($id, $userId);
	}

	/**
	 * Associe (ou dissocie) le projet Cospend de suivi des dépenses (gestionnaires).
	 */
	public function setCospend(int $id, string $userId, ?string $cospendId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$cospendId = $cospendId !== null ? trim($cospendId) : null;
		if ($cospendId) {
			if (!$this->cospend->isAvailable()) {
				throw new ValidationException('L\'intégration Cospend n\'est pas disponible');
			}
			$this->cospend->requireAccess($cospendId, $userId);
		}
		$project->setCospendProjectId($cospendId ?: null);
		$this->projectMapper->update($project);
		$this->events->log($project, null, $userId, 'project_updated', ['fields' => ['cospend']], false);
		return $this->getDetail($id, $userId);
	}

	/**
	 * Utilisateurs de l'équipe (groupes développés) avec leur rôle le plus élevé.
	 *
	 * @return list<array{userId:string, displayName:string, role:string}>
	 */
	public function getTeamUsers(int $id, string $userId): array {
		$this->permissions->requireRole($id, $userId);
		$roles = [];
		foreach ($this->memberMapper->findByProject($id) as $m) {
			foreach ($this->principals->expandMembers([$m]) as $uid) {
				$role = (string)$m->getRole();
				if (!isset($roles[$uid]) || PermissionService::RANK[$role] > PermissionService::RANK[$roles[$uid]]) {
					$roles[$uid] = $role;
				}
			}
		}
		$users = [];
		foreach ($roles as $uid => $role) {
			$users[] = ['userId' => (string)$uid, 'displayName' => $this->principals->getUserDisplayName((string)$uid), 'role' => $role];
		}
		usort($users, static fn ($a, $b) => strcasecmp($a['displayName'], $b['displayName']));
		return $users;
	}

	/**
	 * Flux de veille du projet (News) : adresses http(s), 30 au maximum (gestionnaires).
	 *
	 * @param list<array{url?: string, title?: string}> $feeds
	 */
	public function setNewsFeeds(int $id, string $userId, array $feeds): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$clean = [];
		foreach ($feeds as $f) {
			$url = trim((string)($f['url'] ?? ''));
			if ($url !== '' && !preg_match('#^https?://#i', $url)) {
				$url = 'https://' . $url;
			}
			if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
				throw new ValidationException('Adresse de flux invalide : ' . ($f['url'] ?? ''));
			}
			$clean[$url] = ['url' => mb_substr($url, 0, 2048), 'title' => mb_substr(trim((string)($f['title'] ?? '')), 0, 200)];
		}
		if (count($clean) > 30) {
			throw new ValidationException('30 flux au maximum');
		}
		$project->setNewsFeeds($clean ? (string)json_encode(array_values($clean)) : null);
		$this->projectMapper->update($project);
		return $this->getDetail($id, $userId);
	}

	/**
	 * Crée la carte du projet (Maps) dans le dossier du projet (gestionnaires).
	 */
	public function createMap(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$project->setMapFolderId($this->maps->createMap($project));
		$this->projectMapper->update($project);
		$this->events->log($project, null, $userId, 'map_created', [], false);
		return $this->getDetail($id, $userId);
	}

	public function unlinkMap(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$project->setMapFolderId(null);
		$this->projectMapper->update($project);
		return $this->getDetail($id, $userId);
	}

	/**
	 * Lieux de la carte du projet (null s'il n'y a pas de carte).
	 */
	public function getPlaces(int $id, string $userId): ?array {
		return $this->maps->getPlaces($this->permissions->requireRole($id, $userId));
	}

	/**
	 * Sondages (Polls) rattachés au projet, avec leurs résultats.
	 */
	public function getPolls(int $id, string $userId): array {
		return $this->polls->listForProject($this->permissions->requireRole($id, $userId));
	}

	/**
	 * Associe (ou dissocie) le dossier de signets du projet (application Bookmarks).
	 */
	public function setBookmarks(int $id, string $userId, ?int $folderId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$had = $project->getBookmarksFolderId();
		$project->setBookmarksFolderId($folderId ?: null);
		$project->setBookmarksOwner($folderId ? $userId : null);
		$this->projectMapper->update($project);
		if ($folderId && !$had) {
			$this->events->log($project, null, $userId, 'bookmarks_linked', [], false);
		}
		return $this->getDetail($id, $userId);
	}

	/**
	 * Dépenses du projet (membres du projet).
	 */
	public function getExpenses(int $id, string $userId): ?array {
		$project = $this->permissions->requireRole($id, $userId);
		$expenses = $this->cospend->getExpenses($project);
		if ($expenses === null) {
			return null;
		}
		$budget = $project->getBudget() !== null ? (float)$project->getBudget() : null;
		$expenses['budget'] = $budget;
		return $expenses;
	}

	/**
	 * Associe (ou dissocie) la table de suivi du projet (application Tables).
	 */
	public function setTable(int $id, string $userId, ?int $tableId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MEMBER);
		$project->setTableId($tableId ?: null);
		$this->projectMapper->update($project);
		return $this->getDetail($id, $userId);
	}

	/**
	 * Crée ou associe le canal Mattermost du projet.
	 */
	public function setupMattermostChannel(int $id, string $userId, ?string $existingChannel): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		if ($existingChannel !== null && trim($existingChannel) !== '') {
			$this->mattermost->linkChannel($project, $existingChannel);
		} elseif (!$project->getMattermostChannelId()) {
			$this->mattermost->createChannel($project);
		} else {
			$this->mattermost->syncMembers($project);
		}
		$this->events->log($project, null, $userId, 'mattermost_linked', ['channelId' => $project->getMattermostChannelId()], false);
		return $this->getDetail($id, $userId);
	}

	public function unlinkMattermostChannel(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$this->mattermost->unlinkChannel($project);
		return $this->getDetail($id, $userId);
	}

	/**
	 * Crée ou associe le salon Rocket.Chat du projet (ou y invite l'équipe s'il existe déjà).
	 */
	public function setupRocketchatRoom(int $id, string $userId, ?string $existingRoom): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		if ($existingRoom !== null && trim($existingRoom) !== '') {
			$this->rocketchat->linkRoom($project, $existingRoom);
		} elseif (!$project->getRocketchatRoomId()) {
			$this->rocketchat->createRoom($project);
		} else {
			$this->rocketchat->syncMembers($project);
		}
		$this->events->log($project, null, $userId, 'rocketchat_linked', ['roomId' => $project->getRocketchatRoomId()], false);
		return $this->getDetail($id, $userId);
	}

	public function unlinkRocketchatRoom(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$this->rocketchat->unlinkRoom($project);
		return $this->getDetail($id, $userId);
	}

	public function unlinkMatrixRoom(int $id, string $userId): array {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$this->matrix->unlinkRoom($project);
		return $this->getDetail($id, $userId);
	}

	/**
	 * URL publique (jeton secret) du widget de synthèse du projet.
	 */
	public function getWidgetUrl(Project $project, bool $regenerate = false): string {
		if ($regenerate || !$project->getWidgetToken()) {
			$project->setWidgetToken($this->random->generate(40, ISecureRandom::CHAR_ALPHANUMERIC));
			$this->projectMapper->update($project);
		}
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.widget.show', ['token' => $project->getWidgetToken()]);
	}

	/**
	 * Données en lecture seule affichées par le widget (aucune description, commentaire ni fichier).
	 */
	public function widgetData(Project $project): array {
		$tasks = $this->taskMapper->findByProject((int)$project->getId());
		$today = $this->time->getDateTime()->format('Y-m-d');
		$in14 = (new \DateTimeImmutable($today))->modify('+14 days')->format('Y-m-d');
		$weekAgo = $this->time->getTime() - 7 * 86400;
		$parents = [];
		foreach ($tasks as $t) {
			if ($t->getParentId()) {
				$parents[(int)$t->getParentId()] = true;
			}
		}
		$milestones = [];
		$upcoming = [];
		$overdue = [];
		$recent = [];
		foreach ($tasks as $t) {
			$row = ['id' => (int)$t->getId(), 'title' => (string)$t->getTitle(), 'endDate' => $t->getEndDate(), 'status' => (string)$t->getStatus(),
				'progress' => (int)$t->getProgress()];
			if ($t->getType() === 'milestone') {
				$milestones[] = $row;
				continue;
			}
			if (isset($parents[(int)$t->getId()]) || $t->getStatus() === 'cancelled') {
				continue;
			}
			if ($t->getStatus() === 'done') {
				if ((int)$t->getCompletedAt() >= $weekAgo) {
					$recent[] = $row + ['completedAt' => (int)$t->getCompletedAt()];
				}
			} elseif ($t->getEndDate() && $t->getEndDate() < $today) {
				$overdue[] = $row;
			} elseif ($t->getEndDate() && $t->getEndDate() <= $in14) {
				$upcoming[] = $row;
			}
		}
		$byDate = static fn ($a, $b) => strcmp((string)$a['endDate'], (string)$b['endDate']);
		usort($milestones, $byDate);
		usort($upcoming, $byDate);
		usort($overdue, $byDate);
		usort($recent, static fn ($a, $b) => $b['completedAt'] <=> $a['completedAt']);
		$planned = null;
		if ($project->getStartDate() && $project->getEndDate()) {
			$s = SchedulingService::toDay($project->getStartDate());
			$e = SchedulingService::toDay($project->getEndDate());
			$n = SchedulingService::toDay($today);
			$planned = $e > $s ? (int)max(0, min(100, round(($n - $s) / ($e - $s) * 100))) : 100;
		}
		return [
			'project' => $project,
			'stats' => $this->computeTaskStats($tasks, $today),
			'plannedProgress' => $planned,
			'milestones' => $milestones,
			'upcoming' => array_slice($upcoming, 0, 8),
			'overdue' => array_slice($overdue, 0, 8),
			'recent' => array_slice($recent, 0, 5),
			'today' => $today,
			'projectUrl' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $project->getId()]),
			'ganttUrl' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $project->getId(), 'view' => 'gantt']),
		];
	}

	public function getCalendarUrl(Project $project): string {
		if (!$project->getCalendarToken()) {
			$project->setCalendarToken($this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC));
			$this->projectMapper->update($project);
		}
		return $this->urlGenerator->linkToRouteAbsolute('gestionprojets.calendar.feed', ['token' => $project->getCalendarToken()]);
	}

	public function regenerateCalendarToken(int $id, string $userId): string {
		$project = $this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		$project->setCalendarToken($this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC));
		$this->projectMapper->update($project);
		return $this->getCalendarUrl($project);
	}

	/**
	 * Duplique un projet (structure des tâches, dépendances, étiquettes et membres).
	 */
	/**
	 * Modèles de projets visibles : ceux de l'utilisateur et, pour qui peut créer des projets, tous les autres.
	 */
	public function templates(string $userId): array {
		$canCreate = $this->settings->canCreateProjects($userId);
		$out = [];
		foreach ($this->projectMapper->findTemplates() as $p) {
			$own = $this->permissions->can($p, $userId, PermissionService::ROLE_MANAGER);
			if (!$own && !$canCreate) {
				continue;
			}
			$tasks = $this->taskMapper->findByProject((int)$p->getId());
			$starts = array_filter(array_map(static fn ($t) => $t->getStartDate(), $tasks));
			$ends = array_filter(array_map(static fn ($t) => $t->getEndDate() ?: $t->getStartDate(), $tasks));
			$out[] = [
				'id' => (int)$p->getId(),
				'name' => (string)$p->getName(),
				'description' => $p->getDescription(),
				'color' => $p->getColor(),
				'ownerDisplayName' => $this->principals->getUserDisplayName($p->getOwnerId()),
				'taskCount' => count($tasks),
				'durationDays' => $starts && $ends ? SchedulingService::toDay(max($ends)) - SchedulingService::toDay(min($starts)) + 1 : null,
				'canEdit' => $own,
				'members' => count($this->memberMapper->findByProject((int)$p->getId())) - 1,
			];
		}
		return $out;
	}

	/**
	 * Enregistre un projet comme modèle (phases, tâches, checklists, durées, modules, automatisations, équipe, contrats).
	 */
	public function saveAsTemplate(int $id, string $userId, string $name): Project {
		$this->permissions->requireRole($id, $userId, PermissionService::ROLE_MANAGER);
		return $this->duplicate($id, $userId, $name, 0, ['template' => true, 'team' => true]);
	}

	/**
	 * Nouveau projet à partir d'un modèle : dates recalées pour commencer au $startDate.
	 */
	public function fromTemplate(int $templateId, string $userId, array $input): Project {
		$name = trim((string)($input['name'] ?? ''));
		if ($name === '') {
			throw new ValidationException('Le nom du projet est obligatoire');
		}
		try {
			$template = $this->projectMapper->find($templateId);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			throw new NotFoundException('Modèle introuvable');
		}
		if (!$template->getIsTemplate()) {
			throw new ValidationException('Ce projet n\'est pas un modèle');
		}
		$shift = 0;
		$start = (string)($input['startDate'] ?? '');
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
			$starts = array_filter(array_map(static fn ($t) => $t->getStartDate(), $this->taskMapper->findByProject($templateId)));
			$from = $starts ? min($starts) : $template->getStartDate();
			if ($from) {
				$shift = SchedulingService::toDay($start) - SchedulingService::toDay($from);
			}
		}
		$copy = $this->duplicate($templateId, $userId, $name, $shift, ['team' => !empty($input['team']), 'code' => $input['code'] ?? null]);
		if ($start !== '' && !$copy->getStartDate()) {
			$copy->setStartDate($start);
			$this->projectMapper->update($copy);
		}
		return $copy;
	}

	/**
	 * @param array{template?: bool, team?: bool, code?: mixed} $options
	 */
	public function duplicate(int $id, string $userId, string $name, int $shiftDays = 0, array $options = []): Project {
		try {
			$source = $this->projectMapper->find($id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			throw new NotFoundException('Projet introuvable');
		}
		if (!$source->getIsTemplate() || !$this->settings->canCreateProjects($userId)) {
			$source = $this->permissions->requireRole($id, $userId);
		}
		$copy = $this->create($userId, [
			'_template' => !empty($options['template']),
			'name' => $name,
			'description' => $source->getDescription(),
			'color' => $source->getColor(),
			'code' => array_key_exists('code', $options) && $options['code'] !== null ? (string)$options['code'] : $source->getCode(),
			'budget' => $source->getBudget(),
			'startDate' => $this->shift($source->getStartDate(), $shiftDays),
			'endDate' => $this->shift($source->getEndDate(), $shiftDays),
			'hiddenModules' => json_decode((string)$source->getHiddenModules(), true) ?: [],
		]);
		$cid = (int)$copy->getId();
		$labelMap = [];
		foreach ($this->labelMapper->findBy('project_id', $id) as $l) {
			$nl = new \OCA\GestionProjets\Db\Label();
			$nl->setProjectId($cid);
			$nl->setName($l->getName());
			$nl->setColor($l->getColor());
			$labelMap[(int)$l->getId()] = (int)$this->labelMapper->insert($nl)->getId();
		}
		$tasks = $this->taskMapper->findByProject($id);
		$idMap = [];
		// Insertion dans l'ordre parent → enfant
		$pending = $tasks;
		$now = $this->time->getTime();
		$guard = 0;
		while ($pending !== [] && $guard++ < 100) {
			$next = [];
			foreach ($pending as $t) {
				$pid = $t->getParentId();
				if ($pid && !isset($idMap[(int)$pid])) {
					$next[] = $t;
					continue;
				}
				$n = new Task();
				$n->setProjectId($cid);
				$n->setParentId($pid ? $idMap[(int)$pid] : null);
				foreach (['title', 'description', 'type', 'priority', 'estimatedHours', 'color', 'sortOrder'] as $f) {
					$n->{'set' . ucfirst($f)}($t->{'get' . ucfirst($f)}());
				}
				$n->setStatus('todo');
				$n->setProgress(0);
				$n->setStartDate($this->shift($t->getStartDate(), $shiftDays));
				$n->setEndDate($this->shift($t->getEndDate(), $shiftDays));
				$n->setCreatedBy($userId);
				$n->setCreatedAt($now);
				$n->setUpdatedAt($now);
				$idMap[(int)$t->getId()] = (int)$this->taskMapper->insert($n)->getId();
			}
			$pending = $next;
		}
		foreach ($this->dependencyMapper->findBy('project_id', $id) as $d) {
			if (!isset($idMap[(int)$d->getPredecessorId()], $idMap[(int)$d->getSuccessorId()])) {
				continue;
			}
			$nd = new \OCA\GestionProjets\Db\Dependency();
			$nd->setProjectId($cid);
			$nd->setPredecessorId($idMap[(int)$d->getPredecessorId()]);
			$nd->setSuccessorId($idMap[(int)$d->getSuccessorId()]);
			$nd->setType($d->getType());
			$nd->setLagDays($d->getLagDays());
			$this->dependencyMapper->insert($nd);
		}
		$taskIds = array_keys($idMap);
		foreach ($this->taskLabelMapper->findByIn('task_id', $taskIds) as $tl) {
			if (!isset($labelMap[(int)$tl->getLabelId()])) {
				continue;
			}
			$n = new \OCA\GestionProjets\Db\TaskLabel();
			$n->setTaskId($idMap[(int)$tl->getTaskId()]);
			$n->setLabelId($labelMap[(int)$tl->getLabelId()]);
			$this->taskLabelMapper->insert($n);
		}
		foreach ($this->checklistMapper->findByIn('task_id', $taskIds) as $c) {
			$n = new \OCA\GestionProjets\Db\ChecklistItem();
			$n->setTaskId($idMap[(int)$c->getTaskId()]);
			$n->setTitle($c->getTitle());
			$n->setDone(false);
			$n->setSortOrder($c->getSortOrder());
			$this->checklistMapper->insert($n);
		}
		$this->copyRules($id, $cid, $userId, $labelMap);
		$this->copyContracts($id, $cid);
		if (!empty($options['team'])) {
			$this->copyTeam($source, $copy, $userId, !empty($options['template']));
		}
		return $copy;
	}

	/** @param array<int, int> $labelMap */
	private function copyRules(int $from, int $to, string $userId, array $labelMap): void {
		$rules = \OCP\Server::get(\OCA\GestionProjets\Db\RuleMapper::class);
		foreach ($rules->findBy('project_id', $from) as $r) {
			$n = new \OCA\GestionProjets\Db\Rule();
			$n->setProjectId($to);
			$n->setName($r->getName());
			$n->setEnabled($r->getEnabled());
			$n->setTriggerType($r->getTriggerType());
			$value = $r->getTriggerValue();
			if ($r->getTriggerType() === 'label_added' && $value !== null && $value !== '' && isset($labelMap[(int)$value])) {
				$value = (string)$labelMap[(int)$value];
			}
			$n->setTriggerValue($value);
			$n->setConditions($r->getConditions());
			$actions = json_decode((string)$r->getActions(), true);
			if (is_array($actions)) {
				foreach ($actions as &$a) {
					if (is_array($a) && ($a['type'] ?? '') === 'add_label' && isset($labelMap[(int)($a['value'] ?? 0)])) {
						$a['value'] = $labelMap[(int)$a['value']];
					}
				}
				unset($a);
				$n->setActions(json_encode($actions));
			} else {
				$n->setActions($r->getActions());
			}
			$n->setCreatedBy($userId);
			$n->setCreatedAt($this->time->getTime());
			$n->setRunCount(0);
			$rules->insert($n);
		}
	}

	private function copyContracts(int $from, int $to): void {
		$contracts = \OCP\Server::get(\OCA\GestionProjets\Db\ContractMapper::class);
		foreach ($contracts->findBy('project_id', $from) as $c) {
			$n = new \OCA\GestionProjets\Db\Contract();
			foreach (['name', 'clientName', 'delays', 'hoursStart', 'hoursEnd', 'allTasks', 'active'] as $f) {
				$n->{'set' . ucfirst($f)}($c->{'get' . ucfirst($f)}());
			}
			$n->setProjectId($to);
			$n->setCreatedAt($this->time->getTime());
			$contracts->insert($n);
		}
	}

	/** Équipe du projet source (hors créateur) ; dans un modèle, membres enregistrés sans partage ni notification. */
	private function copyTeam(Project $source, Project $copy, string $userId, bool $template): void {
		foreach ($this->memberMapper->findByProject((int)$source->getId()) as $m) {
			if ($m->getType() === 'user' && $m->getPrincipal() === $userId) {
				continue;
			}
			try {
				if ($template) {
					$n = new Member();
					$n->setProjectId((int)$copy->getId());
					$n->setType($m->getType());
					$n->setPrincipal($m->getPrincipal());
					$n->setRole($m->getRole());
					$n->setCreatedAt($this->time->getTime());
					$this->memberMapper->insert($n);
				} else {
					\OCP\Server::get(MemberService::class)->add((int)$copy->getId(), $userId, (string)$m->getType(), (string)$m->getPrincipal(), (string)$m->getRole());
				}
			} catch (\Throwable $e) {
				\OCP\Server::get(\Psr\Log\LoggerInterface::class)->info('Membre non repris : ' . $e->getMessage());
			}
		}
		$this->permissions->clearCache();
	}

	private function shift(?string $date, int $days): ?string {
		if (!$date || $days === 0) {
			return $date;
		}
		return SchedulingService::fromDay(SchedulingService::toDay($date) + $days);
	}
}
