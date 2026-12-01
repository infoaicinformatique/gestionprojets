<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_portal_messages : message échangé avec le client sur le portail du projet.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getLinkId()
 * @method void setLinkId(int|null $linkId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method string|null getAuthorKind()
 * @method void setAuthorKind(string|null $authorKind)
 * @method string|null getAuthorName()
 * @method void setAuthorName(string|null $authorName)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getMessage()
 * @method void setMessage(string|null $message)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class PortalMessage extends Entity {
	protected $projectId = null;
	protected $linkId = null;
	protected $taskId = null;
	protected $authorKind = null;
	protected $authorName = null;
	protected $userId = null;
	protected $message = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('linkId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
