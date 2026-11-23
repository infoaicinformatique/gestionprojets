<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use Sabre\CardDAV\ICard;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAVACL\ACLTrait;
use Sabre\DAVACL\IACL;

/**
 * Fiche vCard du carnet d'adresses d'un projet (lecture seule).
 */
class ProjectCard implements ICard, IACL {
	use ACLTrait;

	public function __construct(
		private string $name,
		private string $vcard,
		private string $principalUri,
	) {
	}

	public function getName() {
		return $this->name;
	}

	public function get() {
		return $this->vcard;
	}

	public function getContentType() {
		return 'text/vcard; charset=utf-8';
	}

	public function getETag() {
		return '"' . md5($this->vcard) . '"';
	}

	public function getSize() {
		return strlen($this->vcard);
	}

	public function getLastModified() {
		return null;
	}

	public function put($data) {
		throw new Forbidden('Fiche en lecture seule');
	}

	public function delete() {
		throw new Forbidden('Fiche en lecture seule');
	}

	public function setName($name) {
		throw new Forbidden('Fiche en lecture seule');
	}

	public function getOwner() {
		return $this->principalUri;
	}

	public function getACL() {
		return [['privilege' => '{DAV:}read', 'principal' => $this->principalUri, 'protected' => true]];
	}
}
