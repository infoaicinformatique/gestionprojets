<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Notification;

use OCA\GestionProjets\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

class Notifier implements INotifier {
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Gestion de projets');
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$p = $notification->getSubjectParameters();
		$actor = (string)($p['actor'] ?? '');
		$projectId = (int)($p['projectId'] ?? 0);
		$taskId = (int)($p['taskId'] ?? 0);

		$params = [
			'project' => [
				'type' => 'highlight',
				'id' => (string)$projectId,
				'name' => (string)($p['projectName'] ?? ''),
				'link' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.project', ['id' => $projectId]),
			],
		];
		if ($actor !== '') {
			$params['user'] = ['type' => 'user', 'id' => $actor, 'name' => $this->userManager->getDisplayName($actor) ?? $actor];
		}
		if ($taskId) {
			$params['task'] = [
				'type' => 'highlight',
				'id' => (string)$taskId,
				'name' => (string)($p['taskTitle'] ?? ''),
				'link' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.task', ['id' => $projectId, 'taskId' => $taskId]),
			];
		}
		$endDate = !empty($p['endDate']) ? date('d/m/Y', strtotime((string)$p['endDate'])) : '';

		switch ($notification->getSubject()) {
			case 'weekly_digest':
				$parts = [$l->n('%n tâche à terminer cette semaine', '%n tâches à terminer cette semaine', (int)($p['week'] ?? 0))];
				if (!empty($p['overdue'])) {
					$parts[] = $l->n('%n tâche en retard', '%n tâches en retard', (int)$p['overdue']);
				}
				if (!empty($p['approvals'])) {
					$parts[] = $l->n('%n tâche à valider', '%n tâches à valider', (int)$p['approvals']);
				}
				if (!empty($p['milestones'])) {
					$parts[] = $l->n('%n jalon dans les 14 jours', '%n jalons dans les 14 jours', (int)$p['milestones']);
				}
				$subject = $l->t('Votre semaine de projets');
				$notification->setRichSubject($subject, [])
					->setParsedSubject($subject)
					->setParsedMessage(implode(' · ', $parts))
					->setLink($this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.section', ['section' => 'my-tasks']))
					->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
				return $notification;
			case 'timesheet_submitted':
			case 'timesheet_approved':
			case 'timesheet_rejected':
			case 'timesheet_reminder':
				$week = (string)($p['week'] ?? '');
				$weekLabel = preg_match('/^(\d{4})-W(\d{2})$/', $week, $wm) ? $l->t('semaine %1$s (%2$s)', [ltrim($wm[2], '0'), $wm[1]]) : $week;
				$who = $this->userManager->getDisplayName((string)($p['userId'] ?? '')) ?? (string)($p['userId'] ?? '');
				$by = $this->userManager->getDisplayName((string)($p['actor'] ?? '')) ?? (string)($p['actor'] ?? '');
				$hours = str_replace('.', ',', (string)round((float)($p['hours'] ?? 0), 2));
				$subject = match ($notification->getSubject()) {
					'timesheet_submitted' => $l->t('%1$s a soumis sa feuille de temps de la %2$s (%3$s h)', [$who, $weekLabel, $hours]),
					'timesheet_approved' => $l->t('%1$s a validé votre feuille de temps de la %2$s', [$by, $weekLabel]),
					'timesheet_rejected' => $l->t('%1$s vous demande de corriger votre feuille de temps de la %2$s', [$by, $weekLabel]),
					default => $l->t('Pensez à soumettre votre feuille de temps de la %s', [$weekLabel]),
				};
				$notification->setParsedSubject($subject)
					->setLink($this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.section', ['section' => 'timesheets']) . ($notification->getSubject() === 'timesheet_submitted' ? '#approvals' : '#week=' . $week))
					->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath('core', 'actions/history.svg')));
				if (!empty($p['comment']) && $notification->getSubject() !== 'timesheet_reminder') {
					$notification->setParsedMessage((string)$p['comment']);
				}
				return $notification;
			case 'stock_low':
				$unit = (string)($p['unit'] ?? '');
				$fmt = static fn ($v) => str_replace('.', ',', (string)round((float)$v, 2)) . ($unit !== '' ? ' ' . $unit : '');
				$subject = $l->t('Stock bas : %1$s (%2$s restant, seuil %3$s)', [
					(string)($p['name'] ?? '') . (!empty($p['reference']) ? ' [' . $p['reference'] . ']' : ''), $fmt($p['quantity'] ?? 0), $fmt($p['min'] ?? 0)]);
				$notification->setParsedSubject($subject)
					->setLink($this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.section', ['section' => 'stock']))
					->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
				return $notification;
			case 'budget_alert':
				$cur = (string)($p['currency'] ?? 'EUR') === 'EUR' ? '€' : (string)($p['currency'] ?? '');
				$money = static fn ($v) => number_format((float)$v, 0, ',', ' ') . ' ' . $cur;
				if (!empty($p['threshold'])) {
					$subject = $l->t('Budget du projet {project} consommé à %1$s %% (seuil de %2$s %%)', [(string)round((float)($p['consumed'] ?? 0)), (string)$p['threshold']]);
				} else {
					$subject = $l->t('Dépassement de budget prévu pour le projet {project}');
				}
				$notification->setParsedMessage($l->t('Coût prévu à terminaison : %1$s pour un budget de %2$s', [$money($p['eac'] ?? 0), $money($p['bac'] ?? 0)]));
				$params['project']['link'] = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $projectId, 'view' => 'finance']);
				unset($params['user']);
				break;
			case 'mail_task':
				$subject = $l->t('Nouvelle demande par e-mail de %1$s : {task} ({project})', [(string)($p['from'] ?? '')]);
				if (!empty($p['attachments'])) {
					$notification->setParsedMessage($l->n('%n pièce jointe', '%n pièces jointes', (int)$p['attachments']));
				}
				unset($params['user']);
				break;
			case 'mail_reply':
				$subject = $l->t('%1$s a répondu par e-mail : {task} ({project})', [(string)($p['from'] ?? '')]);
				if (!empty($p['excerpt'])) {
					$notification->setParsedMessage((string)$p['excerpt']);
				}
				unset($params['user']);
				break;
			case 'portal_message':
				$subject = $l->t('%1$s a écrit sur le portail client du projet {project}', [(string)($p['by'] ?? '')]);
				if (!empty($p['excerpt'])) {
					$notification->setParsedMessage((string)$p['excerpt']);
				}
				$params['project']['link'] = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $projectId, 'view' => 'portal']);
				unset($params['user']);
				break;
			case 'portal_upload':
				$subject = $l->t('%1$s a déposé « %2$s » sur le portail client du projet {project}', [(string)($p['by'] ?? ''), (string)($p['file'] ?? '')]);
				$params['project']['link'] = $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $projectId, 'view' => 'portal']);
				unset($params['user']);
				break;
			case 'portal_decision':
				$subject = ($p['decision'] ?? '') === 'approve'
					? $l->t('%1$s a validé le livrable {task} ({project})', [(string)($p['by'] ?? '')])
					: $l->t('%1$s a refusé le livrable {task} ({project})', [(string)($p['by'] ?? '')]);
				if (!empty($p['comment'])) {
					$notification->setParsedMessage((string)$p['comment']);
				}
				unset($params['user']);
				break;
			case 'sla_warning':
			case 'sla_breach':
				$kind = ($p['kind'] ?? '') === 'response' ? $l->t('prise en charge') : $l->t('résolution');
				$subject = $notification->getSubject() === 'sla_warning'
					? $l->t('Délai de %1$s bientôt atteint pour {task} ({project}) : %2$s', [$kind, (string)($p['due'] ?? '')])
					: $l->t('Délai de %1$s dépassé pour {task} ({project}) (échéance %2$s)', [$kind, (string)($p['due'] ?? '')]);
				if (!empty($p['contract'])) {
					$notification->setParsedMessage($l->t('Contrat : %s', [(string)$p['contract']]));
				}
				unset($params['user']);
				break;
			case 'xdep_shifted':
				$subject = $l->n('La tâche {task} ({project}) est repoussée de %n jour', 'La tâche {task} ({project}) est repoussée de %n jours', (int)($p['days'] ?? 0));
				$notification->setParsedMessage($l->t('Elle attend « %1$s » du projet %2$s, qui a été décalée.', [(string)($p['byTask'] ?? ''), (string)($p['byProject'] ?? '')]));
				break;
			case 'weather_reminder':
				$subject = $l->t('Donnez la météo de la semaine du projet {project}');
				unset($params['user']);
				break;
			case 'rule_notice':
				$subject = $l->t('Automatisation « %s » : {task} ({project})', [(string)($p['ruleName'] ?? '')]);
				unset($params['user']);
				if (!empty($p['message'])) {
					$notification->setParsedMessage((string)$p['message']);
				}
				break;
			case 'task_assigned':
				$subject = $l->t('{user} vous a affecté à la tâche {task} ({project})');
				break;
			case 'comment_added':
				$subject = $l->t('{user} a commenté la tâche {task} ({project})');
				if (!empty($p['excerpt'])) {
					$notification->setParsedMessage((string)$p['excerpt']);
				}
				break;
			case 'member_added':
				$subject = $l->t('{user} vous a ajouté au projet {project}');
				break;
			case 'form_submission':
				$subject = $l->t('Nouvelle demande via le formulaire : {task} ({project})');
				unset($params['user']);
				break;
			case 'task_due':
				$subject = $l->t('La tâche {task} ({project}) arrive à échéance le %s', [$endDate]);
				unset($params['user']);
				break;
			case 'task_overdue':
				$subject = $l->t('La tâche {task} ({project}) est en retard (échéance le %s)', [$endDate]);
				unset($params['user']);
				break;
			case 'request_status':
				$subject = $l->t('Votre demande {task} est %s ({project})', [(string)($p['statusLabel'] ?? '')]);
				if (empty($p['canOpen'])) {
					// La personne n'a pas accès au projet : pas de lien
					$params['task'] = ['type' => 'highlight', 'id' => (string)$taskId, 'name' => (string)($p['taskTitle'] ?? '')];
					$params['project'] = ['type' => 'highlight', 'id' => (string)$projectId, 'name' => (string)($p['projectName'] ?? '')];
				}
				break;
			case 'approval_requested':
				$subject = $l->t('{user} vous demande de valider la tâche {task} ({project})');
				break;
			case 'task_approved':
				$subject = $l->t('{user} a approuvé la tâche {task} ({project})');
				break;
			case 'task_rejected':
				$subject = $l->t('{user} a refusé la tâche {task} ({project})');
				if (!empty($p['comment'])) {
					$notification->setParsedMessage((string)$p['comment']);
				}
				break;
			case 'risk_assigned':
			case 'risk_review':
				$params['risk'] = [
					'type' => 'highlight',
					'id' => (string)($p['riskId'] ?? ''),
					'name' => (string)($p['riskTitle'] ?? ''),
					'link' => $this->urlGenerator->linkToRouteAbsolute('gestionprojets.page.projectView', ['id' => $projectId, 'view' => 'risks']),
				];
				$subject = $notification->getSubject() === 'risk_assigned'
					? $l->t('{user} vous a confié le suivi du risque {risk} ({project})')
					: $l->t('Le risque {risk} ({project}) est à revoir (revue prévue le %s)', [
						!empty($p['reviewDate']) ? date('d/m/Y', strtotime((string)$p['reviewDate'])) : '']);
				if ($notification->getSubject() === 'risk_review') {
					unset($params['user']);
				}
				break;
			default:
				throw new UnknownNotificationException();
		}

		$link = $params['risk']['link'] ?? ($taskId ? ($params['task']['link'] ?? '') : ($params['project']['link'] ?? ''));
		$parsed = $subject;
		foreach ($params as $key => $param) {
			$parsed = str_replace('{' . $key . '}', $param['name'], $parsed);
		}
		$notification->setRichSubject($subject, $params)
			->setParsedSubject($parsed)
			->setLink($link)
			->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}
}
