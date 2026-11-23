<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_time_entries
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getDate()
 * @method void setDate(string|null $date)
 * @method float|null getHours()
 * @method void setHours(float|null $hours)
 * @method string|null getComment()
 * @method void setComment(string|null $comment)
 * @method bool|null getBillable()
 * @method void setBillable(bool|null $billable)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class TimeEntry extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $taskId = null;
	protected $userId = null;
	protected $date = null;
	protected $hours = null;
	protected $comment = null;
	protected $billable = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('userId', 'string');
		$this->addType('date', 'string');
		$this->addType('hours', 'float');
		$this->addType('comment', 'string');
		$this->addType('billable', 'boolean');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'taskId' => $this->taskId,
			'userId' => $this->userId,
			'date' => $this->date,
			'hours' => $this->hours,
			'comment' => $this->comment,
			'billable' => $this->billable,
			'createdAt' => $this->createdAt,
		];
	}
}
