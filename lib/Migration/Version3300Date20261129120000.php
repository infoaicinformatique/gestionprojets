<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Abonnements aux notifications push de la web-app (un par appareil).
 */
class Version3300Date20261129120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('gp_push_subs')) {
			return null;
		}
		$t = $schema->createTable('gp_push_subs');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('endpoint', Types::STRING, ['notnull' => true, 'length' => 1000]);
		$t->addColumn('endpoint_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('p256dh', Types::STRING, ['notnull' => true, 'length' => 128]);
		$t->addColumn('auth', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('user_agent', Types::STRING, ['notnull' => false, 'length' => 255]);
		$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addIndex(['user_id'], 'gp_push_user');
		$t->addUniqueIndex(['endpoint_hash'], 'gp_push_endpoint');
		return $schema;
	}
}
