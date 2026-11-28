<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_rule_runs : exécution d'une règle sur une tâche (historique, et une seule fois par tâche pour les
 * déclencheurs dans le temps).
 *
 * @method int|null getRuleId()
 * @method void setRuleId(int|null $ruleId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getRanAt()
 * @method void setRanAt(int|null $ranAt)
 * @method string|null getSummary()
 * @method void setSummary(string|null $summary)
 */
class RuleRun extends Entity {
	protected $ruleId = null;
	protected $taskId = null;
	protected $ranAt = null;
	protected $summary = null;

	public function __construct() {
		$this->addType('ruleId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('ranAt', 'integer');
	}
}
