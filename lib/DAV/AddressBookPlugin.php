<?php

declare(strict_types=1);

namespace OCA\GestionProjets\DAV;

use OCA\DAV\CardDAV\Integration\ExternalAddressBook;
use OCA\DAV\CardDAV\Integration\IAddressBookProvider;
use OCA\GestionProjets\AppInfo\Application;
use OCA\GestionProjets\Service\ProjectContactsService;

/**
 * Expose un carnet d'adresses CardDAV par projet (équipe et parties prenantes), en lecture seule,
 * dans l'espace de chaque membre : application Contacts, téléphones (DAVx⁵, iOS…), Thunderbird.
 */
class AddressBookPlugin implements IAddressBookProvider {
	public function __construct(
		private ProjectContactsService $contacts,
	) {
	}

	public function getAppId(): string {
		return Application::APP_ID;
	}

	public function fetchAllForAddressBookHome(string $principalUri): array {
		$uid = $this->uid($principalUri);
		if ($uid === null || !$this->contacts->isEnabled()) {
			return [];
		}
		return array_map(fn ($p) => new ProjectAddressBook($principalUri, $p, $this->contacts), $this->contacts->getProjects($uid));
	}

	public function hasAddressBookInAddressBookHome(string $principalUri, string $uri): bool {
		return $this->getAddressBookInAddressBookHome($principalUri, $uri) !== null;
	}

	public function getAddressBookInAddressBookHome(string $principalUri, string $uri): ?ExternalAddressBook {
		$uid = $this->uid($principalUri);
		if ($uid === null || !$this->contacts->isEnabled() || !preg_match('/^project-(\d+)$/', $uri, $m)) {
			return null;
		}
		foreach ($this->contacts->getProjects($uid) as $project) {
			if ((int)$project->getId() === (int)$m[1]) {
				return new ProjectAddressBook($principalUri, $project, $this->contacts);
			}
		}
		return null;
	}

	private function uid(string $principalUri): ?string {
		return str_starts_with($principalUri, 'principals/users/') ? substr($principalUri, strlen('principals/users/')) : null;
	}
}
