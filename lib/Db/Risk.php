<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_risks : registre des risques et problèmes d'un projet.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getTitle()
 * @method void setTitle(string|null $title)
 * @method string|null getDescription()
 * @method void setDescription(string|null $description)
 * @method string|null getCategory()
 * @method void setCategory(string|null $category)
 * @method int|null getProbability()
 * @method void setProbability(int|null $probability)
 * @method int|null getImpact()
 * @method void setImpact(int|null $impact)
 * @method string|null getStatus()
 * @method void setStatus(string|null $status)
 * @method string|null getStrategy()
 * @method void setStrategy(string|null $strategy)
 * @method string|null getActionPlan()
 * @method void setActionPlan(string|null $actionPlan)
 * @method string|null getOwner()
 * @method void setOwner(string|null $owner)
 * @method string|null getReviewDate()
 * @method void setReviewDate(string|null $reviewDate)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getRemindedOn()
 * @method void setRemindedOn(string|null $remindedOn)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class Risk extends Entity implements \JsonSerializable {
	protected $projectId = null;
	protected $title = null;
	protected $description = null;
	protected $category = null;
	protected $probability = null;
	protected $impact = null;
	protected $status = null;
	protected $strategy = null;
	protected $actionPlan = null;
	protected $owner = null;
	protected $reviewDate = null;
	protected $taskId = null;
	protected $remindedOn = null;
	protected $createdBy = null;
	protected $createdAt = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('probability', 'integer');
		$this->addType('impact', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'title' => $this->title,
			'description' => $this->description,
			'category' => $this->category,
			'probability' => $this->probability,
			'impact' => $this->impact,
			'status' => $this->status,
			'strategy' => $this->strategy,
			'actionPlan' => $this->actionPlan,
			'owner' => $this->owner,
			'reviewDate' => $this->reviewDate,
			'taskId' => $this->taskId,
			'createdBy' => $this->createdBy,
			'createdAt' => $this->createdAt,
			'updatedAt' => $this->updatedAt,
		];
	}
}
