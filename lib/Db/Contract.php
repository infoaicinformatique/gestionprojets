<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_contracts : contrat de maintenance d'un projet : délais garantis de prise en charge et de résolution, en heures ouvrées.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getClientName()
 * @method void setClientName(string|null $clientName)
 * @method string|null getDelays()
 * @method void setDelays(string|null $delays)
 * @method int|null getHoursStart()
 * @method void setHoursStart(int|null $hoursStart)
 * @method int|null getHoursEnd()
 * @method void setHoursEnd(int|null $hoursEnd)
 * @method bool|null getAllTasks()
 * @method void setAllTasks(bool|null $allTasks)
 * @method string|null getStartsOn()
 * @method void setStartsOn(string|null $startsOn)
 * @method string|null getEndsOn()
 * @method void setEndsOn(string|null $endsOn)
 * @method bool|null getActive()
 * @method void setActive(bool|null $active)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Contract extends Entity {
	protected $projectId = null;
	protected $name = null;
	protected $clientName = null;
	protected $delays = null;
	protected $hoursStart = null;
	protected $hoursEnd = null;
	protected $allTasks = null;
	protected $startsOn = null;
	protected $endsOn = null;
	protected $active = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('hoursStart', 'integer');
		$this->addType('hoursEnd', 'integer');
		$this->addType('allTasks', 'boolean');
		$this->addType('active', 'boolean');
		$this->addType('createdAt', 'integer');
	}
}
