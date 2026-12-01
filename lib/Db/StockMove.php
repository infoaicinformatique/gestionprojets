<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_stock_moves : mouvement de stock (entrée, sortie, inventaire), éventuellement lié à un projet, une tâche ou un rapport.
 *
 * @method int|null getItemId()
 * @method void setItemId(int|null $itemId)
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getReportId()
 * @method void setReportId(int|null $reportId)
 * @method string|null getKind()
 * @method void setKind(string|null $kind)
 * @method float|null getQuantity()
 * @method void setQuantity(float|null $quantity)
 * @method float|null getUnitCost()
 * @method void setUnitCost(float|null $unitCost)
 * @method string|null getUserId()
 * @method void setUserId(string|null $userId)
 * @method string|null getComment()
 * @method void setComment(string|null $comment)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class StockMove extends Entity {
	protected $itemId = null;
	protected $projectId = null;
	protected $taskId = null;
	protected $reportId = null;
	protected $kind = null;
	protected $quantity = null;
	protected $unitCost = null;
	protected $userId = null;
	protected $comment = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('itemId', 'integer');
		$this->addType('projectId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('reportId', 'integer');
		$this->addType('quantity', 'float');
		$this->addType('unitCost', 'float');
		$this->addType('createdAt', 'integer');
	}
}
