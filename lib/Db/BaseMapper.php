<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Méthodes utilitaires communes aux mappers simples.
 *
 * @template T of Entity
 * @extends QBMapper<T>
 */
abstract class BaseMapper extends QBMapper {

	/**
	 * @return T
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function find(int $id): Entity {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @return T[]
	 */
	public function all(string $orderBy = 'id'): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy($orderBy);
		return $this->findEntities($qb);
	}

	/**
	 * @return T[]
	 */
	public function findBy(string $column, int|string $value, string $orderBy = 'id', string $direction = 'ASC'): array {
		$qb = $this->db->getQueryBuilder();
		$type = is_int($value) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR;
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, $type)))
			->orderBy($orderBy, $direction);
		return $this->findEntities($qb);
	}

	/**
	 * @param int[] $values
	 * @return T[]
	 */
	public function findByIn(string $column, array $values, string $orderBy = 'id'): array {
		if ($values === []) {
			return [];
		}
		$result = [];
		foreach (array_chunk(array_values(array_unique($values)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->in($column, $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy($orderBy, 'ASC');
			$result = array_merge($result, $this->findEntities($qb));
		}
		return $result;
	}

	public function deleteBy(string $column, int|string $value): void {
		$qb = $this->db->getQueryBuilder();
		$type = is_int($value) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR;
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, $type)));
		$qb->executeStatement();
	}

	/**
	 * @param int[] $values
	 */
	public function deleteByIn(string $column, array $values): void {
		foreach (array_chunk(array_values(array_unique($values)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->getTableName())
				->where($qb->expr()->in($column, $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$qb->executeStatement();
		}
	}
}
