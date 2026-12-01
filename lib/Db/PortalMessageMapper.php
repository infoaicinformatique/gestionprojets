<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<PortalMessage>
 */
class PortalMessageMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_portal_messages', PortalMessage::class);
	}
}
