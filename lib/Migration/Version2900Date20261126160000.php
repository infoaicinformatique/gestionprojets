<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Circuit de validation des tâches : validateur désigné, état de la demande, décision et motif.
 */
class Version2900Date20261126160000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$t = $schema->getTable('gp_tasks');
		$changed = false;
		foreach ([
			'approver' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'approval_status' => [Types::STRING, ['notnull' => false, 'length' => 16]],
			'approval_comment' => [Types::TEXT, ['notnull' => false]],
			'approval_by' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'approval_at' => [Types::BIGINT, ['notnull' => false]],
		] as $name => [$type, $opts]) {
			if (!$t->hasColumn($name)) {
				$t->addColumn($name, $type, $opts);
				$changed = true;
			}
		}
		return $changed ? $schema : null;
	}
}
