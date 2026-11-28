<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_rules : règle d'automatisation d'un projet (« quand… si… alors… »).
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method bool|null getEnabled()
 * @method void setEnabled(bool|null $enabled)
 * @method string|null getTriggerType()
 * @method void setTriggerType(string|null $triggerType)
 * @method string|null getTriggerValue()
 * @method void setTriggerValue(string|null $triggerValue)
 * @method string|null getConditions()
 * @method void setConditions(string|null $conditions)
 * @method string|null getActions()
 * @method void setActions(string|null $actions)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getRunCount()
 * @method void setRunCount(int|null $runCount)
 * @method int|null getLastRun()
 * @method void setLastRun(int|null $lastRun)
 */
class Rule extends Entity {
	protected $projectId = null;
	protected $name = null;
	protected $enabled = null;
	protected $triggerType = null;
	protected $triggerValue = null;
	protected $conditions = null;
	protected $actions = null;
	protected $createdBy = null;
	protected $createdAt = null;
	protected $runCount = null;
	protected $lastRun = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('enabled', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('runCount', 'integer');
		$this->addType('lastRun', 'integer');
	}
}
