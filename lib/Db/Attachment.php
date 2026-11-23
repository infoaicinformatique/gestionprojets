<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_attachments
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getFileId()
 * @method void setFileId(int|null $fileId)
 * @method string|null getFileOwner()
 * @method void setFileOwner(string|null $fileOwner)
 * @method string|null getFileName()
 * @method void setFileName(string|null $fileName)
 * @method string|null getMimetype()
 * @method void setMimetype(string|null $mimetype)
 * @method int|null getSize()
 * @method void setSize(int|null $size)
 * @method string|null getMode()
 * @method void setMode(string|null $mode)
 * @method string|null getAddedBy()
 * @method void setAddedBy(string|null $addedBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Attachment extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $taskId = null;
	protected $fileId = null;
	protected $fileOwner = null;
	protected $fileName = null;
	protected $mimetype = null;
	protected $size = null;
	protected $mode = null;
	protected $addedBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('fileId', 'integer');
		$this->addType('fileOwner', 'string');
		$this->addType('fileName', 'string');
		$this->addType('mimetype', 'string');
		$this->addType('size', 'integer');
		$this->addType('mode', 'string');
		$this->addType('addedBy', 'string');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'taskId' => $this->taskId,
			'fileId' => $this->fileId,
			'fileName' => $this->fileName,
			'mimetype' => $this->mimetype,
			'size' => $this->size,
			'mode' => $this->mode,
			'addedBy' => $this->addedBy,
			'createdAt' => $this->createdAt,
		];
	}
}
