<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_baseline_tasks : dates d'une tâche dans un planning de référence.
 *
 * @method int|null getBaselineId()
 * @method void setBaselineId(int|null $baselineId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getTitle()
 * @method void setTitle(string|null $title)
 * @method string|null getType()
 * @method void setType(string|null $type)
 * @method string|null getStartDate()
 * @method void setStartDate(string|null $startDate)
 * @method string|null getEndDate()
 * @method void setEndDate(string|null $endDate)
 * @method float|null getEstimatedHours()
 * @method void setEstimatedHours(float|null $estimatedHours)
 */
class BaselineTask extends Entity {
	protected $baselineId = null;
	protected $taskId = null;
	protected $title = null;
	protected $type = null;
	protected $startDate = null;
	protected $endDate = null;
	protected $estimatedHours = null;

	public function __construct() {
		$this->addType('baselineId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('estimatedHours', 'float');
	}
}
