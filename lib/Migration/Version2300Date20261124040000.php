<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Demandes reçues par formulaire (Forms) : auteur de la demande (compte ou « mailto:adresse ») et réponse d'origine.
 */
class Version2300Date20261124040000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_tasks');
		$changed = false;
		if (!$table->hasColumn('requester')) {
			$table->addColumn('requester', Types::STRING, ['notnull' => false, 'length' => 255]);
			$changed = true;
		}
		if (!$table->hasColumn('form_submission_id')) {
			$table->addColumn('form_submission_id', Types::BIGINT, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
