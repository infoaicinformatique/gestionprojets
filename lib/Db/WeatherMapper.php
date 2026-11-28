<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Weather>
 */
class WeatherMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_weather', Weather::class);
	}

	public function findWeek(int $projectId, string $week): ?Weather {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('week', $qb->createNamedParameter($week)))
			->setMaxResults(1);
		return $this->findEntities($qb)[0] ?? null;
	}

	/**
	 * Dernières météos de projets (les plus récentes d'abord).
	 *
	 * @param int[] $projectIds
	 * @return Weather[]
	 */
	public function findRecent(array $projectIds, int $limitPerProject = 12): array {
		if ($projectIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('project_id', $qb->createNamedParameter($projectIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->orderBy('week', 'DESC');
		$out = [];
		$count = [];
		foreach ($this->findEntities($qb) as $w) {
			$pid = (int)$w->getProjectId();
			if (($count[$pid] = ($count[$pid] ?? 0) + 1) <= $limitPerProject) {
				$out[] = $w;
			}
		}
		return $out;
	}
}
