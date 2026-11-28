<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<SavedView>
 */
class SavedViewMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_views', SavedView::class);
	}

	/**
	 * Vues d'un projet visibles par un utilisateur : les siennes et celles partagées.
	 *
	 * @return SavedView[]
	 */
	public function findVisible(int $projectId, string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('user_id', $qb->createNamedParameter($userId)),
				$qb->expr()->eq('shared', $qb->createNamedParameter(true, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_BOOL)),
			))
			->orderBy('name');
		return $this->findEntities($qb);
	}
}
