<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_labels
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getColor()
 * @method void setColor(string|null $color)
 */
class Label extends Entity implements JsonSerializable {
	protected $projectId = null;
	protected $name = null;
	protected $color = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('name', 'string');
		$this->addType('color', 'string');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => $this->projectId,
			'name' => $this->name,
			'color' => $this->color,
		];
	}
}
