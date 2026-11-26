import { translate as t } from '@nextcloud/l10n'

export const TASK_STATUSES = [
	{ id: 'todo', label: t('gestionprojets', 'À faire'), color: '#8a8a8a' },
	{ id: 'in_progress', label: t('gestionprojets', 'En cours'), color: '#0082c9' },
	{ id: 'review', label: t('gestionprojets', 'En revue'), color: '#9b59b6' },
	{ id: 'blocked', label: t('gestionprojets', 'Bloquée'), color: '#e9322d' },
	{ id: 'done', label: t('gestionprojets', 'Terminée'), color: '#46ba61' },
	{ id: 'cancelled', label: t('gestionprojets', 'Annulée'), color: '#b0b0b0' },
]

export const PROJECT_STATUSES = [
	{ id: 'planned', label: t('gestionprojets', 'Planifié'), color: '#8a8a8a' },
	{ id: 'active', label: t('gestionprojets', 'Actif'), color: '#0082c9' },
	{ id: 'on_hold', label: t('gestionprojets', 'En pause'), color: '#eca700' },
	{ id: 'completed', label: t('gestionprojets', 'Terminé'), color: '#46ba61' },
	{ id: 'cancelled', label: t('gestionprojets', 'Annulé'), color: '#b0b0b0' },
]

export const PRIORITIES = [
	{ id: 0, label: t('gestionprojets', 'Basse'), color: '#8a8a8a' },
	{ id: 1, label: t('gestionprojets', 'Normale'), color: '#0082c9' },
	{ id: 2, label: t('gestionprojets', 'Haute'), color: '#eca700' },
	{ id: 3, label: t('gestionprojets', 'Critique'), color: '#e9322d' },
]

export const TASK_TYPES = [
	{ id: 'task', label: t('gestionprojets', 'Tâche') },
	{ id: 'phase', label: t('gestionprojets', 'Phase') },
	{ id: 'milestone', label: t('gestionprojets', 'Jalon') },
]

export const DEPENDENCY_TYPES = [
	{ id: 'FS', label: t('gestionprojets', 'Fin → Début (FD)') },
	{ id: 'SS', label: t('gestionprojets', 'Début → Début (DD)') },
	{ id: 'FF', label: t('gestionprojets', 'Fin → Fin (FF)') },
	{ id: 'SF', label: t('gestionprojets', 'Début → Fin (DF)') },
]

export const ROLES = [
	{ id: 'manager', label: t('gestionprojets', 'Gestionnaire') },
	{ id: 'member', label: t('gestionprojets', 'Membre') },
	{ id: 'viewer', label: t('gestionprojets', 'Lecteur') },
]

export const RESOURCE_TYPES = [
	{ id: 'user', label: t('gestionprojets', 'Personne (Nextcloud)') },
	{ id: 'material', label: t('gestionprojets', 'Matériel / équipement') },
	{ id: 'external', label: t('gestionprojets', 'Prestataire externe') },
]

export const COLORS = ['#0082c9', '#46ba61', '#eca700', '#e9322d', '#9b59b6', '#1abc9c', '#e67e22', '#34495e', '#d81b60', '#795548']

export const byId = (list, id) => list.find((x) => x.id === id) || null
export const statusOf = (id) => byId(TASK_STATUSES, id) || TASK_STATUSES[0]
export const projectStatusOf = (id) => byId(PROJECT_STATUSES, id) || PROJECT_STATUSES[0]
export const priorityOf = (id) => byId(PRIORITIES, id) || PRIORITIES[1]
