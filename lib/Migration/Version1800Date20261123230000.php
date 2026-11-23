<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Projet de l'application Cospend (suivi des dépenses) associé au projet.
 */
class Version1800Date20261123230000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if ($table->hasColumn('cospend_project_id')) {
			return null;
		}
		$table->addColumn('cospend_project_id', Types::STRING, ['notnull' => false, 'length' => 64]);
		return $schema;
	}
}
