<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\IDBConnection;

/**
 * @extends BaseMapper<PushSubscription>
 */
class PushSubscriptionMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_push_subs', PushSubscription::class);
	}

	public function findByEndpoint(string $endpoint): ?PushSubscription {
		return $this->findBy('endpoint_hash', hash('sha256', $endpoint))[0] ?? null;
	}
}
