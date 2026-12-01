<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\Report;
use OCA\GestionProjets\Db\StockItem;
use OCA\GestionProjets\Db\StockItemMapper;
use OCA\GestionProjets\Db\StockMove;
use OCA\GestionProjets\Db\StockMoveMapper;
use OCA\GestionProjets\Exception\ForbiddenException;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Stock de pièces et fournitures : catalogue, entrées, sorties et inventaires. Les pièces saisies dans un rapport
 * d'intervention sont déduites du stock et leur coût s'ajoute au coût réel du projet ; sous le seuil minimum, les
 * gestionnaires du stock sont prévenus et la pièce apparaît dans la liste à commander.
 */
class StockService {
	public const KINDS = ['in', 'out', 'adjust'];

	public function __construct(
		private StockItemMapper $items,
		private StockMoveMapper $moves,
		private ProjectMapper $projects,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private SettingsService $settings,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private INotificationManager $notifications,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	// ------------------------------------------------------------------ droits

	/** Gestionnaires du stock : administrateurs et groupes choisis (sinon ceux qui peuvent créer des projets) */
	public function canManage(string $userId): bool {
		if ($this->groupManager->isAdmin($userId)) {
			return true;
		}
		$groups = (array)$this->settings->get('stock_managers');
		if ($groups === []) {
			return $this->settings->canCreateProjects($userId);
		}
		$user = $this->userManager->get($userId);
		return $user !== null && array_intersect($groups, $this->groupManager->getUserGroupIds($user)) !== [];
	}

	private function requireManager(string $userId): void {
		if (!$this->canManage($userId)) {
			throw new ForbiddenException('Seuls les gestionnaires du stock peuvent faire cette opération');
		}
	}

	/** @return string[] */
	private function managers(): array {
		$uids = [];
		foreach ($this->groupManager->get('admin')?->getUsers() ?? [] as $u) {
			$uids[] = $u->getUID();
		}
		foreach ((array)$this->settings->get('stock_managers') as $gid) {
			foreach ($this->groupManager->get((string)$gid)?->getUsers() ?? [] as $u) {
				$uids[] = $u->getUID();
			}
		}
		return array_values(array_unique($uids));
	}

	// ------------------------------------------------------------------ catalogue

	public function list(string $userId, bool $archived = false): array {
		$out = [];
		foreach ($this->items->all() as $i) {
			if (!$archived && $i->getActive() === false) {
				continue;
			}
			$out[] = $this->serialize($i);
		}
		usort($out, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
		return ['items' => $out, 'canManage' => $this->canManage($userId), 'currency' => $this->settings->get('currency')];
	}

	public function get(int $id): StockItem {
		try {
			return $this->items->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Pièce introuvable');
		}
	}

	public function create(string $userId, array $input): array {
		$this->requireManager($userId);
		$i = new StockItem();
		$i->setQuantity(0.0);
		$i->setActive(true);
		$i->setAlerted(false);
		$i->setCreatedAt($this->time->getTime());
		$this->apply($i, $input);
		$i->setUpdatedAt($this->time->getTime());
		$i = $this->items->insert($i);
		$initial = self::number($input['quantity'] ?? null);
		if ($initial !== null && $initial != 0.0) {
			$this->record($i, 'adjust', $initial, $userId, 'Stock initial');
		}
		return $this->serialize($this->get((int)$i->getId()));
	}

	public function update(int $id, string $userId, array $input): array {
		$this->requireManager($userId);
		$i = $this->get($id);
		$this->apply($i, $input);
		if (array_key_exists('active', $input)) {
			$i->setActive((bool)$input['active']);
		}
		$i->setUpdatedAt($this->time->getTime());
		$this->items->update($i);
		$this->checkAlert($i, $userId);
		return $this->serialize($i);
	}

	private function apply(StockItem $i, array $input): void {
		if (array_key_exists('name', $input) || $i->getName() === null) {
			$name = trim((string)($input['name'] ?? ''));
			if ($name === '') {
				throw new ValidationException('Le nom de la pièce est obligatoire');
			}
			$i->setName(mb_substr($name, 0, 255));
		}
		foreach (['reference' => 128, 'unit' => 32, 'location' => 255, 'supplier' => 255] as $field => $max) {
			if (array_key_exists($field, $input)) {
				$v = trim((string)$input[$field]);
				$i->{'set' . ucfirst($field)}($v !== '' ? mb_substr($v, 0, $max) : null);
			}
		}
		foreach (['minQuantity', 'unitCost'] as $field) {
			if (array_key_exists($field, $input)) {
				$v = self::number($input[$field]);
				if ($v !== null && $v < 0) {
					throw new ValidationException('Valeur négative impossible');
				}
				$i->{'set' . ucfirst($field)}($v);
			}
		}
	}

	public static function number(mixed $v): ?float {
		if ($v === null || $v === '' || (is_string($v) && trim($v) === '')) {
			return null;
		}
		$s = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string)$v);
		if (!is_numeric($s)) {
			return null;
		}
		return round((float)$s, 3);
	}

	// ------------------------------------------------------------------ mouvements

	/**
	 * Entrée (réception), sortie (consommation) ou inventaire (quantité comptée).
	 */
	public function move(int $id, string $userId, array $input): array {
		$i = $this->get($id);
		$kind = (string)($input['kind'] ?? '');
		if (!in_array($kind, self::KINDS, true)) {
			throw new ValidationException('Type de mouvement inconnu');
		}
		$qty = self::number($input['quantity'] ?? null);
		if ($qty === null || ($kind !== 'adjust' && $qty <= 0) || ($kind === 'adjust' && $qty < 0)) {
			throw new ValidationException('Quantité invalide');
		}
		$projectId = !empty($input['projectId']) ? (int)$input['projectId'] : null;
		$taskId = !empty($input['taskId']) ? (int)$input['taskId'] : null;
		if ($kind === 'out' && $projectId !== null) {
			// Sortie pour un projet : un membre du projet suffit
			$this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MEMBER);
		} else {
			$this->requireManager($userId);
		}
		if ($kind === 'in' && ($cost = self::number($input['unitCost'] ?? null)) !== null) {
			// Coût moyen pondéré à la réception
			$current = max(0.0, (float)$i->getQuantity());
			$old = (float)($i->getUnitCost() ?? $cost);
			$i->setUnitCost(round(($current * $old + $qty * $cost) / max(0.001, $current + $qty), 4));
		}
		$delta = match ($kind) {
			'in' => $qty,
			'out' => -$qty,
			default => $qty - (float)$i->getQuantity(),
		};
		$this->record($i, $kind, $delta, $userId, trim((string)($input['comment'] ?? '')) ?: null, $projectId, $taskId);
		return $this->serialize($this->get($id));
	}

	private function record(StockItem $i, string $kind, float $delta, string $userId, ?string $comment = null,
		?int $projectId = null, ?int $taskId = null, ?int $reportId = null): StockMove {
		$m = new StockMove();
		$m->setItemId((int)$i->getId());
		$m->setKind($kind);
		$m->setQuantity(round($delta, 3));
		$m->setUnitCost($i->getUnitCost());
		$m->setUserId($userId);
		$m->setComment($comment !== null ? mb_substr($comment, 0, 500) : null);
		$m->setProjectId($projectId);
		$m->setTaskId($taskId);
		$m->setReportId($reportId);
		$m->setCreatedAt($this->time->getTime());
		$m = $this->moves->insert($m);
		$i->setQuantity(round((float)$i->getQuantity() + $delta, 3));
		$i->setUpdatedAt($this->time->getTime());
		$this->items->update($i);
		$this->checkAlert($i, $userId, $projectId);
		return $m;
	}

	/**
	 * Pièces d'un rapport d'intervention liées au catalogue : sorties de stock imputées au projet.
	 *
	 * @param list<array{label: string, qty: string, itemId?: int|null}> $parts
	 */
	public function consumeForReport(Report $r, array $parts, string $userId): int {
		$n = 0;
		foreach ($parts as $p) {
			if (empty($p['itemId'])) {
				continue;
			}
			$qty = self::number($p['qty'] ?? null) ?? 1.0;
			if ($qty <= 0) {
				continue;
			}
			try {
				$i = $this->get((int)$p['itemId']);
			} catch (NotFoundException) {
				continue;
			}
			$this->record($i, 'out', -$qty, $userId, 'Rapport ' . $r->getNumber(), (int)$r->getProjectId(), (int)$r->getTaskId(), (int)$r->getId());
			$n++;
		}
		return $n;
	}

	public function history(int $id, string $userId): array {
		$this->get($id);
		$projects = [];
		$out = [];
		foreach (array_reverse($this->moves->findBy('item_id', $id)) as $m) {
			$pid = $m->getProjectId();
			if ($pid && !isset($projects[$pid])) {
				try {
					$projects[$pid] = $this->projects->find((int)$pid)->getName();
				} catch (\Throwable) {
					$projects[$pid] = null;
				}
			}
			$out[] = [
				'id' => (int)$m->getId(),
				'kind' => $m->getKind(),
				'quantity' => (float)$m->getQuantity(),
				'unitCost' => $m->getUnitCost(),
				'projectId' => $pid,
				'projectName' => $pid ? $projects[$pid] : null,
				'taskId' => $m->getTaskId(),
				'reportId' => $m->getReportId(),
				'userName' => $this->principals->getUserDisplayName((string)$m->getUserId()),
				'comment' => $m->getComment(),
				'createdAt' => (int)$m->getCreatedAt(),
			];
			if (count($out) >= 200) {
				break;
			}
		}
		return $out;
	}

	/** Coût des pièces consommées par un projet (sorties moins retours) */
	public function projectCost(int $projectId): float {
		$cost = 0.0;
		foreach ($this->moves->findBy('project_id', $projectId) as $m) {
			$cost += -(float)$m->getQuantity() * (float)($m->getUnitCost() ?? 0);
		}
		return round($cost, 2);
	}

	/** Pièces sous le seuil, avec la quantité proposée pour revenir au double du seuil */
	public function toOrder(string $userId): array {
		$out = [];
		foreach ($this->items->all() as $i) {
			if ($i->getActive() === false || $i->getMinQuantity() === null || (float)$i->getQuantity() > (float)$i->getMinQuantity()) {
				continue;
			}
			$row = $this->serialize($i);
			$row['suggested'] = max(1.0, round(2 * (float)$i->getMinQuantity() - (float)$i->getQuantity(), 2));
			$out[] = $row;
		}
		usort($out, static fn ($a, $b) => strcasecmp((string)$a['supplier'] . $a['name'], (string)$b['supplier'] . $b['name']));
		return $out;
	}

	public function exportCsv(string $userId): string {
		$f = fopen('php://temp', 'r+');
		fwrite($f, "\xEF\xBB\xBF");
		fputcsv($f, ['Référence', 'Désignation', 'Unité', 'Quantité', 'Seuil', 'Coût unitaire', 'Valeur', 'Emplacement', 'Fournisseur', 'À commander'], ';', '"', '');
		foreach ($this->list($userId)['items'] as $i) {
			$fr = static fn ($v) => $v === null ? '' : str_replace('.', ',', (string)$v);
			fputcsv($f, [$i['reference'], $i['name'], $i['unit'], $fr($i['quantity']), $fr($i['minQuantity']), $fr($i['unitCost']),
				$fr($i['value']), $i['location'], $i['supplier'], $i['low'] ? 'oui' : ''], ';', '"', '');
		}
		rewind($f);
		$csv = (string)stream_get_contents($f);
		fclose($f);
		return $csv;
	}

	// ------------------------------------------------------------------ alertes

	/**
	 * Destinataires de l'alerte : administrateurs et gestionnaires du stock ; sans groupe
	 * gestionnaire configuré, aussi le responsable du projet concerné et l'auteur du mouvement.
	 *
	 * @return string[]
	 */
	private function alertRecipients(string $userId, ?int $projectId): array {
		$uids = $this->managers();
		if ((array)$this->settings->get('stock_managers') === []) {
			if ($projectId !== null) {
				try {
					$owner = $this->projects->find($projectId)->getOwnerId();
					if ($owner) {
						$uids[] = $owner;
					}
				} catch (\Throwable) {
				}
			}
			if ($userId !== '' && $this->canManage($userId)) {
				$uids[] = $userId;
			}
		}
		return array_values(array_unique($uids));
	}

	private function checkAlert(StockItem $i, string $userId = '', ?int $projectId = null): void {
		$low = $i->getMinQuantity() !== null && $i->getActive() !== false && (float)$i->getQuantity() <= (float)$i->getMinQuantity();
		if ($low && !$i->getAlerted()) {
			$i->setAlerted(true);
			$this->items->update($i);
			foreach ($this->alertRecipients($userId, $projectId) as $uid) {
				try {
					$n = $this->notifications->createNotification();
					$n->setApp(Application::APP_ID)
						->setUser($uid)
						->setDateTime($this->time->getDateTime())
						->setObject('stock', (string)$i->getId())
						->setSubject('stock_low', [
							'name' => $i->getName(), 'reference' => $i->getReference(),
							'quantity' => (float)$i->getQuantity(), 'min' => (float)$i->getMinQuantity(), 'unit' => $i->getUnit(),
						]);
					$this->notifications->notify($n);
				} catch (\Throwable $e) {
					$this->logger->warning('Alerte de stock impossible : ' . $e->getMessage());
				}
			}
		} elseif (!$low && $i->getAlerted()) {
			$i->setAlerted(false);
			$this->items->update($i);
		}
	}

	public function serialize(StockItem $i): array {
		$q = (float)$i->getQuantity();
		return [
			'id' => (int)$i->getId(),
			'name' => $i->getName(),
			'reference' => $i->getReference(),
			'unit' => $i->getUnit(),
			'quantity' => $q,
			'minQuantity' => $i->getMinQuantity(),
			'unitCost' => $i->getUnitCost(),
			'value' => $i->getUnitCost() !== null ? round(max(0, $q) * (float)$i->getUnitCost(), 2) : null,
			'location' => $i->getLocation(),
			'supplier' => $i->getSupplier(),
			'active' => $i->getActive() !== false,
			'low' => $i->getMinQuantity() !== null && $q <= (float)$i->getMinQuantity(),
		];
	}
}
