<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_checklist
 *
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getTitle()
 * @method void setTitle(string|null $title)
 * @method bool|null getDone()
 * @method void setDone(bool|null $done)
 * @method int|null getSortOrder()
 * @method void setSortOrder(int|null $sortOrder)
 */
class ChecklistItem extends Entity implements JsonSerializable {
	protected $taskId = null;
	protected $title = null;
	protected $done = null;
	protected $sortOrder = null;

	public function __construct() {
		$this->addType('taskId', 'integer');
		$this->addType('title', 'string');
		$this->addType('done', 'boolean');
		$this->addType('sortOrder', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'taskId' => $this->taskId,
			'title' => $this->title,
			'done' => $this->done,
			'sortOrder' => $this->sortOrder,
		];
	}
}
