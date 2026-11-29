<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Rapports d'intervention signés, feuilles de temps hebdomadaires à valider, dépendances entre projets,
 * taux de refacturation et seuils d'alerte budgétaire des projets, budget saisi sur une tâche ou une phase.
 */
class Version3400Date20261130090000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('gp_reports')) {
			$t = $schema->createTable('gp_reports');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('equipment_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('number', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('author', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('work_done', Types::TEXT, ['notnull' => false]);
			$t->addColumn('parts', Types::TEXT, ['notnull' => false]);
			$t->addColumn('hours', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('photos_before', Types::TEXT, ['notnull' => false]);
			$t->addColumn('photos_after', Types::TEXT, ['notnull' => false]);
			$t->addColumn('client_name', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('client_email', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('client_absent', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('signature', Types::TEXT, ['notnull' => false]);
			$t->addColumn('signed_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('pdf_file_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('pdf_attachment_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('sent_to', Types::STRING, ['notnull' => false, 'length' => 1000]);
			$t->addColumn('sent_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['task_id'], 'gp_reports_task');
			$t->addIndex(['project_id'], 'gp_reports_project');
			$t->addIndex(['equipment_id'], 'gp_reports_equipment');
		}

		if (!$schema->hasTable('gp_timesheets')) {
			$t = $schema->createTable('gp_timesheets');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('week', Types::STRING, ['notnull' => true, 'length' => 8]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'draft']);
			$t->addColumn('hours', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('submitted_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('decided_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('decided_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('comment', Types::STRING, ['notnull' => false, 'length' => 1000]);
			$t->addColumn('reminded_at', Types::BIGINT, ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['user_id', 'week'], 'gp_timesheets_user_week');
			$t->addIndex(['status'], 'gp_timesheets_status');
		}

		if (!$schema->hasTable('gp_xdeps')) {
			$t = $schema->createTable('gp_xdeps');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('predecessor_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('successor_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('lag', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['predecessor_id'], 'gp_xdeps_pred');
			$t->addIndex(['successor_id'], 'gp_xdeps_succ');
		}

		$projects = $schema->getTable('gp_projects');
		if (!$projects->hasColumn('billing_rate')) {
			$projects->addColumn('billing_rate', Types::FLOAT, ['notnull' => false]);
		}
		if (!$projects->hasColumn('budget_alerts')) {
			$projects->addColumn('budget_alerts', Types::STRING, ['notnull' => false, 'length' => 64]);
		}
		$tasks = $schema->getTable('gp_tasks');
		if (!$tasks->hasColumn('budget')) {
			$tasks->addColumn('budget', Types::FLOAT, ['notnull' => false]);
		}
		return $schema;
	}
}
