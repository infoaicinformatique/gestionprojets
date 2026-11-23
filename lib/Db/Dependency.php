<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_deps
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getPredecessorId()
 * @method void setPredecessorId(int|null $predecessorId)
 * @method int|null getSuccessorId()
 * @method void setSuccessorId(int|null $successorId)
 * @method string|null getType()
 * @method void setType(string|null $type)
 * @method int|null getLagDays()
 * @method void setLagDays(int|null $lagDays)
 */
class Dependency extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $predecessorId = null;
	protected $successorId = null;
	protected $type = null;
	protected $lagDays = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('predecessorId', 'integer');
		$this->addType('successorId', 'integer');
		$this->addType('type', 'string');
		$this->addType('lagDays', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'predecessorId' => $this->predecessorId,
			'successorId' => $this->successorId,
			'type' => $this->type,
			'lagDays' => $this->lagDays,
		];
	}
}
