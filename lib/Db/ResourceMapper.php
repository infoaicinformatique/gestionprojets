<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<Resource>
 */
class ResourceMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_resources', Resource::class);
	}

	/**
	 * @return Resource[]
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('name', 'ASC');
		return $this->findEntities($qb);
	}

	public function findByUser(string $userId): ?Resource {
		$list = $this->findBy('user_id', $userId);
		return $list[0] ?? null;
	}
}
