<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<RuleRun>
 */
class RuleRunMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_rule_runs', RuleRun::class);
	}

	public function exists(int $ruleId, int $taskId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('rule_id', $qb->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('task_id', $qb->createNamedParameter($taskId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$res = $qb->executeQuery();
		$found = $res->fetch() !== false;
		$res->closeCursor();
		return $found;
	}

	/** @return RuleRun[] dernières exécutions des règles données */
	public function recent(array $ruleIds, int $limit = 30): array {
		if ($ruleIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('rule_id', $qb->createNamedParameter($ruleIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->orderBy('id', 'DESC')->setMaxResults($limit);
		return $this->findEntities($qb);
	}
}
