<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_credentials : accès du projet enregistrés dans l'application Passwords (aucun secret).
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getOwnerId()
 * @method void setOwnerId(string|null $ownerId)
 * @method string|null getPasswordId()
 * @method void setPasswordId(string|null $passwordId)
 * @method string|null getLabel()
 * @method void setLabel(string|null $label)
 * @method string|null getUrl()
 * @method void setUrl(string|null $url)
 * @method string|null getShares()
 * @method void setShares(string|null $shares)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Credential extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $ownerId = null;
	protected $passwordId = null;
	protected $label = null;
	protected $url = null;
	protected $shares = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('createdAt', 'integer');
	}

	/**
	 * @return array<string, string> identifiant de partage Passwords par utilisateur destinataire
	 */
	public function getShareMap(): array {
		$map = json_decode((string)$this->shares, true);
		return is_array($map) ? array_map('strval', $map) : [];
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'ownerId' => $this->ownerId,
			'passwordId' => $this->passwordId,
			'label' => $this->label,
			'url' => $this->url,
			'shares' => (object)$this->getShareMap(),
			'createdAt' => $this->createdAt,
		];
	}
}
