<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Salon Rocket.Chat associé à un projet : identifiant (API) et adresse du salon (lien d'ouverture).
 */
class Version2500Date20261126110000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		$changed = false;
		if (!$table->hasColumn('rocketchat_room_id')) {
			$table->addColumn('rocketchat_room_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$changed = true;
		}
		if (!$table->hasColumn('rocketchat_room_url')) {
			$table->addColumn('rocketchat_room_url', Types::STRING, ['notnull' => false, 'length' => 512]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
