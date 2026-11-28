<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_maint_plans : maintenance préventive (ou contrôle réglementaire) d'un équipement, tous les « every » « unit »
 * (day, week, month, year). La tâche de l'échéance next_date est créée lead_days jours avant.
 *
 * @method int|null getEquipmentId()
 * @method void setEquipmentId(int|null $equipmentId)
 * @method string|null getTitle()
 * @method void setTitle(string|null $title)
 * @method int|null getEvery()
 * @method void setEvery(int|null $every)
 * @method string|null getUnit()
 * @method void setUnit(string|null $unit)
 * @method string|null getNextDate()
 * @method void setNextDate(string|null $nextDate)
 * @method int|null getLeadDays()
 * @method void setLeadDays(int|null $leadDays)
 * @method string|null getAssignee()
 * @method void setAssignee(string|null $assignee)
 * @method string|null getChecklist()
 * @method void setChecklist(string|null $checklist)
 * @method bool|null getRegulatory()
 * @method void setRegulatory(bool|null $regulatory)
 * @method bool|null getActive()
 * @method void setActive(bool|null $active)
 * @method int|null getLastTaskId()
 * @method void setLastTaskId(int|null $lastTaskId)
 * @method string|null getLastDone()
 * @method void setLastDone(string|null $lastDone)
 */
class MaintPlan extends Entity {
	protected $equipmentId = null;
	protected $title = null;
	protected $every = null;
	protected $unit = null;
	protected $nextDate = null;
	protected $leadDays = null;
	protected $assignee = null;
	protected $checklist = null;
	protected $regulatory = null;
	protected $active = null;
	protected $lastTaskId = null;
	protected $lastDone = null;

	public function __construct() {
		$this->addType('equipmentId', 'integer');
		$this->addType('every', 'integer');
		$this->addType('leadDays', 'integer');
		$this->addType('regulatory', 'boolean');
		$this->addType('active', 'boolean');
		$this->addType('lastTaskId', 'integer');
	}
}
