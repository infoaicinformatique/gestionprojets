<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<Risk>
 */
class RiskMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_risks', Risk::class);
	}

	/**
	 * Risques ouverts dont la date de revue est atteinte et dont le responsable n'a pas encore été prévenu ce jour.
	 *
	 * @return Risk[]
	 */
	public function findReviewDue(string $today): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('status', $qb->createNamedParameter(['open', 'mitigating'], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->isNotNull('review_date'))
			->andWhere($qb->expr()->lte('review_date', $qb->createNamedParameter($today)))
			->andWhere($qb->expr()->orX($qb->expr()->isNull('reminded_on'), $qb->expr()->neq('reminded_on', $qb->createNamedParameter($today))));
		return $this->findEntities($qb);
	}
}
