<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Vues enregistrées de la liste des tâches et réunions d'équipe (mode réunion).
 */
class Version3100Date20261128140000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;
		if (!$schema->hasTable('gp_views')) {
			$t = $schema->createTable('gp_views');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 128]);
			$t->addColumn('shared', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$t->addColumn('config', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_views_project');
			$changed = true;
		}
		if (!$schema->hasTable('gp_reviews')) {
			$t = $schema->createTable('gp_reviews');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('started_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('started_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('ended_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('since', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('next_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('notes', Types::TEXT, ['notnull' => false]);
			$t->addColumn('decisions', Types::TEXT, ['notnull' => false]);
			$t->addColumn('attendees', Types::TEXT, ['notnull' => false]);
			$t->addColumn('report_path', Types::STRING, ['notnull' => false, 'length' => 4000]);
			// Fil Element de la réunion (message d'ouverture) et réponses déjà reprises
			$t->addColumn('matrix_event', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('matrix_seen', Types::TEXT, ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id', 'started_at'], 'gp_reviews_project');
			$changed = true;
		}
		$t = $schema->getTable('gp_reviews');
		if (!$t->hasColumn('matrix_event')) {
			$t->addColumn('matrix_event', Types::STRING, ['notnull' => false, 'length' => 255]);
			$changed = true;
		}
		if (!$t->hasColumn('matrix_seen')) {
			$t->addColumn('matrix_seen', Types::TEXT, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
