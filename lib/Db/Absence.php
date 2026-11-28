<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_absences : absence d'une personne (congés, formation, maladie, autre) ou astreinte (pour information,
 * sans effet sur la capacité). source : manual (saisie) ou calendar (importée de son agenda Nextcloud).
 *
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getStartDate()
 * @method void setStartDate(string|null $startDate)
 * @method string|null getEndDate()
 * @method void setEndDate(string|null $endDate)
 * @method string|null getKind()
 * @method void setKind(string|null $kind)
 * @method string|null getNote()
 * @method void setNote(string|null $note)
 * @method string|null getSource()
 * @method void setSource(string|null $source)
 * @method string|null getSourceUid()
 * @method void setSourceUid(string|null $sourceUid)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Absence extends Entity {
	protected $userId = null;
	protected $startDate = null;
	protected $endDate = null;
	protected $kind = null;
	protected $note = null;
	protected $source = null;
	protected $sourceUid = null;
	protected $createdBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('createdAt', 'integer');
	}
}
