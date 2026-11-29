<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_xdeps : dépendance entre deux tâches de projets différents (fin → début, avec décalage en jours).
 *
 * @method int|null getPredecessorId()
 * @method void setPredecessorId(int|null $predecessorId)
 * @method int|null getSuccessorId()
 * @method void setSuccessorId(int|null $successorId)
 * @method int|null getLag()
 * @method void setLag(int|null $lag)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(string|null $createdBy)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class CrossDependency extends Entity {
	protected $predecessorId = null;
	protected $successorId = null;
	protected $lag = null;
	protected $createdBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('predecessorId', 'integer');
		$this->addType('successorId', 'integer');
		$this->addType('lag', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
