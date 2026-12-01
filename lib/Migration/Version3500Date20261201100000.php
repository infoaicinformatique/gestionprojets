<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Modules masqués d'un projet (onglets Gantt, Finances… retirés de la barre de menu pour une vue plus simple).
 */
class Version3500Date20261201100000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$t = $schema->getTable('gp_projects');
		if ($t->hasColumn('hidden_modules')) {
			return null;
		}
		$t->addColumn('hidden_modules', Types::STRING, ['notnull' => false, 'length' => 500]);
		return $schema;
	}
}
