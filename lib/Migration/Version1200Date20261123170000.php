<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Jeton secret du widget de projet (affiché dans les salons Element / Matrix).
 */
class Version1200Date20261123170000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if (!$table->hasColumn('widget_token')) {
			$table->addColumn('widget_token', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addIndex(['widget_token'], 'gp_proj_widtok_idx');
			return $schema;
		}
		return null;
	}
}
