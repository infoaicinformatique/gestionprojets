<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Member>
 */
class MemberMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_members', Member::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function find(int $id): Member {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @return Member[]
	 */
	public function findByProject(int $projectId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Adhésions directes d'un utilisateur et via ses groupes.
	 *
	 * @param string[] $groupIds
	 * @return Member[]
	 */
	public function findForPrincipals(string $userId, array $groupIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		$or = [
			$qb->expr()->andX(
				$qb->expr()->eq('type', $qb->createNamedParameter('user')),
				$qb->expr()->eq('principal', $qb->createNamedParameter($userId)),
			),
		];
		if ($groupIds !== []) {
			$or[] = $qb->expr()->andX(
				$qb->expr()->eq('type', $qb->createNamedParameter('group')),
				$qb->expr()->in('principal', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)),
			);
		}
		$qb->where($qb->expr()->orX(...$or));
		return $this->findEntities($qb);
	}

	/**
	 * @return Member[]
	 */
	public function findByPrincipal(string $type, string $principal): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->eq('principal', $qb->createNamedParameter($principal)));
		return $this->findEntities($qb);
	}

	public function deleteByProject(int $projectId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
