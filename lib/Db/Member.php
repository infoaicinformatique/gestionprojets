<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_members
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getType()
 * @method void setType(string|null $type)
 * @method string|null getPrincipal()
 * @method void setPrincipal(string|null $principal)
 * @method string|null getRole()
 * @method void setRole(string|null $role)
 * @method int|null getShareId()
 * @method void setShareId(int|null $shareId)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Member extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $type = null;
	protected $principal = null;
	protected $role = null;
	protected $shareId = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('type', 'string');
		$this->addType('principal', 'string');
		$this->addType('role', 'string');
		$this->addType('shareId', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'type' => $this->type,
			'principal' => $this->principal,
			'role' => $this->role,
			'createdAt' => $this->createdAt,
		];
	}
}
