<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Stakeholder;
use OCA\GestionProjets\Db\StakeholderMapper;
use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Contacts\IManager as IContactsManager;
use OCP\IURLGenerator;

/**
 * Intégration Contacts : recherche dans les carnets d'adresses de l'utilisateur et parties prenantes du projet.
 */
class ContactService {
	public const ROLES = ['client', 'supplier', 'partner', 'sponsor', 'user', 'other'];

	public function __construct(
		private IContactsManager $contacts,
		private StakeholderMapper $mapper,
		private PermissionService $permissions,
		private EventService $events,
		private IURLGenerator $urlGenerator,
		private ITimeFactory $time,
	) {
	}

	private static function first(mixed $value): string {
		if (is_array($value)) {
			$value = reset($value);
			if (is_array($value)) {
				$value = $value['value'] ?? reset($value);
			}
		}
		return trim((string)$value);
	}

	/**
	 * Recherche des contacts (carnets d'adresses de l'utilisateur, hors comptes du système).
	 */
	public function search(string $term): array {
		if (mb_strlen(trim($term)) < 2 || !$this->contacts->isEnabled()) {
			return [];
		}
		$books = [];
		foreach ($this->contacts->getUserAddressBooks() as $book) {
			$books[$book->getKey()] = $book->getUri();
		}
		$out = [];
		foreach ($this->contacts->search(trim($term), ['FN', 'EMAIL', 'ORG'], ['limit' => 20]) as $c) {
			if (!empty($c['isLocalSystemBook'])) {
				continue; // les comptes Nextcloud s'ajoutent comme membres de l'équipe
			}
			$name = self::first($c['FN'] ?? '');
			if ($name === '') {
				continue;
			}
			$out[] = [
				'contactUid' => self::first($c['UID'] ?? ''),
				'addressBook' => $books[$c['addressbook-key'] ?? ''] ?? null,
				'name' => $name,
				'email' => self::first($c['EMAIL'] ?? ''),
				'phone' => self::first($c['TEL'] ?? ''),
				'organization' => self::first($c['ORG'] ?? ''),
			];
		}
		return $out;
	}

	public function serialize(Stakeholder $s): array {
		$data = $s->jsonSerialize();
		$data['contactUrl'] = $s->getContactUid() && $s->getAddressBook()
			? $this->urlGenerator->getAbsoluteURL('/index.php/apps/contacts/direct/contact/' . rawurlencode($s->getContactUid() . '~' . $s->getAddressBook()))
			: null;
		return $data;
	}

	public function list(int $projectId, string $userId): array {
		$this->permissions->requireRole($projectId, $userId);
		return array_map(fn (Stakeholder $s) => $this->serialize($s), $this->mapper->findBy('project_id', $projectId, 'name'));
	}

	/**
	 * @return Stakeholder[]
	 */
	public function forProject(int $projectId): array {
		return $this->mapper->findBy('project_id', $projectId, 'name');
	}

	public function add(int $projectId, string $userId, array $input): array {
		$project = $this->permissions->requireRole($projectId, $userId, PermissionService::ROLE_MANAGER);
		$s = new Stakeholder();
		$s->setProjectId($projectId);
		$s->setCreatedAt($this->time->getTime());
		$s->setRole('other');
		$this->apply($s, $input);
		if (!$s->getName()) {
			throw new ValidationException('Le nom est obligatoire');
		}
		$s = $this->mapper->insert($s);
		$this->events->log($project, null, $userId, 'stakeholder_added', ['name' => $s->getName(), 'organization' => $s->getOrganization()], false);
		return $this->serialize($s);
	}

	public function update(int $id, string $userId, array $input): array {
		$s = $this->get($id);
		$this->permissions->requireRole((int)$s->getProjectId(), $userId, PermissionService::ROLE_MANAGER);
		$this->apply($s, $input);
		return $this->serialize($this->mapper->update($s));
	}

	public function delete(int $id, string $userId): void {
		$s = $this->get($id);
		$this->permissions->requireRole((int)$s->getProjectId(), $userId, PermissionService::ROLE_MANAGER);
		$this->mapper->delete($s);
	}

	private function get(int $id): Stakeholder {
		try {
			return $this->mapper->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Partie prenante introuvable');
		}
	}

	private function apply(Stakeholder $s, array $input): void {
		foreach (['contactUid' => 255, 'addressBook' => 255, 'name' => 255, 'phone' => 64, 'organization' => 255, 'notes' => 1000] as $field => $max) {
			if (array_key_exists($field, $input)) {
				$v = $input[$field] === null ? null : mb_substr(trim((string)$input[$field]), 0, $max);
				$s->{'set' . ucfirst($field)}($v === '' ? null : $v);
			}
		}
		if (array_key_exists('email', $input)) {
			$email = trim((string)$input['email']);
			if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
				throw new ValidationException('Adresse e-mail invalide');
			}
			$s->setEmail($email !== '' ? $email : null);
		}
		if (isset($input['role']) && in_array($input['role'], self::ROLES, true)) {
			$s->setRole($input['role']);
		}
	}
}
