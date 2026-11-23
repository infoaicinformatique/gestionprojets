export const TASK_STATUSES = [
	{ id: 'todo', label: 'À faire', color: '#8a8a8a' },
	{ id: 'in_progress', label: 'En cours', color: '#0082c9' },
	{ id: 'review', label: 'En revue', color: '#9b59b6' },
	{ id: 'blocked', label: 'Bloquée', color: '#e9322d' },
	{ id: 'done', label: 'Terminée', color: '#46ba61' },
	{ id: 'cancelled', label: 'Annulée', color: '#b0b0b0' },
]

export const PROJECT_STATUSES = [
	{ id: 'planned', label: 'Planifié', color: '#8a8a8a' },
	{ id: 'active', label: 'Actif', color: '#0082c9' },
	{ id: 'on_hold', label: 'En pause', color: '#eca700' },
	{ id: 'completed', label: 'Terminé', color: '#46ba61' },
	{ id: 'cancelled', label: 'Annulé', color: '#b0b0b0' },
]

export const PRIORITIES = [
	{ id: 0, label: 'Basse', color: '#8a8a8a' },
	{ id: 1, label: 'Normale', color: '#0082c9' },
	{ id: 2, label: 'Haute', color: '#eca700' },
	{ id: 3, label: 'Critique', color: '#e9322d' },
]

export const TASK_TYPES = [
	{ id: 'task', label: 'Tâche' },
	{ id: 'phase', label: 'Phase' },
	{ id: 'milestone', label: 'Jalon' },
]

export const DEPENDENCY_TYPES = [
	{ id: 'FS', label: 'Fin → Début (FD)' },
	{ id: 'SS', label: 'Début → Début (DD)' },
	{ id: 'FF', label: 'Fin → Fin (FF)' },
	{ id: 'SF', label: 'Début → Fin (DF)' },
]

export const ROLES = [
	{ id: 'manager', label: 'Gestionnaire' },
	{ id: 'member', label: 'Membre' },
	{ id: 'viewer', label: 'Lecteur' },
]

export const RESOURCE_TYPES = [
	{ id: 'user', label: 'Personne (Nextcloud)' },
	{ id: 'material', label: 'Matériel / équipement' },
	{ id: 'external', label: 'Prestataire externe' },
]

export const COLORS = ['#0082c9', '#46ba61', '#eca700', '#e9322d', '#9b59b6', '#1abc9c', '#e67e22', '#34495e', '#d81b60', '#795548']

export const byId = (list, id) => list.find((x) => x.id === id) || null
export const statusOf = (id) => byId(TASK_STATUSES, id) || TASK_STATUSES[0]
export const projectStatusOf = (id) => byId(PROJECT_STATUSES, id) || PROJECT_STATUSES[0]
export const priorityOf = (id) => byId(PRIORITIES, id) || PRIORITIES[1]
