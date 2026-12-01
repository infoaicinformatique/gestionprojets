<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Paramètres d'administration de l'application.
 */
class SettingsService {
	public const DEFAULTS = [
		'creator_groups' => [],
		'folder_root' => 'Projets',
		'create_folder' => true,
		'share_folder' => true,
		'enable_talk' => true,
		'currency' => 'EUR',
		'hours_per_day' => 7.0,
		'working_days' => [1, 2, 3, 4, 5],
		'reminder_days' => 1,
		// Récapitulatif hebdomadaire personnel (e-mail ou notification, jour choisi par chacun)
		'weekly_digest' => true,
		'weekly_digest_hour' => 7,
		// Météo des projets : synthèse envoyée chaque semaine (jour 1 = lundi … 7 = dimanche) aux destinataires
		// (« user:uid », « group:gid » ou adresses e-mail), rappel la veille aux responsables sans météo
		'weather_report' => false,
		'weather_report_day' => 5,
		'weather_report_hour' => 16,
		'weather_report_recipients' => [],
		// Feuilles de temps : groupes qui valident (vide : administrateurs seulement), relance le lundi des semaines non soumises
		'timesheet_approvers' => [],
		'timesheet_reminders' => true,
		// Suivi financier : seuils d'alerte de consommation du budget (en %)
		'budget_alert_thresholds' => [80, 100],
		// Stock de pièces : groupes qui gèrent le stock (vide : ceux qui peuvent créer des projets)
		'stock_managers' => [],
		'inbox_enabled' => false,
		'inbox_host' => '',
		'inbox_port' => 993,
		'inbox_security' => 'ssl',
		'inbox_user' => '',
		'inbox_folder' => 'INBOX',
		'inbox_address' => '',
		'inbox_ack' => true,
		'inbox_status_mail' => true,
		'inbox_default_project' => 0,
		'calendar_integration' => true,
		'deck_integration' => true,
		'deck_two_way' => true,
		'tasks_my_list' => true,
		'tasks_integration' => true,
		'notes_integration' => true,
		'notes_checkbox_sync' => true,
		'collectives_status_page' => true,
		'photos_integration' => true,
		'photos_auto_album' => true,
		'files_auto_attach' => true,
		'text_integration' => true,
		'cospend_integration' => true,
		'bookmarks_integration' => true,
		'maps_integration' => true,
		'contacts_addressbook' => true,
		'contacts_addressbook_team' => false,
		'meetings_integration' => true,
		'whiteboard_integration' => true,
		'news_integration' => true,
		'analytics_integration' => true,
		'recognize_integration' => true,
		'polls_integration' => true,
		'passwords_integration' => true,
		'collectives_integration' => true,
		'forms_integration' => true,
		'forms_followup' => true,
		'tables_two_way' => true,
		'tables_integration' => true,
		'collectives_pages' => ['Cahier des charges', 'Comptes rendus de réunion', 'Décisions', 'Livrables'],
		'talk_bot' => true,
		'talk_digest' => true,
		'matrix_digest' => true,
		'talk_digest_hour' => 8,
		'mail_account_reports' => true,
		'talk_events' => ['task_created', 'form_submission', 'task_status', 'task_assigned', 'comment_added', 'attachment_added',
			'member_added', 'task_overdue', 'project_status', 'risk_critical', 'risk_occurred'],
		// Intégration Element / Matrix
		'matrix_enabled' => false,
		'matrix_homeserver' => '',
		'matrix_user_template' => '@{uid}:example.com',
		'matrix_element_url' => '',
		'matrix_widget' => true,
		'matrix_events' => ['task_created', 'form_submission', 'task_status', 'task_assigned', 'comment_added', 'attachment_added',
			'member_added', 'task_overdue', 'project_status', 'risk_critical', 'risk_occurred'],
		// Intégration Mattermost
		'mattermost_enabled' => false,
		'mattermost_url' => '',
		'mattermost_team' => '',
		'mattermost_digest' => true,
		'mattermost_events' => ['task_created', 'form_submission', 'task_status', 'task_assigned', 'comment_added', 'attachment_added',
			'member_added', 'task_overdue', 'project_status', 'risk_critical', 'risk_occurred'],
		// Intégration Rocket.Chat
		'rocketchat_enabled' => false,
		'rocketchat_url' => '',
		'rocketchat_user_id' => '',
		'rocketchat_digest' => true,
		'rocketchat_events' => ['task_created', 'form_submission', 'task_status', 'task_assigned', 'comment_added', 'attachment_added',
			'member_added', 'task_overdue', 'project_status', 'risk_critical', 'risk_occurred'],
	];

	/** Secrets stockés à part (valeurs sensibles), jamais renvoyés au navigateur */
	private const SECRETS = ['inbox_password', 'matrix_token', 'mattermost_token', 'mattermost_command_token', 'rocketchat_token', 'rocketchat_webhook_token'];

	public function __construct(
		private IAppConfig $appConfig,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
	) {
	}

	public function getAll(): array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, 'settings', '');
		$data = $raw !== '' ? json_decode($raw, true) : [];
		if (!is_array($data)) {
			$data = [];
		}
		return array_merge(self::DEFAULTS, array_intersect_key($data, self::DEFAULTS));
	}

	public function get(string $key): mixed {
		return $this->getAll()[$key] ?? null;
	}

	public function update(array $values): array {
		$current = $this->getAll();
		foreach (self::DEFAULTS as $key => $default) {
			if (!array_key_exists($key, $values)) {
				continue;
			}
			$v = $values[$key];
			$current[$key] = match (true) {
				is_bool($default) => (bool)$v,
				is_float($default) => max(0.5, min(24.0, (float)$v)),
				is_int($default) => max(0, (int)$v),
				is_array($default) => array_values(array_filter((array)$v, static fn ($x) => $x !== '' && $x !== null)),
				default => trim((string)$v) !== '' || str_starts_with($key, 'matrix_') || str_starts_with($key, 'mattermost_') || str_starts_with($key, 'rocketchat_') || str_starts_with($key, 'inbox_') ? trim((string)$v) : $default,
			};
		}
		$current['working_days'] = array_values(array_unique(array_map('intval', array_filter(
			$current['working_days'], static fn ($d) => (int)$d >= 0 && (int)$d <= 6
		))));
		$current['folder_root'] = trim(str_replace(['..', '\\'], '', (string)$current['folder_root']), '/') ?: 'Projets';
		$current['matrix_homeserver'] = rtrim((string)$current['matrix_homeserver'], '/');
		$current['mattermost_url'] = rtrim((string)$current['mattermost_url'], '/');
		$current['rocketchat_url'] = rtrim((string)$current['rocketchat_url'], '/');
		$current['inbox_security'] = in_array($current['inbox_security'], ['ssl', 'starttls', 'none'], true) ? $current['inbox_security'] : 'ssl';
		$current['inbox_port'] = min(65535, max(1, (int)$current['inbox_port']));
		$current['inbox_folder'] = (string)$current['inbox_folder'] !== '' ? (string)$current['inbox_folder'] : 'INBOX';
		foreach (self::SECRETS as $secret) {
			if (array_key_exists($secret, $values) && is_string($values[$secret]) && trim($values[$secret]) !== '') {
				// Stocké à part, marqué sensible, et jamais renvoyé au navigateur
				$this->appConfig->setValueString(Application::APP_ID, $secret, trim($values[$secret]), false, true);
			}
			if (!empty($values[$secret . '_clear'])) {
				$this->appConfig->deleteKey(Application::APP_ID, $secret);
			}
		}
		$this->appConfig->setValueString(Application::APP_ID, 'settings', json_encode($current));
		return $this->getPublic();
	}

	/**
	 * Paramètres renvoyés à l'interface d'administration (sans les jetons, seulement s'ils sont enregistrés).
	 */
	public function getPublic(): array {
		$set = [];
		foreach (self::SECRETS as $secret) {
			$set[$secret . '_set'] = $this->getSecret($secret) !== '';
		}
		return $this->getAll() + $set;
	}

	public function getSecret(string $key): string {
		return in_array($key, self::SECRETS, true) ? $this->appConfig->getValueString(Application::APP_ID, $key, '') : '';
	}

	public function getMatrixToken(): string {
		return $this->getSecret('matrix_token');
	}

	public function canCreateProjects(string $userId): bool {
		$groups = $this->get('creator_groups');
		if (!is_array($groups) || $groups === [] || $this->groupManager->isAdmin($userId)) {
			return true;
		}
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return false;
		}
		$userGroups = $this->groupManager->getUserGroupIds($user);
		return array_intersect($groups, $userGroups) !== [];
	}

	/** Valide les feuilles de temps : administrateurs et membres des groupes choisis */
	public function canApproveTimesheets(string $userId): bool {
		if ($this->groupManager->isAdmin($userId)) {
			return true;
		}
		$groups = $this->get('timesheet_approvers');
		$user = $this->userManager->get($userId);
		if (!is_array($groups) || $groups === [] || $user === null) {
			return false;
		}
		return array_intersect($groups, $this->groupManager->getUserGroupIds($user)) !== [];
	}

	/** @return string[] */
	public function timesheetApprovers(): array {
		$uids = [];
		foreach ($this->groupManager->get('admin')?->getUsers() ?? [] as $u) {
			$uids[] = $u->getUID();
		}
		$groups = $this->get('timesheet_approvers');
		foreach (is_array($groups) ? $groups : [] as $gid) {
			foreach ($this->groupManager->get((string)$gid)?->getUsers() ?? [] as $u) {
				$uids[] = $u->getUID();
			}
		}
		return array_values(array_unique($uids));
	}
}
