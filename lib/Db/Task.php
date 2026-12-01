<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_tasks
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getParentId()
 * @method void setParentId(int|null $parentId)
 * @method string|null getTitle()
 * @method void setTitle(string|null $title)
 * @method string|null getDescription()
 * @method void setDescription(string|null $description)
 * @method string|null getType()
 * @method void setType(string|null $type)
 * @method string|null getStatus()
 * @method void setStatus(string|null $status)
 * @method int|null getPriority()
 * @method void setPriority(int|null $priority)
 * @method string|null getStartDate()
 * @method void setStartDate(string|null $startDate)
 * @method string|null getEndDate()
 * @method void setEndDate(string|null $endDate)
 * @method int|null getProgress()
 * @method void setProgress(int|null $progress)
 * @method float|null getEstimatedHours()
 * @method void setEstimatedHours(float|null $estimatedHours)
 * @method float|null getBudget()
 * @method void setBudget(float|null $budget)
 * @method bool|null getClientApproval()
 * @method void setClientApproval(bool|null $clientApproval)
 * @method string|null getRequesterName()
 * @method void setRequesterName(string|null $requesterName)
 * @method string|null getRequesterEmail()
 * @method void setRequesterEmail(string|null $requesterEmail)
 * @method int|null getSlaWarned()
 * @method void setSlaWarned(int|null $slaWarned)
 * @method int|null getSlaResolvedAt()
 * @method void setSlaResolvedAt(int|null $slaResolvedAt)
 * @method int|null getSlaRespondedAt()
 * @method void setSlaRespondedAt(int|null $slaRespondedAt)
 * @method int|null getSlaResolutionDue()
 * @method void setSlaResolutionDue(int|null $slaResolutionDue)
 * @method int|null getSlaResponseDue()
 * @method void setSlaResponseDue(int|null $slaResponseDue)
 * @method int|null getSlaContractId()
 * @method void setSlaContractId(int|null $slaContractId)
 * @method string|null getColor()
 * @method void setColor(string|null $color)
 * @method int|null getSortOrder()
 * @method void setSortOrder(int|null $sortOrder)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 * @method int|null getCompletedAt()
 * @method void setCompletedAt(int|null $completedAt)
 * @method int|null getTableRowId()
 * @method void setTableRowId(int|null $tableRowId)
 * @method int|null getDeckCardId()
 * @method void setDeckCardId(int|null $deckCardId)
 * @method string|null getRequester()
 * @method void setRequester(string|null $requester)
 * @method int|null getFormSubmissionId()
 * @method void setFormSubmissionId(int|null $formSubmissionId)
 * @method int|null getRemindedAt()
 * @method void setRemindedAt(int|null $remindedAt)
 * @method string|null getRecurrence()
 * @method void setRecurrence(string|null $recurrence)
 * @method int|null getRecurrenceInterval()
 * @method void setRecurrenceInterval(int|null $recurrenceInterval)
 * @method string|null getRecurrenceEnd()
 * @method void setRecurrenceEnd(string|null $recurrenceEnd)
 * @method int|null getRecurrenceNextId()
 * @method void setRecurrenceNextId(int|null $recurrenceNextId)
 * @method string|null getApprover()
 * @method void setApprover(string|null $approver)
 * @method string|null getApprovalStatus()
 * @method void setApprovalStatus(string|null $approvalStatus)
 * @method string|null getApprovalComment()
 * @method void setApprovalComment(string|null $approvalComment)
 * @method string|null getApprovalBy()
 * @method void setApprovalBy(string|null $approvalBy)
 * @method int|null getApprovalAt()
 * @method void setApprovalAt(int|null $approvalAt)
 * @method int|null getRecurrenceDay()
 * @method void setRecurrenceDay(int|null $recurrenceDay)
 * @method int|null getEquipmentId()
 * @method void setEquipmentId(int|null $equipmentId)
 * @method int|null getMaintPlanId()
 * @method void setMaintPlanId(int|null $maintPlanId)
 */
class Task extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $parentId = null;
	protected $title = null;
	protected $description = null;
	protected $type = null;
	protected $status = null;
	protected $priority = null;
	protected $startDate = null;
	protected $endDate = null;
	protected $progress = null;
	protected $estimatedHours = null;
	protected $budget = null;
	protected $clientApproval = null;
	protected $requesterName = null;
	protected $requesterEmail = null;
	protected $slaWarned = null;
	protected $slaResolvedAt = null;
	protected $slaRespondedAt = null;
	protected $slaResolutionDue = null;
	protected $slaResponseDue = null;
	protected $slaContractId = null;
	protected $color = null;
	protected $sortOrder = null;
	protected $createdBy = null;
	protected $createdAt = null;
	protected $updatedAt = null;
	protected $completedAt = null;
	protected $remindedAt = null;
	protected $recurrence = null;
	protected $recurrenceInterval = null;
	protected $recurrenceEnd = null;
	protected $recurrenceNextId = null;
	protected $recurrenceDay = null;
	protected $approver = null;
	protected $approvalStatus = null;
	protected $approvalComment = null;
	protected $approvalBy = null;
	protected $approvalAt = null;
	protected $deckCardId = null;
	protected $requester = null;
	protected $formSubmissionId = null;
	protected $tableRowId = null;
	protected $equipmentId = null;
	protected $maintPlanId = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('parentId', 'integer');
		$this->addType('title', 'string');
		$this->addType('description', 'string');
		$this->addType('type', 'string');
		$this->addType('status', 'string');
		$this->addType('priority', 'integer');
		$this->addType('startDate', 'string');
		$this->addType('endDate', 'string');
		$this->addType('progress', 'integer');
		$this->addType('estimatedHours', 'float');
		$this->addType('budget', 'float');
		$this->addType('clientApproval', 'boolean');
		$this->addType('slaWarned', 'integer');
		$this->addType('slaResolvedAt', 'integer');
		$this->addType('slaRespondedAt', 'integer');
		$this->addType('slaResolutionDue', 'integer');
		$this->addType('slaResponseDue', 'integer');
		$this->addType('slaContractId', 'integer');
		$this->addType('color', 'string');
		$this->addType('sortOrder', 'integer');
		$this->addType('createdBy', 'string');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
		$this->addType('completedAt', 'integer');
		$this->addType('remindedAt', 'integer');
		$this->addType('recurrenceInterval', 'integer');
		$this->addType('recurrenceNextId', 'integer');
		$this->addType('recurrenceDay', 'integer');
		$this->addType('approvalAt', 'integer');
		$this->addType('deckCardId', 'integer');
		$this->addType('formSubmissionId', 'integer');
		$this->addType('tableRowId', 'integer');
		$this->addType('equipmentId', 'integer');
		$this->addType('maintPlanId', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'recurrence' => $this->recurrence,
			'recurrenceInterval' => $this->recurrenceInterval,
			'recurrenceEnd' => $this->recurrenceEnd,
			'recurrenceNextId' => $this->recurrenceNextId,
			'approver' => $this->approver,
			'approvalStatus' => $this->approvalStatus,
			'approvalComment' => $this->approvalComment,
			'approvalBy' => $this->approvalBy,
			'approvalAt' => $this->approvalAt,
			'parentId' => $this->parentId,
			'equipmentId' => $this->equipmentId,
			'maintPlanId' => $this->maintPlanId,
			'title' => $this->title,
			'description' => $this->description,
			'type' => $this->type,
			'status' => $this->status,
			'priority' => $this->priority,
			'startDate' => $this->startDate,
			'endDate' => $this->endDate,
			'progress' => $this->progress,
			'estimatedHours' => $this->estimatedHours,
			'budget' => $this->budget,
			'clientApproval' => $this->clientApproval,
			'requesterName' => $this->requesterName,
			'requesterEmail' => $this->requesterEmail,
			'slaResolvedAt' => $this->slaResolvedAt,
			'slaRespondedAt' => $this->slaRespondedAt,
			'slaResolutionDue' => $this->slaResolutionDue,
			'slaResponseDue' => $this->slaResponseDue,
			'slaContractId' => $this->slaContractId,
			'color' => $this->color,
			'sortOrder' => $this->sortOrder,
			'createdBy' => $this->createdBy,
			'createdAt' => $this->createdAt,
			'updatedAt' => $this->updatedAt,
			'completedAt' => $this->completedAt,
			'deckCardId' => $this->deckCardId,
			'fromRequest' => $this->formSubmissionId !== null,
			'tableRowId' => $this->tableRowId,
		];
	}
}
