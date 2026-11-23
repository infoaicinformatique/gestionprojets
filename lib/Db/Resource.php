<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_resources
 *
 * @method string|null getType()
 * @method void setType(string|null $type)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getDescription()
 * @method void setDescription(string|null $description)
 * @method float|null getCapacity()
 * @method void setCapacity(float|null $capacity)
 * @method float|null getCostRate()
 * @method void setCostRate(float|null $costRate)
 * @method string|null getUnit()
 * @method void setUnit(string|null $unit)
 * @method string|null getColor()
 * @method void setColor(string|null $color)
 * @method bool|null getActive()
 * @method void setActive(bool|null $active)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Resource extends Entity implements JsonSerializable {
	protected $type = null;
	protected $userId = null;
	protected $name = null;
	protected $description = null;
	protected $capacity = null;
	protected $costRate = null;
	protected $unit = null;
	protected $color = null;
	protected $active = null;
	protected $createdBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('type', 'string');
		$this->addType('userId', 'string');
		$this->addType('name', 'string');
		$this->addType('description', 'string');
		$this->addType('capacity', 'float');
		$this->addType('costRate', 'float');
		$this->addType('unit', 'string');
		$this->addType('color', 'string');
		$this->addType('active', 'boolean');
		$this->addType('createdBy', 'string');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'type' => $this->type,
			'userId' => $this->userId,
			'name' => $this->name,
			'description' => $this->description,
			'capacity' => $this->capacity,
			'costRate' => $this->costRate,
			'unit' => $this->unit,
			'color' => $this->color,
			'active' => $this->active,
			'createdBy' => $this->createdBy,
			'createdAt' => $this->createdAt,
		];
	}
}
