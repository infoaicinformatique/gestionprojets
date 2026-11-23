<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_task_labels
 *
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getLabelId()
 * @method void setLabelId(int|null $labelId)
 */
class TaskLabel extends Entity implements JsonSerializable {
	protected $taskId = null;
	protected $labelId = null;

	public function __construct() {
		$this->addType('taskId', 'integer');
		$this->addType('labelId', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'taskId' => $this->taskId,
			'labelId' => $this->labelId,
		];
	}
}
