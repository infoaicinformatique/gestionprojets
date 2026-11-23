<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Album collaboratif de l'application Photos associé au projet.
 */
class Version1700Date20261123220000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if ($table->hasColumn('photos_album')) {
			return null;
		}
		$table->addColumn('photos_album', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('photos_owner', Types::STRING, ['notnull' => false, 'length' => 64]);
		return $schema;
	}
}
