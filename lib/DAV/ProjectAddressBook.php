<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use OCA\DAV\CardDAV\Integration\ExternalAddressBook;
use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Service\ProjectContactsService;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\PropPatch;
use Sabre\DAVACL\ACLTrait;
use Sabre\DAVACL\IACL;

/**
 * Carnet d'adresses « Projet : <nom> » (lecture seule).
 */
class ProjectAddressBook extends ExternalAddressBook implements IACL {
	use ACLTrait;

	/** @var array<string, string>|null fiches vCard par nom de fichier */
	private ?array $cards = null;

	public function __construct(
		private string $principalUri,
		private Project $project,
		private ProjectContactsService $contacts,
	) {
		parent::__construct(Application::APP_ID, 'project-' . $project->getId());
	}

	/**
	 * @return array<string, string>
	 */
	private function cards(): array {
		return $this->cards ??= $this->contacts->cards($this->project);
	}

	public function getChildren(): array {
		$out = [];
		foreach ($this->cards() as $name => $vcard) {
			$out[] = new ProjectCard($name, $vcard, $this->principalUri);
		}
		return $out;
	}

	public function getChild($name) {
		$cards = $this->cards();
		if (!isset($cards[$name])) {
			throw new NotFound('Fiche introuvable');
		}
		return new ProjectCard($name, $cards[$name], $this->principalUri);
	}

	public function childExists($name): bool {
		return isset($this->cards()[$name]);
	}

	public function createFile($name, $data = null) {
		throw new Forbidden('Carnet d\'adresses du projet en lecture seule');
	}

	public function delete() {
		throw new Forbidden('Carnet d\'adresses du projet en lecture seule');
	}

	public function getLastModified() {
		return null;
	}

	public function propPatch(PropPatch $propPatch) {
		throw new Forbidden('Carnet d\'adresses du projet en lecture seule');
	}

	public function getProperties($properties) {
		return [
			'principaluri' => $this->principalUri,
			'{DAV:}displayname' => 'Projet : ' . $this->project->getName(),
			'{http://owncloud.org/ns}read-only' => true,
			'{http://calendarserver.org/ns/}getctag' => 'gp-' . md5(implode('', $this->cards())),
		];
	}

	public function getOwner() {
		return $this->principalUri;
	}

	public function getGroup() {
		return null;
	}

	public function getACL() {
		return [['privilege' => '{DAV:}read', 'principal' => $this->principalUri, 'protected' => true]];
	}
}
