<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<Equipment>
 */
class EquipmentMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_equipments', Equipment::class);
	}

	public function findByToken(string $token): ?Equipment {
		return $this->findBy('qr_token', $token)[0] ?? null;
	}
}
