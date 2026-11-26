<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_baselines : planning de référence d'un projet (dates des tâches figées à un moment donné).
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Baseline extends Entity implements \JsonSerializable {
	protected $projectId = null;
	protected $name = null;
	protected $createdBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'name' => $this->name,
			'createdBy' => $this->createdBy,
			'createdAt' => $this->createdAt,
		];
	}
}
