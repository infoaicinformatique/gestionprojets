<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\App\IAppManager;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Intégration Cospend : dépenses du projet.
 *
 * Le projet Cospend est créé (ou choisi) depuis le navigateur avec l'API de Cospend et la session de
 * l'utilisateur ; ce service lit ensuite ses dépenses dans les tables de Cospend (lecture seule) pour
 * les intégrer au coût du projet, au budget et aux tâches.
 *
 * Une dépense est rattachée à une tâche par le lien de la tâche placé dans son commentaire.
 */
class CospendService {
	/** Catégorie « Remboursement » de Cospend : un remboursement entre membres n'est pas une dépense. */
	private const CATEGORY_REIMBURSEMENT = -11;

	public function __construct(
		private IDBConnection $db,
		private IAppManager $appManager,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IURLGenerator $urlGenerator,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('cospend_integration') && $this->appManager->isInstalled('cospend');
	}

	public function projectUrl(string $cospendId): string {
		return $this->urlGenerator->getAbsoluteURL('/index.php/apps/cospend/p/' . rawurlencode($cospendId));
	}

	/**
	 * Vérifie que l'utilisateur a accès au projet Cospend (propriétaire ou partage utilisateur ou groupe).
	 */
	public function requireAccess(string $cospendId, string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('user_id')->from('cospend_projects')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($cospendId)));
		$row = $qb->executeQuery()->fetch();
		if ($row === false) {
			throw new ValidationException('Projet Cospend introuvable');
		}
		if ($row['user_id'] === $userId) {
			return;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('type', 'user_id')->from('cospend_shares')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($cospendId)))
			->andWhere($qb->expr()->in('type', $qb->createNamedParameter(['u', 'g'], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$user = $this->userManager->get($userId);
		while ($share = $result->fetch()) {
			if ($share['type'] === 'u' && $share['user_id'] === $userId) {
				return;
			}
			if ($share['type'] === 'g' && $user !== null && $this->groupManager->isInGroup($userId, (string)$share['user_id'])) {
				return;
			}
		}
		throw new ValidationException('Vous n\'avez pas accès à ce projet Cospend');
	}

	/**
	 * Dépenses du projet Cospend associé : total, répartitions et liste des dépenses.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getExpenses(Project $project): ?array {
		$cospendId = $project->getCospendProjectId();
		if (!$cospendId || !$this->isAvailable()) {
			return null;
		}
		try {
			return $this->readExpenses((int)$project->getId(), $cospendId);
		} catch (\Throwable $e) {
			$this->logger->warning('Lecture des dépenses Cospend impossible : ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
	}

	/**
	 * Montant total des dépenses (0 si aucun projet Cospend).
	 */
	public function getTotal(Project $project): float {
		return (float)($this->getExpenses($project)['total'] ?? 0.0);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readExpenses(int $projectId, string $cospendId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('name', 'currency_name')->from('cospend_projects')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($cospendId)));
		$info = $qb->executeQuery()->fetch() ?: ['name' => $cospendId, 'currency_name' => null];

		$members = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'name', 'user_id', 'color')->from('cospend_members')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($cospendId)));
		$result = $qb->executeQuery();
		while ($m = $result->fetch()) {
			$members[(int)$m['id']] = ['name' => (string)$m['name'], 'userId' => $m['user_id'] ?: null];
		}
		$result->closeCursor();

		$categories = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'name', 'color', 'encoded_icon')->from('cospend_categories')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($cospendId)));
		$result = $qb->executeQuery();
		while ($c = $result->fetch()) {
			$categories[(int)$c['id']] = ['name' => (string)$c['name'], 'color' => $c['color'] ?: '#888888', 'icon' => $c['encoded_icon'] ? urldecode((string)$c['encoded_icon']) : ''];
		}
		$result->closeCursor();

		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'what', 'amount', 'timestamp', 'comment', 'payer_id', 'category_id')->from('cospend_bills')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($cospendId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
			->orderBy('timestamp', 'DESC')
			->addOrderBy('id', 'DESC');
		$result = $qb->executeQuery();

		$total = 0.0;
		$count = 0;
		$byCategory = [];
		$byPayer = [];
		$byTask = [];
		$bills = [];
		$taskPattern = '#/apps/gestionprojets/projects/' . $projectId . '/tasks/(\d+)#';
		while ($b = $result->fetch()) {
			$categoryId = $b['category_id'] !== null ? (int)$b['category_id'] : 0;
			if ($categoryId === self::CATEGORY_REIMBURSEMENT) {
				continue;
			}
			$amount = (float)$b['amount'];
			$total += $amount;
			$count++;
			$category = $categories[$categoryId] ?? ['name' => 'Sans catégorie', 'color' => '#999999', 'icon' => ''];
			$byCategory[$categoryId] ??= ['id' => $categoryId, 'amount' => 0.0] + $category;
			$byCategory[$categoryId]['amount'] += $amount;
			$payer = $members[(int)$b['payer_id']] ?? ['name' => '?', 'userId' => null];
			$byPayer[(int)$b['payer_id']] ??= ['amount' => 0.0] + $payer;
			$byPayer[(int)$b['payer_id']]['amount'] += $amount;
			$taskId = preg_match($taskPattern, (string)$b['comment'], $m) ? (int)$m[1] : null;
			if ($taskId !== null) {
				$byTask[$taskId] = ($byTask[$taskId] ?? 0.0) + $amount;
			}
			if (count($bills) < 200) {
				$bills[] = [
					'id' => (int)$b['id'],
					'what' => (string)$b['what'],
					'amount' => round($amount, 2),
					'date' => date('Y-m-d', (int)$b['timestamp']),
					'payer' => $payer['name'],
					'payerUserId' => $payer['userId'],
					'category' => $category['name'],
					'categoryColor' => $category['color'],
					'categoryIcon' => $category['icon'],
					'taskId' => $taskId,
					'url' => $this->urlGenerator->getAbsoluteURL('/index.php/apps/cospend/p/' . rawurlencode($cospendId) . '/b/' . $b['id']),
				];
			}
		}
		$result->closeCursor();

		$round = static function (array $rows): array {
			$rows = array_values(array_map(static function ($r) {
				$r['amount'] = round($r['amount'], 2);
				return $r;
			}, $rows));
			usort($rows, static fn ($a, $b) => $b['amount'] <=> $a['amount']);
			return $rows;
		};
		return [
			'cospendProjectId' => $cospendId,
			'name' => (string)$info['name'],
			'currency' => $info['currency_name'] ?: $this->settings->get('currency'),
			'url' => $this->projectUrl($cospendId),
			'total' => round($total, 2),
			'count' => $count,
			'byCategory' => $round($byCategory),
			'byPayer' => $round($byPayer),
			'byTask' => (object)array_map(static fn ($v) => round($v, 2), $byTask),
			'bills' => $bills,
		];
	}
}
