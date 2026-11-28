<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_weather : météo hebdomadaire d'un projet (sunny, cloudy, rainy, stormy) et commentaire du responsable.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getWeek()
 * @method void setWeek(string|null $week)
 * @method string|null getWeather()
 * @method void setWeather(string|null $weather)
 * @method string|null getComment()
 * @method void setComment(string|null $comment)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class Weather extends Entity {
	protected $projectId = null;
	protected $week = null;
	protected $weather = null;
	protected $comment = null;
	protected $userId = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
