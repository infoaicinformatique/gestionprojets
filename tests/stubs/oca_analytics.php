<?php

// Interfaces de l'application Analytics (pour l'analyse statique uniquement)

namespace OCA\Analytics\Datasource;

interface IDatasource {
	public function getName(): string;

	public function getId(): int;

	public function getTemplate(): array;

	public function readData($option): array;
}

interface IReportTemplateProvider {
	public function getReportTemplates(): array;
}
