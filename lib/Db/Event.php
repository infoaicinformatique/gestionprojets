<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_events
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getAction()
 * @method void setAction(string|null $action)
 * @method string|null getDetails()
 * @method void setDetails(string|null $details)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Event extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $taskId = null;
	protected $userId = null;
	protected $action = null;
	protected $details = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('userId', 'string');
		$this->addType('action', 'string');
		$this->addType('details', 'string');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'taskId' => $this->taskId,
			'userId' => $this->userId,
			'action' => $this->action,
			'createdAt' => $this->createdAt,
		];
	}
}
