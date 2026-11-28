<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_equipments : équipement suivi (CTA, pompe, clapet coupe-feu, caméra…) rattaché à un projet, avec un jeton
 * de QR code stable (l'étiquette collée sur l'équipement reste valable).
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getCode()
 * @method void setCode(string|null $code)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getCategory()
 * @method void setCategory(string|null $category)
 * @method string|null getLocation()
 * @method void setLocation(string|null $location)
 * @method string|null getSupplier()
 * @method void setSupplier(string|null $supplier)
 * @method string|null getContract()
 * @method void setContract(string|null $contract)
 * @method string|null getSerial()
 * @method void setSerial(string|null $serial)
 * @method string|null getInstallDate()
 * @method void setInstallDate(string|null $installDate)
 * @method string|null getNotes()
 * @method void setNotes(string|null $notes)
 * @method string|null getQrToken()
 * @method void setQrToken(string|null $qrToken)
 * @method bool|null getArchived()
 * @method void setArchived(bool|null $archived)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class Equipment extends Entity {
	protected $projectId = null;
	protected $code = null;
	protected $name = null;
	protected $category = null;
	protected $location = null;
	protected $supplier = null;
	protected $contract = null;
	protected $serial = null;
	protected $installDate = null;
	protected $notes = null;
	protected $qrToken = null;
	protected $archived = null;
	protected $createdBy = null;
	protected $createdAt = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('archived', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
