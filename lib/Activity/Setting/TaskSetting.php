<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Activity\Setting;

use OCP\Activity\ActivitySettings;
use OCP\IL10N;

class TaskSetting extends ActivitySettings {
	public function __construct(
		protected IL10N $l,
	) {
	}

	public function getIdentifier(): string {
		return 'gestionprojets_task';
	}

	public function getName(): string {
		return $this->l->t('Une <strong>tâche</strong> a été modifiée (création, statut, commentaire, pièce jointe)');
	}

	public function getGroupIdentifier(): string {
		return 'gestionprojets';
	}

	public function getGroupName(): string {
		return $this->l->t('Gestion de projets');
	}

	public function getPriority(): int {
		return 61;
	}

	public function canChangeMail(): bool {
		return true;
	}

	public function isDefaultEnabledMail(): bool {
		return false;
	}
}
