<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Liaison avec Collectives : collectif (espace de documentation) associé au projet.
 */
class Version1400Date20261123190000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if ($table->hasColumn('collective_id')) {
			return null;
		}
		$table->addColumn('collective_id', Types::BIGINT, ['notnull' => false]);
		$table->addColumn('collective_path', Types::STRING, ['notnull' => false, 'length' => 255]);
		return $schema;
	}
}
