<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Plannings de référence (baselines) : dates des tâches figées, et référence courante du projet.
 */
class Version2600Date20261126120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('gp_baselines')) {
			$t = $schema->createTable('gp_baselines');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_baselines_project');
		}
		if (!$schema->hasTable('gp_baseline_tasks')) {
			$t = $schema->createTable('gp_baseline_tasks');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('baseline_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('type', Types::STRING, ['notnull' => false, 'length' => 32]);
			$t->addColumn('start_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('end_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('estimated_hours', Types::FLOAT, ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['baseline_id'], 'gp_baseline_tasks_bl');
		}
		$projects = $schema->getTable('gp_projects');
		if (!$projects->hasColumn('baseline_id')) {
			$projects->addColumn('baseline_id', Types::BIGINT, ['notnull' => false]);
		}
		return $schema;
	}
}
