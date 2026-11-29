<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_push_subs : abonnement Web Push d'un appareil (adresse du service de push et clés de l'appareil).
 *
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getEndpoint()
 * @method string|null getEndpointHash()
 * @method void setEndpointHash(string|null $endpointHash)
 * @method string|null getP256dh()
 * @method void setP256dh(string|null $p256dh)
 * @method string|null getAuth()
 * @method void setAuth(string|null $auth)
 * @method string|null getUserAgent()
 * @method void setUserAgent(string|null $userAgent)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class PushSubscription extends Entity {
	protected $userId = null;
	protected $endpoint = null;
	protected $endpointHash = null;
	protected $p256dh = null;
	protected $auth = null;
	protected $userAgent = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('createdAt', 'integer');
	}

	public function setEndpoint(?string $endpoint): void {
		$this->endpoint = $endpoint;
		$this->markFieldUpdated('endpoint');
		$this->setEndpointHash($endpoint !== null ? hash('sha256', $endpoint) : null);
	}
}
