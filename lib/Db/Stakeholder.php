<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_stakeholders
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getContactUid()
 * @method void setContactUid(string|null $contactUid)
 * @method string|null getAddressBook()
 * @method void setAddressBook(string|null $addressBook)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getEmail()
 * @method void setEmail(string|null $email)
 * @method string|null getPhone()
 * @method void setPhone(string|null $phone)
 * @method string|null getOrganization()
 * @method void setOrganization(string|null $organization)
 * @method string|null getRole()
 * @method void setRole(string|null $role)
 * @method string|null getNotes()
 * @method void setNotes(string|null $notes)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Stakeholder extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $contactUid = null;
	protected $addressBook = null;
	protected $name = null;
	protected $email = null;
	protected $phone = null;
	protected $organization = null;
	protected $role = null;
	protected $notes = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'contactUid' => $this->contactUid,
			'addressBook' => $this->addressBook,
			'name' => $this->name,
			'email' => $this->email,
			'phone' => $this->phone,
			'organization' => $this->organization,
			'role' => $this->role,
			'notes' => $this->notes,
			'createdAt' => $this->createdAt,
		];
	}
}
