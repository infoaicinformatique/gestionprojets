<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Équipements et maintenance préventive, règles d'automatisation, absences, météo des projets.
 */
class Version3200Date20261129090000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tasks = $schema->getTable('gp_tasks');
		if (!$tasks->hasColumn('equipment_id')) {
			$tasks->addColumn('equipment_id', Types::BIGINT, ['notnull' => false]);
			$tasks->addColumn('maint_plan_id', Types::BIGINT, ['notnull' => false]);
			$tasks->addIndex(['equipment_id'], 'gp_tasks_equipment');
		}

		if (!$schema->hasTable('gp_equipments')) {
			$t = $schema->createTable('gp_equipments');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('code', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('category', Types::STRING, ['notnull' => false, 'length' => 128]);
			$t->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('supplier', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('contract', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('serial', Types::STRING, ['notnull' => false, 'length' => 128]);
			$t->addColumn('install_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('notes', Types::TEXT, ['notnull' => false]);
			$t->addColumn('qr_token', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('archived', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_equip_project');
			$t->addUniqueIndex(['qr_token'], 'gp_equip_token');
		}

		if (!$schema->hasTable('gp_maint_plans')) {
			$t = $schema->createTable('gp_maint_plans');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('equipment_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('every', Types::INTEGER, ['notnull' => true, 'default' => 1]);
			$t->addColumn('unit', Types::STRING, ['notnull' => true, 'length' => 8, 'default' => 'month']);
			$t->addColumn('next_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$t->addColumn('lead_days', Types::INTEGER, ['notnull' => true, 'default' => 14]);
			$t->addColumn('assignee', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('checklist', Types::TEXT, ['notnull' => false]);
			$t->addColumn('regulatory', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('active', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('last_task_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('last_done', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['equipment_id'], 'gp_maint_equipment');
		}

		if (!$schema->hasTable('gp_rules')) {
			$t = $schema->createTable('gp_rules');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('enabled', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('trigger_type', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('trigger_value', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('conditions', Types::TEXT, ['notnull' => false]);
			$t->addColumn('actions', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('run_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('last_run', Types::BIGINT, ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_rules_project');
		}
		if (!$schema->hasTable('gp_rule_runs')) {
			$t = $schema->createTable('gp_rule_runs');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('rule_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('ran_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('summary', Types::STRING, ['notnull' => false, 'length' => 1000]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['rule_id', 'task_id'], 'gp_rule_runs_rt');
		}

		if (!$schema->hasTable('gp_absences')) {
			$t = $schema->createTable('gp_absences');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('start_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$t->addColumn('end_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$t->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'leave']);
			$t->addColumn('note', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('source', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'manual']);
			$t->addColumn('source_uid', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['user_id', 'start_date'], 'gp_absences_user');
		}

		if (!$schema->hasTable('gp_weather')) {
			$t = $schema->createTable('gp_weather');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('week', Types::STRING, ['notnull' => true, 'length' => 8]);
			$t->addColumn('weather', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('comment', Types::TEXT, ['notnull' => false]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['project_id', 'week'], 'gp_weather_week');
		}
		return $schema;
	}
}
