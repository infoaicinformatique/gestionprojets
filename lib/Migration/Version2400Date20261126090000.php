<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Canal Mattermost associé à un projet : identifiant (API) et adresse du canal (lien d'ouverture).
 */
class Version2400Date20261126090000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('gp_projects');
		$changed = false;
		if (!$table->hasColumn('mattermost_channel_id')) {
			$table->addColumn('mattermost_channel_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$changed = true;
		}
		if (!$table->hasColumn('mattermost_channel_url')) {
			$table->addColumn('mattermost_channel_url', Types::STRING, ['notnull' => false, 'length' => 512]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
