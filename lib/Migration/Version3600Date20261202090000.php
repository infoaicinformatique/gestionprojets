<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Stock de pièces, contrats de maintenance (délais garantis), modèles de projets, portail client et tâches créées par
 * e-mail.
 */
class Version3600Date20261202090000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('gp_stock_items')) {
			$t = $schema->createTable('gp_stock_items');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('reference', Types::STRING, ['notnull' => false, 'length' => 128]);
			$t->addColumn('unit', Types::STRING, ['notnull' => false, 'length' => 32]);
			$t->addColumn('quantity', Types::FLOAT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('min_quantity', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('unit_cost', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('supplier', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('active', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('alerted', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['reference'], 'gp_stock_ref');
		}
		if (!$schema->hasTable('gp_stock_moves')) {
			$t = $schema->createTable('gp_stock_moves');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('item_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('report_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('quantity', Types::FLOAT, ['notnull' => true]);
			$t->addColumn('unit_cost', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('comment', Types::STRING, ['notnull' => false, 'length' => 500]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['item_id'], 'gp_stock_moves_item');
			$t->addIndex(['project_id'], 'gp_stock_moves_project');
		}
		if (!$schema->hasTable('gp_contracts')) {
			$t = $schema->createTable('gp_contracts');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('client_name', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('delays', Types::TEXT, ['notnull' => false]);
			$t->addColumn('hours_start', Types::INTEGER, ['notnull' => true, 'default' => 8]);
			$t->addColumn('hours_end', Types::INTEGER, ['notnull' => true, 'default' => 18]);
			$t->addColumn('all_tasks', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('starts_on', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('ends_on', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('active', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_contracts_project');
		}
		if (!$schema->hasTable('gp_portal_links')) {
			$t = $schema->createTable('gp_portal_links');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('token', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('label', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('email', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('options', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('expires_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('last_access', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('revoked', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['token'], 'gp_portal_token');
			$t->addIndex(['project_id'], 'gp_portal_project');
		}
		if (!$schema->hasTable('gp_portal_messages')) {
			$t = $schema->createTable('gp_portal_messages');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('link_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('author_kind', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('author_name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('message', Types::TEXT, ['notnull' => true]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_portal_msg_project');
		}
		if (!$schema->hasTable('gp_mail_log')) {
			$t = $schema->createTable('gp_mail_log');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('message_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('task_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('sender', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('subject', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('outcome', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['message_hash'], 'gp_mail_log_hash');
		}

		$tasks = $schema->getTable('gp_tasks');
		foreach ([
			'sla_contract_id' => [Types::BIGINT, []],
			'sla_response_due' => [Types::BIGINT, []],
			'sla_resolution_due' => [Types::BIGINT, []],
			'sla_responded_at' => [Types::BIGINT, []],
			'sla_resolved_at' => [Types::BIGINT, []],
			'sla_warned' => [Types::INTEGER, ['default' => 0]],
			'requester_email' => [Types::STRING, ['length' => 255]],
			'requester_name' => [Types::STRING, ['length' => 255]],
			'client_approval' => [Types::BOOLEAN, ['default' => false]],
		] as $col => [$type, $opts]) {
			if (!$tasks->hasColumn($col)) {
				$tasks->addColumn($col, $type, ['notnull' => false] + $opts);
			}
		}
		$projects = $schema->getTable('gp_projects');
		if (!$projects->hasColumn('is_template')) {
			$projects->addColumn('is_template', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		}
		return $schema;
	}
}
