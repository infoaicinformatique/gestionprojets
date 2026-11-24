<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_note_links : fichier Markdown (note, page Collectives, document) qui cite une tâche.
 *
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getFileId()
 * @method void setFileId(int|null $fileId)
 * @method string|null getOwner()
 * @method void setOwner(string|null $owner)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class NoteLink extends Entity {
	protected $taskId = null;
	protected $fileId = null;
	protected $owner = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('taskId', 'integer');
		$this->addType('fileId', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
