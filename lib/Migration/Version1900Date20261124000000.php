<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Dossier de signets (Bookmarks) du projet et accès du projet (Passwords).
 *
 * Les accès ne contiennent aucun secret : seulement l'identifiant du mot de passe dans l'application
 * Passwords de son propriétaire, son libellé, son adresse et les identifiants de partage par utilisateur.
 */
class Version1900Date20261124000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;
		$projects = $schema->getTable('gp_projects');
		if (!$projects->hasColumn('bookmarks_folder_id')) {
			$projects->addColumn('bookmarks_folder_id', Types::BIGINT, ['notnull' => false]);
			$projects->addColumn('bookmarks_owner', Types::STRING, ['notnull' => false, 'length' => 64]);
			$changed = true;
		}
		if (!$schema->hasTable('gp_credentials')) {
			$t = $schema->createTable('gp_credentials');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('password_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('label', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('url', Types::STRING, ['notnull' => false, 'length' => 2048]);
			$t->addColumn('shares', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['project_id'], 'gp_cred_proj_idx');
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
