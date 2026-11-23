<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<Stakeholder>
 */
class StakeholderMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_stakeholders', Stakeholder::class);
	}
}
