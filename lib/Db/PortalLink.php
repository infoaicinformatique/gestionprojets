<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_portal_links : lien du portail client d'un projet (accès sans compte, droits choisis).
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getToken()
 * @method void setToken(string|null $token)
 * @method string|null getLabel()
 * @method void setLabel(string|null $label)
 * @method string|null getEmail()
 * @method void setEmail(string|null $email)
 * @method string|null getOptions()
 * @method void setOptions(string|null $options)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getExpiresAt()
 * @method void setExpiresAt(int|null $expiresAt)
 * @method int|null getLastAccess()
 * @method void setLastAccess(int|null $lastAccess)
 * @method bool|null getRevoked()
 * @method void setRevoked(bool|null $revoked)
 */
class PortalLink extends Entity {
	protected $projectId = null;
	protected $token = null;
	protected $label = null;
	protected $email = null;
	protected $options = null;
	protected $createdBy = null;
	protected $createdAt = null;
	protected $expiresAt = null;
	protected $lastAccess = null;
	protected $revoked = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('expiresAt', 'integer');
		$this->addType('lastAccess', 'integer');
		$this->addType('revoked', 'boolean');
	}
}
