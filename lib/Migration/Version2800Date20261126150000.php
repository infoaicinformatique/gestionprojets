<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Tâches récurrentes : fréquence, intervalle, fin de la répétition et occurrence suivante déjà créée.
 */
class Version2800Date20261126150000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$t = $schema->getTable('gp_tasks');
		$changed = false;
		foreach ([
			'recurrence' => [Types::STRING, ['notnull' => false, 'length' => 16]],
			'recurrence_interval' => [Types::INTEGER, ['notnull' => false]],
			'recurrence_end' => [Types::STRING, ['notnull' => false, 'length' => 10]],
			'recurrence_next_id' => [Types::BIGINT, ['notnull' => false]],
			// Jour du mois de référence (mensuel, annuel) : un 31 revient le 31 après un mois de 30 jours
			'recurrence_day' => [Types::SMALLINT, ['notnull' => false]],
		] as $name => [$type, $opts]) {
			if (!$t->hasColumn($name)) {
				$t->addColumn($name, $type, $opts);
				$changed = true;
			}
		}
		return $changed ? $schema : null;
	}
}
