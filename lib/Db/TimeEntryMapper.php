<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<TimeEntry>
 */
class TimeEntryMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_time_entries', TimeEntry::class);
	}

	/**
	 * Somme des heures saisies par tâche pour un projet.
	 *
	 * @return array<int, float> taskId => heures
	 */
	public function sumByTask(int $projectId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('task_id')
			->selectAlias($qb->func()->sum('hours'), 'total')
			->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('task_id'))
			->groupBy('task_id');
		$res = $qb->executeQuery();
		$out = [];
		while ($row = $res->fetch()) {
			$out[(int)$row['task_id']] = (float)$row['total'];
		}
		$res->closeCursor();
		return $out;
	}

	/**
	 * @return TimeEntry[]
	 */
	public function findForProject(int $projectId, ?string $from = null, ?string $to = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		if ($from !== null) {
			$qb->andWhere($qb->expr()->gte('date', $qb->createNamedParameter($from)));
		}
		if ($to !== null) {
			$qb->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)));
		}
		$qb->orderBy('date', 'DESC')->addOrderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Saisies d'une personne (ou de toutes si $userId est null) entre deux dates incluses.
	 *
	 * @return TimeEntry[]
	 */
	public function findForUser(?string $userId, string $from, string $to): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->gte('date', $qb->createNamedParameter($from)))
			->andWhere($qb->expr()->lte('date', $qb->createNamedParameter($to)));
		if ($userId !== null) {
			$qb->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		}
		$qb->orderBy('date', 'ASC')->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}
}
