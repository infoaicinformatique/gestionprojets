<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Liaison avec Deck : tableau associé au projet et carte associée à chaque tâche.
 */
class Version1300Date20261123180000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;
		$projects = $schema->getTable('gp_projects');
		if (!$projects->hasColumn('deck_board_id')) {
			$projects->addColumn('deck_board_id', Types::BIGINT, ['notnull' => false]);
			$changed = true;
		}
		$tasks = $schema->getTable('gp_tasks');
		if (!$tasks->hasColumn('deck_card_id')) {
			$tasks->addColumn('deck_card_id', Types::BIGINT, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
