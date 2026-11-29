<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_timesheets : feuille de temps hebdomadaire d'une personne (soumise, validée ou renvoyée).
 *
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getWeek()
 * @method void setWeek(string|null $week)
 * @method string|null getStatus()
 * @method void setStatus(string|null $status)
 * @method float|null getHours()
 * @method void setHours(float|null $hours)
 * @method int|null getSubmittedAt()
 * @method void setSubmittedAt(int|null $submittedAt)
 * @method string|null getDecidedBy()
 * @method void setDecidedBy(string|null $decidedBy)
 * @method int|null getDecidedAt()
 * @method void setDecidedAt(int|null $decidedAt)
 * @method string|null getComment()
 * @method void setComment(string|null $comment)
 * @method int|null getRemindedAt()
 * @method void setRemindedAt(int|null $remindedAt)
 */
class Timesheet extends Entity {
	protected $userId = null;
	protected $week = null;
	protected $status = null;
	protected $hours = null;
	protected $submittedAt = null;
	protected $decidedBy = null;
	protected $decidedAt = null;
	protected $comment = null;
	protected $remindedAt = null;

	public function __construct() {
		$this->addType('hours', 'float');
		$this->addType('submittedAt', 'integer');
		$this->addType('decidedAt', 'integer');
		$this->addType('remindedAt', 'integer');
	}
}
