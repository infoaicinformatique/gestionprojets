<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Event>
 */
class EventMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_events', Event::class);
	}

	/**
	 * @return Event[]
	 */
	public function findForProject(int $projectId, ?int $taskId = null, ?int $before = null, int $limit = 50): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		if ($taskId !== null) {
			$qb->andWhere($qb->expr()->eq('task_id', $qb->createNamedParameter($taskId, IQueryBuilder::PARAM_INT)));
		}
		if ($before !== null) {
			$qb->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($before, IQueryBuilder::PARAM_INT)));
		}
		$qb->orderBy('id', 'DESC')->setMaxResults(min(max($limit, 1), 200));
		return $this->findEntities($qb);
	}

	/**
	 * Nombre d'événements par projet et par action depuis une date, hors actions d'un utilisateur.
	 *
	 * @param int[] $projectIds
	 * @return array<int, array<string, int>> projet → action → nombre
	 */
	public function countSince(array $projectIds, int $since, string $excludeUser = ''): array {
		if ($projectIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('project_id', 'action')->selectAlias($qb->func()->count('id'), 'n')
			->from($this->getTableName())
			->where($qb->expr()->in('project_id', $qb->createNamedParameter($projectIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->gte('created_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->groupBy('project_id', 'action');
		if ($excludeUser !== '') {
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('user_id'),
				$qb->expr()->neq('user_id', $qb->createNamedParameter($excludeUser)),
			));
		}
		$out = [];
		$res = $qb->executeQuery();
		while ($row = $res->fetch()) {
			$out[(int)$row['project_id']][(string)$row['action']] = (int)$row['n'];
		}
		$res->closeCursor();
		return $out;
	}
}
