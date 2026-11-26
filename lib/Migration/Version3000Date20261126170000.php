<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Comptes de messagerie des utilisateurs (Element / Matrix, Mattermost, Rocket.Chat).
 */
class Version3000Date20261126170000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('gp_chat_accounts')) {
			return null;
		}
		$t = $schema->createTable('gp_chat_accounts');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('service', Types::STRING, ['notnull' => true, 'length' => 16]);
		$t->addColumn('external_id', Types::STRING, ['notnull' => true, 'length' => 255]);
		$t->addColumn('set_by', Types::STRING, ['notnull' => false, 'length' => 64]);
		$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addUniqueIndex(['user_id', 'service'], 'gp_chat_acc_user');
		$t->addIndex(['service', 'external_id'], 'gp_chat_acc_ext');
		return $schema;
	}
}
