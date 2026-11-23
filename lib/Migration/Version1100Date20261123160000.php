<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Ajout du salon Matrix (Element) associé à un projet.
 */
class Version1100Date20261123160000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if (!$table->hasColumn('matrix_room_id')) {
			$table->addColumn('matrix_room_id', Types::STRING, ['notnull' => false, 'length' => 255]);
			return $schema;
		}
		return null;
	}
}
