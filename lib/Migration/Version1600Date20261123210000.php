<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Parties prenantes d'un projet (contacts des carnets d'adresses Nextcloud).
 */
class Version1600Date20261123210000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('gp_stakeholders')) {
			return null;
		}
		$t = $schema->createTable('gp_stakeholders');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$t->addColumn('contact_uid', Types::STRING, ['notnull' => false, 'length' => 255]);
		$t->addColumn('address_book', Types::STRING, ['notnull' => false, 'length' => 255]);
		$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
		$t->addColumn('email', Types::STRING, ['notnull' => false, 'length' => 255]);
		$t->addColumn('phone', Types::STRING, ['notnull' => false, 'length' => 64]);
		$t->addColumn('organization', Types::STRING, ['notnull' => false, 'length' => 255]);
		$t->addColumn('role', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'other']);
		$t->addColumn('notes', Types::STRING, ['notnull' => false, 'length' => 1000]);
		$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addIndex(['project_id'], 'gp_stk_proj_idx');
		return $schema;
	}
}
