<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Rule>
 */
class RuleMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_rules', Rule::class);
	}

	/** @return Rule[] règles actives d'un projet pour ces déclencheurs */
	public function findEnabled(int $projectId, array $triggers): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->in('trigger_type', $qb->createNamedParameter($triggers, IQueryBuilder::PARAM_STR_ARRAY)));
		return $this->findEntities($qb);
	}

	/** @return Rule[] règles actives à déclenchement dans le temps (tous projets) */
	public function findTimed(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->in('trigger_type', $qb->createNamedParameter(['overdue', 'due_soon'], IQueryBuilder::PARAM_STR_ARRAY)));
		return $this->findEntities($qb);
	}
}
