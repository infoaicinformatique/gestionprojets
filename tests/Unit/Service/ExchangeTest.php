<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\ExchangeService;
use PHPUnit\Framework\TestCase;

class ExchangeTest extends TestCase {
	private const MSP = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Project xmlns="http://schemas.microsoft.com/project">
  <Name>Chantier</Name>
  <Tasks>
    <Task><UID>0</UID><ID>0</ID><Name>Chantier</Name><OutlineLevel>0</OutlineLevel><Summary>1</Summary></Task>
    <Task><UID>1</UID><ID>1</ID><Name>Études</Name><OutlineLevel>1</OutlineLevel><Summary>1</Summary>
      <Start>2027-01-04T08:00:00</Start><Finish>2027-01-29T17:00:00</Finish><PercentComplete>40</PercentComplete></Task>
    <Task><UID>2</UID><ID>2</ID><Name>Relevés</Name><OutlineLevel>2</OutlineLevel><Priority>900</Priority>
      <Start>2027-01-04T08:00:00</Start><Finish>2027-01-08T17:00:00</Finish><PercentComplete>100</PercentComplete>
      <Work>PT40H0M0S</Work><Notes>Avec le géomètre</Notes></Task>
    <Task><UID>3</UID><ID>3</ID><Name>Plans</Name><OutlineLevel>2</OutlineLevel>
      <Start>2027-01-11T08:00:00</Start><Finish>2027-01-29T17:00:00</Finish><PercentComplete>10</PercentComplete>
      <PredecessorLink><PredecessorUID>2</PredecessorUID><Type>1</Type><LinkLag>9600</LinkLag></PredecessorLink></Task>
    <Task><UID>4</UID><ID>4</ID><Name>Permis déposé</Name><OutlineLevel>1</OutlineLevel><Milestone>1</Milestone>
      <Start>2027-02-01T08:00:00</Start><Finish>2027-02-01T08:00:00</Finish>
      <PredecessorLink><PredecessorUID>3</PredecessorUID><Type>3</Type></PredecessorLink></Task>
  </Tasks>
  <Resources><Resource><UID>1</UID><Name>Bob</Name><EmailAddress>bob@societe-a.fr</EmailAddress></Resource></Resources>
  <Assignments><Assignment><UID>1</UID><TaskUID>3</TaskUID><ResourceUID>1</ResourceUID></Assignment></Assignments>
</Project>
XML;

	public function testMsProjectTasksHierarchyAndLinks(): void {
		$r = ExchangeService::parseMsProject(self::MSP);
		$byKey = array_column($r['tasks'], null, 'key');
		$this->assertSame([1, 2, 3, 4], array_keys($byKey));
		$this->assertSame('phase', $byKey['1']['type']);
		$this->assertSame('1', $byKey['2']['parentKey']);
		$this->assertSame(['done', 3, 40.0, 'Avec le géomètre'], [$byKey['2']['status'], $byKey['2']['priority'], $byKey['2']['estimatedHours'], $byKey['2']['description']]);
		$this->assertSame(['2027-01-11', '2027-01-29', 'in_progress', ['bob@societe-a.fr']],
			[$byKey['3']['startDate'], $byKey['3']['endDate'], $byKey['3']['status'], $byKey['3']['assignees']]);
		$this->assertSame(['milestone', '2027-02-01', '2027-02-01'], [$byKey['4']['type'], $byKey['4']['startDate'], $byKey['4']['endDate']]);
		$this->assertArrayNotHasKey('parentKey', $byKey['4']);
		$this->assertSame([
			['predecessor' => '2', 'successor' => '3', 'type' => 'FS', 'lag' => 2],
			['predecessor' => '3', 'successor' => '4', 'type' => 'SS', 'lag' => 0],
		], $r['dependencies']);
	}

	public function testSpreadsheetRowsWithFrenchHeadersAndLevels(): void {
		$items = ExchangeService::rowsToItems([
			['Niveau', 'Tâche', 'Début', 'Échéance', 'Statut', 'Responsable', 'Avancement', 'Jalon'],
			['1', 'Lot 1', '04/01/2027', '29/01/2027', '', '', '', ''],
			['2', 'Maçonnerie', '46391', '46395', 'En cours', 'bob; alice', '50 %', ''],
			['', '', '', '', '', '', '', ''],
			['1', 'Réception', '', '2027-02-05', 'à faire', '', '', 'oui'],
		]);
		$this->assertCount(3, $items);
		$this->assertSame(['ligne2', null], [$items[0]['key'], $items[0]['parentKey'] ?? null]);
		$this->assertSame(['ligne2', '2027-01-04', '2027-01-08', 'in_progress', ['bob', 'alice']],
			[$items[1]['parentKey'], $items[1]['startDate'], $items[1]['endDate'], $items[1]['status'], $items[1]['assignees']]);
		$this->assertSame(['milestone', '2027-02-05', '2027-02-05', 'todo'],
			[$items[2]['type'], $items[2]['startDate'], $items[2]['endDate'], $items[2]['status']]);
	}

	public function testCsvDelimiterAndEncoding(): void {
		$rows = ExchangeService::readCsv("\xEF\xBB\xBFTitre;Fin\n\"Plans; version 2\";15/03/2027\n");
		$this->assertSame([['Titre', 'Fin'], ['Plans; version 2', '15/03/2027']], $rows);
		$latin = mb_convert_encoding("Titre,Fin\nRéunion,2027-03-01\n", 'Windows-1252', 'UTF-8');
		$this->assertSame('Réunion', ExchangeService::readCsv($latin)[1][0]);
	}

	public function testXlsxRoundTrip(): void {
		$bytes = ExchangeService::writeXlsx([
			['N°', 'Titre', 'Fin', 'Charge (h)'],
			[1, 'Plans & coupes <A3>', ['date' => '2027-01-29'], 12.5],
		]);
		$rows = ExchangeService::readXlsx($bytes);
		$this->assertSame(['N°', 'Titre', 'Fin', 'Charge (h)'], $rows[0]);
		$this->assertSame('Plans & coupes <A3>', $rows[1][1]);
		$this->assertSame('2027-01-29', ExchangeService::date($rows[1][2]));
		$this->assertSame('12.5', $rows[1][3]);
	}
}
