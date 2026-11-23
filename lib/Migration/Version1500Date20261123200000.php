<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Liaisons avec Formulaires (formulaire de demandes) et Tables (table de suivi).
 */
class Version1500Date20261123200000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;
		$projects = $schema->getTable('gp_projects');
		foreach (['form_id' => Types::BIGINT, 'table_id' => Types::BIGINT] as $col => $type) {
			if (!$projects->hasColumn($col)) {
				$projects->addColumn($col, $type, ['notnull' => false]);
				$changed = true;
			}
		}
		if (!$projects->hasColumn('form_hash')) {
			$projects->addColumn('form_hash', Types::STRING, ['notnull' => false, 'length' => 64]);
			$changed = true;
		}
		if (!$projects->hasIndex('gp_proj_form_idx')) {
			$projects->addIndex(['form_id'], 'gp_proj_form_idx');
			$changed = true;
		}
		$tasks = $schema->getTable('gp_tasks');
		if (!$tasks->hasColumn('table_row_id')) {
			$tasks->addColumn('table_row_id', Types::BIGINT, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
