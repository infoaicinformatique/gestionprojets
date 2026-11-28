<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_reviews : réunion d'équipe (mode réunion) d'un projet.
 *
 * notes : {taskId: {text, by, at}} ; decisions : [{type: decision|action|remark, text, by, at, source, taskId?}] ;
 * attendees : [uid] ; matrix_event : message d'ouverture dans le salon Element (racine du fil) ;
 * matrix_seen : identifiants des réponses Element déjà reprises.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getStartedBy()
 * @method void setStartedBy(string|null $startedBy)
 * @method int|null getStartedAt()
 * @method void setStartedAt(int|null $startedAt)
 * @method int|null getEndedAt()
 * @method void setEndedAt(int|null $endedAt)
 * @method int|null getSince()
 * @method void setSince(int|null $since)
 * @method string|null getNextDate()
 * @method void setNextDate(string|null $nextDate)
 * @method string|null getNotes()
 * @method void setNotes(string|null $notes)
 * @method string|null getDecisions()
 * @method void setDecisions(string|null $decisions)
 * @method string|null getAttendees()
 * @method void setAttendees(string|null $attendees)
 * @method string|null getReportPath()
 * @method void setReportPath(string|null $reportPath)
 * @method string|null getMatrixEvent()
 * @method void setMatrixEvent(string|null $matrixEvent)
 * @method string|null getMatrixSeen()
 * @method void setMatrixSeen(string|null $matrixSeen)
 */
class Review extends Entity {
	protected $projectId = null;
	protected $startedBy = null;
	protected $startedAt = null;
	protected $endedAt = null;
	protected $since = null;
	protected $nextDate = null;
	protected $notes = null;
	protected $decisions = null;
	protected $attendees = null;
	protected $reportPath = null;
	protected $matrixEvent = null;
	protected $matrixSeen = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('startedAt', 'integer');
		$this->addType('endedAt', 'integer');
		$this->addType('since', 'integer');
	}

	/** @return array<array-key, mixed> */
	public function json(string $field): array {
		$v = json_decode((string)$this->{'get' . ucfirst($field)}(), true);
		return is_array($v) ? $v : [];
	}
}
