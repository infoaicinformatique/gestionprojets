<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Carte du projet (application Maps) : dossier « Carte du projet » du dossier de projet.
 */
class Version2000Date20261124010000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if ($table->hasColumn('map_folder_id')) {
			return null;
		}
		$table->addColumn('map_folder_id', Types::BIGINT, ['notnull' => false]);
		return $schema;
	}
}
