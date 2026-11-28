<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Absence>
 */
class AbsenceMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_absences', Absence::class);
	}

	/**
	 * Absences qui chevauchent une période (tous les utilisateurs, ou ceux donnés).
	 *
	 * @param string[]|null $userIds
	 * @return Absence[]
	 */
	public function findOverlapping(string $from, string $to, ?array $userIds = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->lte('start_date', $qb->createNamedParameter($to)))
			->andWhere($qb->expr()->gte('end_date', $qb->createNamedParameter($from)))
			->orderBy('start_date');
		if ($userIds !== null) {
			if ($userIds === []) {
				return [];
			}
			$qb->andWhere($qb->expr()->in('user_id', $qb->createNamedParameter($userIds, IQueryBuilder::PARAM_STR_ARRAY)));
		}
		return $this->findEntities($qb);
	}

	/** @return Absence[] absences importées de l'agenda d'un utilisateur */
	public function findImported(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('source', $qb->createNamedParameter('calendar')));
		return $this->findEntities($qb);
	}
}
