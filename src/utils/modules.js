/**
 * Modules (onglets) d'un projet qu'on peut afficher ou masquer pour simplifier la barre de menu.
 * La synthèse et la liste des tâches restent toujours visibles.
 */
import { translate as t } from '@nextcloud/l10n'

export const MODULES = [
	{ id: 'kanban', label: t('gestionprojets', 'Kanban'), hint: t('gestionprojets', 'Tableau par statut') },
	{ id: 'gantt', label: t('gestionprojets', 'Gantt'), hint: t('gestionprojets', 'Planning, dépendances, chemin critique') },
	{ id: 'calendar', label: t('gestionprojets', 'Calendrier'), hint: t('gestionprojets', 'Échéances et réunions par mois') },
	{ id: 'meeting', label: t('gestionprojets', 'Réunion'), hint: t('gestionprojets', 'Revue d\'équipe et compte rendu') },
	{ id: 'risks', label: t('gestionprojets', 'Risques'), hint: t('gestionprojets', 'Registre des risques') },
	{ id: 'equipment', label: t('gestionprojets', 'Équipements'), hint: t('gestionprojets', 'Matériel, QR codes, maintenance') },
	{ id: 'files', label: t('gestionprojets', 'Fichiers'), hint: t('gestionprojets', 'Pièces jointes du projet') },
	{ id: 'notes', label: t('gestionprojets', 'Notes'), hint: t('gestionprojets', 'Notes du projet') },
	{ id: 'links', label: t('gestionprojets', 'Liens et accès'), hint: t('gestionprojets', 'Signets et mots de passe') },
	{ id: 'activity', label: t('gestionprojets', 'Historique'), hint: t('gestionprojets', 'Journal des modifications') },
	{ id: 'time', label: t('gestionprojets', 'Temps'), hint: t('gestionprojets', 'Temps passé par tâche et par personne') },
	{ id: 'finance', label: t('gestionprojets', 'Finances'), hint: t('gestionprojets', 'Budget, coûts, prévision') },
	{ id: 'portal', label: t('gestionprojets', 'Portail client'), hint: t('gestionprojets', 'Espace du client : suivi, validations, messages') },
	{ id: 'sla', label: t('gestionprojets', 'Délais (SLA)'), hint: t('gestionprojets', 'Contrats de maintenance, délais garantis') },
	{ id: 'workload', label: t('gestionprojets', 'Charge'), hint: t('gestionprojets', 'Plan de charge de l\'équipe') },
	{ id: 'members', label: t('gestionprojets', 'Équipe'), hint: t('gestionprojets', 'Membres et rôles') },
	{ id: 'automations', label: t('gestionprojets', 'Automatisations'), hint: t('gestionprojets', 'Règles « quand… alors… »') },
]

/** Présélection « Essentiel » : tâches, Kanban, fichiers, équipe et historique */
export const ESSENTIAL = ['kanban', 'files', 'members', 'activity']

export const essentialHidden = () => MODULES.map((m) => m.id).filter((id) => !ESSENTIAL.includes(id))

export const isHidden = (project, id) => (project?.hiddenModules || []).includes(id)
