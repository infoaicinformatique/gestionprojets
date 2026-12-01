<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_stock_items : pièce ou fourniture du stock (quantité, seuil d'alerte, coût unitaire).
 *
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getReference()
 * @method void setReference(string|null $reference)
 * @method string|null getUnit()
 * @method void setUnit(string|null $unit)
 * @method float|null getQuantity()
 * @method void setQuantity(float|null $quantity)
 * @method float|null getMinQuantity()
 * @method void setMinQuantity(float|null $minQuantity)
 * @method float|null getUnitCost()
 * @method void setUnitCost(float|null $unitCost)
 * @method string|null getLocation()
 * @method void setLocation(string|null $location)
 * @method string|null getSupplier()
 * @method void setSupplier(string|null $supplier)
 * @method bool|null getActive()
 * @method void setActive(bool|null $active)
 * @method bool|null getAlerted()
 * @method void setAlerted(bool|null $alerted)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class StockItem extends Entity {
	protected $name = null;
	protected $reference = null;
	protected $unit = null;
	protected $quantity = null;
	protected $minQuantity = null;
	protected $unitCost = null;
	protected $location = null;
	protected $supplier = null;
	protected $active = null;
	protected $alerted = null;
	protected $createdAt = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('quantity', 'float');
		$this->addType('minQuantity', 'float');
		$this->addType('unitCost', 'float');
		$this->addType('active', 'boolean');
		$this->addType('alerted', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
