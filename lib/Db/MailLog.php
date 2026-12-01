<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_mail_log : e-mail déjà traité par la relève de la boîte des demandes (évite les doublons).
 *
 * @method string|null getMessageHash()
 * @method void setMessageHash(string|null $messageHash)
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getSender()
 * @method void setSender(string|null $sender)
 * @method string|null getSubject()
 * @method void setSubject(string|null $subject)
 * @method string|null getOutcome()
 * @method void setOutcome(string|null $outcome)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class MailLog extends Entity {
	protected $messageHash = null;
	protected $projectId = null;
	protected $taskId = null;
	protected $sender = null;
	protected $subject = null;
	protected $outcome = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
