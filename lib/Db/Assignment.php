<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_task_assign
 *
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getResourceId()
 * @method void setResourceId(int|null $resourceId)
 * @method int|null getAllocation()
 * @method void setAllocation(int|null $allocation)
 */
class Assignment extends Entity implements JsonSerializable {
	protected $taskId = null;
	protected $resourceId = null;
	protected $allocation = null;

	public function __construct() {
		$this->addType('taskId', 'integer');
		$this->addType('resourceId', 'integer');
		$this->addType('allocation', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'taskId' => $this->taskId,
			'resourceId' => $this->resourceId,
			'allocation' => $this->allocation,
		];
	}
}
