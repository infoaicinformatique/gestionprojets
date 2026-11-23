<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Schéma initial de l'application.
 */
class Version1000Date20261123000000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('gp_projects')) {
			$t = $schema->createTable('gp_projects');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('code', Types::STRING, ['notnull' => false, 'length' => 32]);
			$t->addColumn('description', Types::TEXT, ['notnull' => false]);
			$t->addColumn('color', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => '#0082c9']);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'planned']);
			$t->addColumn('start_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('end_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('budget', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('folder_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('folder_owner', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('talk_token', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('calendar_token', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('archived', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['owner_id'], 'gp_proj_owner_idx');
			$t->addIndex(['calendar_token'], 'gp_proj_caltok_idx');
		}

		if (!$schema->hasTable('gp_members')) {
			$t = $schema->createTable('gp_members');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('principal', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('role', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'member']);
			$t->addColumn('share_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_mem_proj_idx');
			$t->addIndex(['type', 'principal'], 'gp_mem_princ_idx');
		}

		if (!$schema->hasTable('gp_tasks')) {
			$t = $schema->createTable('gp_tasks');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('parent_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$t->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('description', Types::TEXT, ['notnull' => false]);
			$t->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'task']);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'todo']);
			$t->addColumn('priority', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('start_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('end_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('progress', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('estimated_hours', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('color', Types::STRING, ['notnull' => false, 'length' => 16]);
			$t->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('completed_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('reminded_at', Types::BIGINT, ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_task_proj_idx');
			$t->addIndex(['parent_id'], 'gp_task_parent_idx');
			$t->addIndex(['end_date'], 'gp_task_end_idx');
		}

		if (!$schema->hasTable('gp_task_assign')) {
			$t = $schema->createTable('gp_task_assign');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('allocation', Types::SMALLINT, ['notnull' => true, 'default' => 100]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['task_id'], 'gp_asg_task_idx');
			$t->addIndex(['resource_id'], 'gp_asg_res_idx');
		}

		if (!$schema->hasTable('gp_deps')) {
			$t = $schema->createTable('gp_deps');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('predecessor_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('successor_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 2, 'default' => 'FS']);
			$t->addColumn('lag_days', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_dep_proj_idx');
		}

		if (!$schema->hasTable('gp_resources')) {
			$t = $schema->createTable('gp_resources');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'user']);
			$t->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('description', Types::TEXT, ['notnull' => false]);
			$t->addColumn('capacity', Types::FLOAT, ['notnull' => true, 'default' => 7]);
			$t->addColumn('cost_rate', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('unit', Types::STRING, ['notnull' => false, 'length' => 32]);
			$t->addColumn('color', Types::STRING, ['notnull' => false, 'length' => 16]);
			$t->addColumn('active', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['user_id'], 'gp_res_user_idx');
		}

		if (!$schema->hasTable('gp_attachments')) {
			$t = $schema->createTable('gp_attachments');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('file_owner', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('file_name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('mimetype', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('size', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('mode', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'upload']);
			$t->addColumn('added_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_att_proj_idx');
			$t->addIndex(['task_id'], 'gp_att_task_idx');
		}

		if (!$schema->hasTable('gp_time_entries')) {
			$t = $schema->createTable('gp_time_entries');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$t->addColumn('hours', Types::FLOAT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('comment', Types::STRING, ['notnull' => false, 'length' => 1000]);
			$t->addColumn('billable', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_time_proj_idx');
			$t->addIndex(['task_id'], 'gp_time_task_idx');
			$t->addIndex(['user_id', 'date'], 'gp_time_user_idx');
		}

		if (!$schema->hasTable('gp_events')) {
			$t = $schema->createTable('gp_events');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('action', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('details', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id', 'created_at'], 'gp_evt_proj_idx');
			$t->addIndex(['task_id'], 'gp_evt_task_idx');
		}

		if (!$schema->hasTable('gp_labels')) {
			$t = $schema->createTable('gp_labels');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 100]);
			$t->addColumn('color', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => '#888888']);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_lbl_proj_idx');
		}

		if (!$schema->hasTable('gp_task_labels')) {
			$t = $schema->createTable('gp_task_labels');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('label_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['task_id'], 'gp_tl_task_idx');
			$t->addIndex(['label_id'], 'gp_tl_label_idx');
		}

		if (!$schema->hasTable('gp_checklist')) {
			$t = $schema->createTable('gp_checklist');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 500]);
			$t->addColumn('done', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['task_id'], 'gp_chk_task_idx');
		}

		return $schema;
	}
}
