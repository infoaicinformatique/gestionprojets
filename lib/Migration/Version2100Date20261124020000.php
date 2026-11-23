<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Flux de veille du projet (application News) : liste JSON d'adresses de flux.
 */
class Version2100Date20261124020000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		if ($table->hasColumn('news_feeds')) {
			return null;
		}
		$table->addColumn('news_feeds', Types::TEXT, ['notnull' => false]);
		return $schema;
	}
}
