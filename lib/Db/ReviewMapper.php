<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Review>
 */
class ReviewMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_reviews', Review::class);
	}

	/** Réunion en cours du projet */
	public function findOpen(int $projectId): ?Review {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('ended_at'))
			->orderBy('id', 'DESC')->setMaxResults(1);
		return $this->findEntities($qb)[0] ?? null;
	}

	/**
	 * Réunions terminées du projet, les plus récentes d'abord.
	 *
	 * @return Review[]
	 */
	public function findEnded(int $projectId, int $limit = 20): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('ended_at'))
			->orderBy('ended_at', 'DESC')->setMaxResults($limit);
		return $this->findEntities($qb);
	}
}
