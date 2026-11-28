<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_views : vue enregistrée de la liste des tâches d'un projet (filtres et regroupement), personnelle ou
 * partagée avec l'équipe.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method bool|null getShared()
 * @method void setShared(bool|null $shared)
 * @method string|null getConfig()
 * @method void setConfig(string|null $config)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class SavedView extends Entity implements \JsonSerializable {
	protected $projectId = null;
	protected $userId = null;
	protected $name = null;
	protected $shared = null;
	protected $config = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('shared', 'boolean');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => (int)$this->getId(),
			'projectId' => (int)$this->projectId,
			'userId' => $this->userId,
			'name' => $this->name,
			'shared' => (bool)$this->shared,
			'config' => json_decode((string)$this->config, true) ?: new \stdClass(),
		];
	}
}
