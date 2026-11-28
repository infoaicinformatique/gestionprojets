<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Db\Task;
use OCA\GestionProjets\Service\AbsenceService;
use OCA\GestionProjets\Service\EquipmentService;
use OCA\GestionProjets\Service\RuleService;
use OCA\GestionProjets\Service\WeatherService;
use PHPUnit\Framework\TestCase;

class EquipmentTest extends TestCase {
	public function testMaintenanceDueDatesKeepTheEndOfMonth(): void {
		$this->assertSame('2027-03-05', EquipmentService::advance('2026-12-05', 3, 'month'));
		$this->assertSame('2027-02-28', EquipmentService::advance('2027-01-31', 1, 'month'));
		$this->assertSame('2028-02-28', EquipmentService::advance('2027-02-28', 1, 'year'), 'jour conservé (28)');
		$this->assertSame('2028-02-29', EquipmentService::advance('2024-02-29', 4, 'year'));
		$this->assertSame('2026-12-19', EquipmentService::advance('2026-12-05', 2, 'week'));
		$this->assertSame('2026-12-15', EquipmentService::advance('2026-12-05', 10, 'day'));
	}

	public function testRuleActionsAndConditionsAreCleaned(): void {
		$actions = RuleService::cleanActions([
			['type' => 'set_priority', 'value' => 9],
			['type' => 'set_status', 'value' => 'pirate'],
			['type' => 'assign', 'value' => ''],
			['type' => 'add_checklist', 'value' => "Contrôle visuel\n\n PV signé "],
			['type' => 'notify', 'to' => 'managers', 'message' => 'Retard'],
			['type' => 'rm -rf', 'value' => 1],
		]);
		$this->assertSame([
			['type' => 'set_priority', 'value' => 3],
			['type' => 'add_checklist', 'value' => ['Contrôle visuel', 'PV signé']],
			['type' => 'notify', 'to' => 'managers', 'message' => 'Retard'],
		], $actions);
		$this->assertSame(['labels' => [4], 'minPriority' => 2], RuleService::cleanConditions(['labels' => ['4'], 'minPriority' => '2', 'statuses' => ['nope'], 'titleContains' => ' ']));
	}

	public function testRuleConditions(): void {
		$t = new Task();
		$t->setTitle('Vérifier les clapets coupe-feu');
		$t->setPriority(2);
		$t->setStatus('todo');
		$t->setType('task');
		$this->assertTrue(RuleService::conditionsMatch([], $t, []));
		$this->assertTrue(RuleService::conditionsMatch(['labels' => [3, 4], 'minPriority' => 2, 'titleContains' => 'CLAPETS'], $t, [4]));
		$this->assertFalse(RuleService::conditionsMatch(['labels' => [3]], $t, [4]));
		$this->assertFalse(RuleService::conditionsMatch(['minPriority' => 3], $t, []));
		$this->assertFalse(RuleService::conditionsMatch(['hasEquipment' => true], $t, []));
		$t->setEquipmentId(7);
		$this->assertTrue(RuleService::conditionsMatch(['hasEquipment' => true, 'statuses' => ['todo']], $t, []));
	}

	public function testAbsenceKindAndWeek(): void {
		$this->assertSame('leave', AbsenceService::guessKind('Congés Noël'));
		$this->assertSame('training', AbsenceService::guessKind('Formation SST'));
		$this->assertSame('sick', AbsenceService::guessKind('Arrêt maladie'));
		$this->assertSame('oncall', AbsenceService::guessKind('Astreinte technique'));
		$this->assertSame('2026-W48', WeatherService::weekOf(new \DateTimeImmutable('2026-11-28')));
		$this->assertSame('2026-W53', WeatherService::weekOf(new \DateTimeImmutable('2027-01-01')));
	}
}
