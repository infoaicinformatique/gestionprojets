<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Task>
 */
class TaskMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_tasks', Task::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function find(int $id): Task {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @return Task[]
	 */
	public function findByProject(int $projectId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->orderBy('sort_order', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @param int[] $ids
	 * @return Task[]
	 */
	public function findByIds(array $ids): array {
		if ($ids === []) {
			return [];
		}
		$result = [];
		foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = array_merge($result, $this->findEntities($qb));
		}
		return $result;
	}

	/**
	 * @param int[] $projectIds
	 * @return Task[]
	 */
	public function search(array $projectIds, string $term, int $limit = 20, int $offset = 0): array {
		if ($projectIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$like = '%' . $this->db->escapeLikeParameter($term) . '%';
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('project_id', $qb->createNamedParameter($projectIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('title', $qb->createNamedParameter($like)),
				$qb->expr()->iLike('description', $qb->createNamedParameter($like)),
			))
			->orderBy('updated_at', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * Tâches non terminées dont l'échéance est antérieure ou égale à la date donnée
	 * et pour lesquelles aucun rappel n'a encore été envoyé.
	 *
	 * @return Task[]
	 */
	public function findDueForReminder(string $untilDate): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->isNotNull('end_date'))
			->andWhere($qb->expr()->lte('end_date', $qb->createNamedParameter($untilDate)))
			->andWhere($qb->expr()->neq('status', $qb->createNamedParameter('done')))
			->andWhere($qb->expr()->neq('status', $qb->createNamedParameter('cancelled')))
			->andWhere($qb->expr()->isNull('reminded_at'));
		return $this->findEntities($qb);
	}

	/**
	 * Demandes sous contrat non résolues (alertes de délais).
	 *
	 * @return Task[]
	 */
	public function findSlaOpen(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->isNotNull('sla_contract_id'))
			->andWhere($qb->expr()->isNull('sla_resolved_at'));
		return $this->findEntities($qb);
	}

	/**
	 * Demandes sous contrat d'un projet créées depuis un instant.
	 *
	 * @return Task[]
	 */
	public function findSlaSince(int $projectId, int $since): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('sla_contract_id'))
			->andWhere($qb->expr()->gte('created_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC');
		return $this->findEntities($qb);
	}

	public function maxSortOrder(int $projectId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('sort_order'))->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return (int)$max;
	}

	public function deleteByProject(int $projectId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * Tâche du projet liée à une carte Deck.
	 */
	public function findByDeckCard(int $projectId, int $cardId): ?Task {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('deck_card_id', $qb->createNamedParameter($cardId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$found = $this->findEntities($qb);
		return $found[0] ?? null;
	}

	/**
	 * Tâche du projet liée à une ligne de la table de suivi (Tables).
	 */
	public function findByTableRow(int $projectId, int $rowId): ?Task {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('table_row_id', $qb->createNamedParameter($rowId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		return $this->findEntities($qb)[0] ?? null;
	}
}
