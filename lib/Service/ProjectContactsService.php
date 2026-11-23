<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Db\ProjectMapper;
use OCA\GestionProjets\Db\StakeholderMapper;
use OCP\Accounts\IAccountManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Sabre\VObject\Component\VCard;

/**
 * Fiches du carnet d'adresses d'un projet : les parties prenantes et, si l'administrateur le choisit, les
 * personnes de l'équipe (groupes développés). Pour les comptes Nextcloud, seules les informations de profil non privées sont reprises.
 */
class ProjectContactsService {
	private const PROJECT_ROLES = ['manager' => 'gestionnaire', 'member' => 'membre', 'viewer' => 'lecteur'];
	private const STAKEHOLDER_ROLES = ['client' => 'Client', 'supplier' => 'Fournisseur', 'partner' => 'Partenaire',
		'sponsor' => 'Commanditaire', 'user' => 'Utilisateur', 'other' => 'Partie prenante'];

	public function __construct(
		private ProjectMapper $projectMapper,
		private MemberMapper $memberMapper,
		private StakeholderMapper $stakeholderMapper,
		private PermissionService $permissions,
		private PrincipalService $principals,
		private SettingsService $settings,
		private IUserManager $userManager,
		private IAccountManager $accountManager,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function isEnabled(): bool {
		return (bool)$this->settings->get('contacts_addressbook');
	}

	/**
	 * @return Project[] projets non archivés de l'utilisateur
	 */
	public function getProjects(string $uid): array {
		return array_values(array_filter(
			$this->projectMapper->findByIds($this->permissions->accessibleProjectIds($uid)),
			static fn (Project $p) => !$p->getArchived(),
		));
	}

	/**
	 * @return array<string, string> vCard par nom de fichier
	 */
	public function cards(Project $project): array {
		$pid = (int)$project->getId();
		$link = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $pid]);
		$cards = [];

		// Équipe (facultatif : les comptes figurent déjà dans le carnet « Comptes ») : rôle le plus élevé de chacun
		$roles = [];
		foreach ($this->settings->get('contacts_addressbook_team') ? $this->memberMapper->findByProject($pid) : [] as $m) {
			foreach ($this->principals->expandMembers([$m]) as $uid) {
				$role = (string)$m->getRole();
				if (!isset($roles[$uid]) || PermissionService::RANK[$role] > PermissionService::RANK[$roles[$uid]]) {
					$roles[$uid] = $role;
				}
			}
		}
		foreach ($roles as $uid => $role) {
			$user = $this->userManager->get((string)$uid);
			if ($user === null) {
				continue;
			}
			$card = $this->card('gestionprojets-' . $pid . '-u-' . $uid, $user->getDisplayName());
			if ($user->getEMailAddress()) {
				$card->add('EMAIL', $user->getEMailAddress(), ['TYPE' => 'WORK']);
			}
			foreach ($this->publicProfile($user) as $prop => $value) {
				match ($prop) {
					IAccountManager::PROPERTY_PHONE => $card->add('TEL', $value, ['TYPE' => 'WORK']),
					IAccountManager::PROPERTY_ORGANISATION => $card->add('ORG', $value),
					IAccountManager::PROPERTY_ROLE => $card->add('TITLE', $value),
					default => null,
				};
			}
			$card->add('CATEGORIES', ['Équipe', (string)$project->getName()]);
			$card->add('NOTE', 'Équipe du projet « ' . $project->getName() . ' » (' . (self::PROJECT_ROLES[$role] ?? $role) . ')');
			$card->add('URL', $link);
			$cards['u-' . $uid . '.vcf'] = $card->serialize();
		}

		// Parties prenantes
		foreach ($this->stakeholderMapper->findBy('project_id', $pid, 'name') as $s) {
			$card = $this->card('gestionprojets-' . $pid . '-s-' . $s->getId(), (string)$s->getName());
			if ($s->getEmail()) {
				$card->add('EMAIL', $s->getEmail(), ['TYPE' => 'WORK']);
			}
			if ($s->getPhone()) {
				$card->add('TEL', $s->getPhone(), ['TYPE' => 'WORK']);
			}
			if ($s->getOrganization()) {
				$card->add('ORG', $s->getOrganization());
			}
			$label = self::STAKEHOLDER_ROLES[(string)$s->getRole()] ?? 'Partie prenante';
			$card->add('TITLE', $label);
			$card->add('CATEGORIES', ['Partie prenante', (string)$project->getName()]);
			$card->add('NOTE', $label . ' du projet « ' . $project->getName() . ' »' . ($s->getNotes() ? "\n" . $s->getNotes() : ''));
			$card->add('URL', $link);
			$cards['s-' . $s->getId() . '.vcf'] = $card->serialize();
		}
		return $cards;
	}

	private function card(string $uid, string $name): VCard {
		$card = new VCard(['VERSION' => '3.0', 'UID' => $uid, 'FN' => $name, 'PRODID' => '-//Nextcloud//Gestion de projets//FR']);
		$parts = preg_split('/\s+/', trim($name), 2) ?: [$name];
		$card->add('N', count($parts) === 2 ? [$parts[1], $parts[0], '', '', ''] : [$name, '', '', '', '']);
		return $card;
	}

	/**
	 * Téléphone, organisation et fonction du profil, s'ils ne sont pas privés.
	 *
	 * @return array<string, string>
	 */
	private function publicProfile(\OCP\IUser $user): array {
		$out = [];
		try {
			$account = $this->accountManager->getAccount($user);
			foreach ([IAccountManager::PROPERTY_PHONE, IAccountManager::PROPERTY_ORGANISATION, IAccountManager::PROPERTY_ROLE] as $prop) {
				$p = $account->getProperty($prop);
				if ($p->getValue() !== '' && $p->getScope() !== IAccountManager::SCOPE_PRIVATE) {
					$out[$prop] = $p->getValue();
				}
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Profil illisible : ' . $e->getMessage());
		}
		return $out;
	}
}
