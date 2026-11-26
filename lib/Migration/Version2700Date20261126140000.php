<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Registre des risques et problèmes des projets.
 */
class Version2700Date20261126140000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('gp_risks')) {
			return null;
		}
		$t = $schema->createTable('gp_risks');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
		$t->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
		$t->addColumn('description', Types::TEXT, ['notnull' => false]);
		$t->addColumn('category', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'other']);
		$t->addColumn('probability', Types::SMALLINT, ['notnull' => true, 'default' => 3]);
		$t->addColumn('impact', Types::SMALLINT, ['notnull' => true, 'default' => 3]);
		$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'open']);
		$t->addColumn('strategy', Types::STRING, ['notnull' => false, 'length' => 16]);
		$t->addColumn('action_plan', Types::TEXT, ['notnull' => false]);
		$t->addColumn('owner', Types::STRING, ['notnull' => false, 'length' => 64]);
		$t->addColumn('review_date', Types::STRING, ['notnull' => false, 'length' => 10]);
		$t->addColumn('task_id', Types::BIGINT, ['notnull' => false]);
		$t->addColumn('reminded_on', Types::STRING, ['notnull' => false, 'length' => 10]);
		$t->addColumn('created_by', Types::STRING, ['notnull' => false, 'length' => 64]);
		$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addIndex(['project_id'], 'gp_risks_project');
		$t->addIndex(['status', 'review_date'], 'gp_risks_review');
		return $schema;
	}
}
