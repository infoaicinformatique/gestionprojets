<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_chat_accounts : compte d'un utilisateur Nextcloud dans une messagerie (Element / Matrix, Mattermost,
 * Rocket.Chat), saisi par l'utilisateur ou par un administrateur.
 *
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getService()
 * @method void setService(string|null $service)
 * @method string|null getExternalId()
 * @method void setExternalId(string|null $externalId)
 * @method string|null getSetBy()
 * @method void setSetBy(string|null $setBy)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class ChatAccount extends Entity {
	protected $userId = null;
	protected $service = null;
	protected $externalId = null;
	protected $setBy = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('updatedAt', 'integer');
	}
}
