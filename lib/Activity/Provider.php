<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Activity;

use OCA\GestionProjets\AppInfo\Application;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\Activity\IProvider;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/**
 * Mise en forme des événements dans le flux d'activité Nextcloud.
 */
class Provider implements IProvider {
	private const STATUS = [
		'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue',
		'blocked' => 'Bloquée', 'done' => 'Terminée', 'cancelled' => 'Annulée',
		'planned' => 'Planifié', 'active' => 'Actif', 'on_hold' => 'En pause', 'completed' => 'Terminé',
	];

	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private IManager $activityManager,
	) {
	}

	public function parse($language, IEvent $event, ?IEvent $previousEvent = null): IEvent {
		if ($event->getApp() !== Application::APP_ID) {
			throw new UnknownActivityException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $language);
		$p = $event->getSubjectParameters();
		$author = $event->getAuthor();
		$isSelf = $author === $this->activityManager->getCurrentUserId();

		$params = [
			'user' => [
				'type' => 'user',
				'id' => $author,
				'name' => $this->userManager->getDisplayName($author) ?? $author,
			],
			'project' => [
				'type' => 'highlight',
				'id' => (string)($p['projectId'] ?? ''),
				'name' => (string)($p['projectName'] ?? ''),
				'link' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $p['projectId'] ?? 0]),
			],
		];
		if (!empty($p['taskId'])) {
			$params['task'] = [
				'type' => 'highlight',
				'id' => (string)$p['taskId'],
				'name' => (string)($p['taskTitle'] ?? ''),
				'link' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $p['projectId'] ?? 0, 'taskId' => $p['taskId']]),
			];
		} elseif (!empty($p['taskTitle'])) {
			$params['task'] = ['type' => 'highlight', 'id' => '0', 'name' => (string)$p['taskTitle']];
		}

		$you = $isSelf ? 'Vous avez' : '{user} a';
		$subject = match ($event->getSubject()) {
			'project_created' => $l->t($you . ' créé le projet {project}'),
			'project_updated' => $l->t($you . ' modifié le projet {project}'),
			'project_status' => $l->t($you . ' passé le projet {project} au statut « %s »', [self::STATUS[$p['status'] ?? ''] ?? ($p['status'] ?? '')]),
			'project_archived' => $l->t($you . ' archivé le projet {project}'),
			'project_restored' => $l->t($you . ' désarchivé le projet {project}'),
			'member_added' => $l->t($you . ' ajouté %s au projet {project}', [(string)($p['memberName'] ?? '')]),
			'member_removed' => $l->t($you . ' retiré %s du projet {project}', [(string)($p['memberName'] ?? '')]),
			'member_role' => $l->t($you . ' modifié le rôle de %s dans {project}', [(string)($p['memberName'] ?? '')]),
			'owner_changed' => $l->t($you . ' transféré le projet {project} à %s', [(string)($p['ownerName'] ?? '')]),
			'matrix_linked' => $l->t($you . ' associé un salon Element au projet {project}'),
			'mattermost_linked' => $l->t($you . ' associé un canal Mattermost au projet {project}'),
			'approval_requested' => $l->t($you . ' soumis la tâche {task} à validation ({project})'),
			'task_approved' => $l->t($you . ' approuvé la tâche {task} ({project})'),
			'task_rejected' => $l->t($you . ' refusé la tâche {task} ({project})'),
			'risk_created' => $l->t($you . ' identifié un risque dans le projet {project}'),
			'risk_status' => $l->t($you . ' changé le statut d\'un risque du projet {project}'),
			'risk_occurred' => $l->t($you . ' signalé qu\'un risque est survenu dans le projet {project}'),
			'baseline_created' => $l->t($you . ' figé le planning de référence du projet {project}'),
			'rocketchat_linked' => $l->t($you . ' associé un salon Rocket.Chat au projet {project}'),
			'tasks_imported' => $l->t($you . ' importé %s tâche(s) depuis %s dans {project}', [(string)($p['count'] ?? ''), ($p['source'] ?? '') === 'notes' ? 'une note' : 'Deck']),
			'deck_synced' => $l->t($you . ' synchronisé le projet {project} avec Deck'),
			'collective_linked' => $l->t($you . ' associé un espace Collectives au projet {project}'),
			'form_linked' => $l->t($you . ' associé un formulaire de demandes au projet {project}'),
			'form_submission' => $l->t('{user} a soumis la demande {task} via le formulaire du projet {project}'),
			'report_sent' => $l->t($you . ' envoyé un rapport d\'avancement du projet {project} par e-mail'),
			'report_signed' => $l->t($you . ' fait signer le rapport d\'intervention %s pour la tâche {task} ({project})', [(string)($p['number'] ?? '')]),
			'credential_added' => $l->t($you . ' ajouté l\'accès « %s » au projet {project}', [(string)($p['label'] ?? '')]),
			'map_created' => $l->t($you . ' créé la carte du projet {project}'),
			'bookmarks_linked' => $l->t($you . ' créé le dossier de signets du projet {project}'),
			'stakeholder_added' => $l->t($you . ' ajouté la partie prenante %s au projet {project}', [(string)($p['name'] ?? '')]),
			'talk_created' => $l->t($you . ' créé une conversation Talk pour {project}'),
			'task_created' => $l->t($you . ' créé la tâche {task} dans {project}'),
			'task_updated' => $l->t($you . ' modifié la tâche {task} dans {project}'),
			'task_rescheduled' => $l->t($you . ' replanifié la tâche {task} dans {project}'),
			'task_status' => $l->t($you . ' passé la tâche {task} à « %s » dans {project}', [self::STATUS[$p['to'] ?? ''] ?? ($p['to'] ?? '')]),
			'task_deleted' => $l->t($you . ' supprimé la tâche {task} de {project}'),
			'task_assigned' => $l->t($you . ' affecté %s à la tâche {task}', [(string)($p['resourceName'] ?? '')]),
			'comment_added' => $l->t($you . ' commenté la tâche {task} dans {project}'),
			// Fichier déposé dans le dossier du projet (sans tâche) ou joint à une tâche
			'attachment_added' => isset($params['task'])
				? $l->t($you . ' joint « %s » à {task}', [(string)($p['fileName'] ?? '')])
				: $l->t($you . ' joint « %s » au projet {project}', [(string)($p['fileName'] ?? '')]),
			'attachment_removed' => $l->t($you . ' retiré la pièce jointe « %s »', [(string)($p['fileName'] ?? '')]),
			'time_logged' => $l->t($you . ' saisi %s h sur la tâche {task}', [(string)($p['hours'] ?? '')]),
			'checklist_done' => $l->t($you . ' coché « %s » dans {task}', [(string)($p['item'] ?? '')]),
			default => throw new UnknownActivityException(),
		};
		// Un paramètre sans valeur (tâche supprimée…) ou des accolades venues d'un nom de fichier rendraient
		// l'événement invalide : il disparaîtrait du flux d'activité
		$subject = (string)preg_replace_callback('/\{(\w+)\}/', static fn ($m) => isset($params[$m[1]]) ? $m[0] : '(' . $m[1] . ')', $subject);
		if (!str_contains($subject, '{task}')) {
			unset($params['task']);
		}
		if (!str_contains($subject, '{project}')) {
			unset($params['project']);
		}
		if (!str_contains($subject, '{user}')) {
			unset($params['user']);
		}
		$event->setRichSubject($subject, $params);
		$parsed = $subject;
		foreach ($params as $key => $param) {
			$parsed = str_replace('{' . $key . '}', $param['name'], $parsed);
		}
		$event->setParsedSubject($parsed);
		if ($event->getSubject() === 'comment_added' && !empty($p['excerpt'])) {
			$event->setParsedMessage((string)$p['excerpt']);
		}
		$event->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $event;
	}
}
