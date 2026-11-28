/**
 * Règles d'automatisation : libellés, résumé en une phrase, modèles prêts à l'emploi.
 */
import { translate as t } from '@nextcloud/l10n'
import { TASK_STATUSES, PRIORITIES } from './constants.js'

export const TRIGGERS = [
	{ id: 'task_created', label: t('gestionprojets', 'Une tâche est créée') },
	{ id: 'status_changed', label: t('gestionprojets', 'Le statut d\'une tâche change') },
	{ id: 'label_added', label: t('gestionprojets', 'Une étiquette est ajoutée') },
	{ id: 'assigned', label: t('gestionprojets', 'Une personne est affectée') },
	{ id: 'overdue', label: t('gestionprojets', 'Une tâche est en retard de N jours') },
	{ id: 'due_soon', label: t('gestionprojets', 'Une tâche arrive à échéance dans N jours') },
]

export const ACTIONS = [
	{ id: 'set_priority', label: t('gestionprojets', 'Changer la priorité') },
	{ id: 'set_status', label: t('gestionprojets', 'Changer le statut') },
	{ id: 'assign', label: t('gestionprojets', 'Affecter à') },
	{ id: 'add_label', label: t('gestionprojets', 'Ajouter l\'étiquette') },
	{ id: 'add_checklist', label: t('gestionprojets', 'Ajouter une checklist') },
	{ id: 'set_due', label: t('gestionprojets', 'Fixer l\'échéance à J+N') },
	{ id: 'notify', label: t('gestionprojets', 'Prévenir') },
	{ id: 'chat', label: t('gestionprojets', 'Publier dans les messageries du projet') },
]

export const RECIPIENTS = [
	{ id: 'assignees', label: t('gestionprojets', 'les personnes affectées') },
	{ id: 'managers', label: t('gestionprojets', 'les gestionnaires') },
	{ id: 'owner', label: t('gestionprojets', 'le propriétaire du projet') },
	{ id: 'team', label: t('gestionprojets', 'toute l\'équipe') },
]

const statusLabel = (id) => TASK_STATUSES.find((s) => s.id === id)?.label || id
const priorityLabel = (id) => PRIORITIES.find((p) => p.id === Number(id))?.label || id

/** Résumé lisible d'une règle (« Quand … si … alors … ») */
export function summary(rule, { labels = [], people = [] } = {}) {
	const label = (id) => labels.find((l) => l.id === Number(id))?.name || '?'
	const person = (id) => people.find((p) => p.id === id)?.name || id
	const when = {
		task_created: t('gestionprojets', 'quand une tâche est créée'),
		status_changed: rule.triggerValue
			? t('gestionprojets', 'quand une tâche passe « {s} »', { s: statusLabel(rule.triggerValue) })
			: t('gestionprojets', 'quand le statut d\'une tâche change'),
		label_added: rule.triggerValue
			? t('gestionprojets', 'quand l\'étiquette « {l} » est ajoutée', { l: label(rule.triggerValue) })
			: t('gestionprojets', 'quand une étiquette est ajoutée'),
		assigned: t('gestionprojets', 'quand une personne est affectée'),
		overdue: t('gestionprojets', 'quand une tâche est en retard de {n} jour(s)', { n: Math.max(1, Number(rule.triggerValue) || 0) }),
		due_soon: t('gestionprojets', 'quand une tâche arrive à échéance dans {n} jour(s)', { n: Number(rule.triggerValue) || 0 }),
	}[rule.trigger] || rule.trigger
	const c = rule.conditions || {}
	const ifs = [
		c.labels?.length && t('gestionprojets', 'étiquette {l}', { l: c.labels.map(label).join(' ou ') }),
		c.minPriority !== undefined && c.minPriority !== null && t('gestionprojets', 'priorité ≥ {p}', { p: priorityLabel(c.minPriority) }),
		c.statuses?.length && t('gestionprojets', 'statut {s}', { s: c.statuses.map(statusLabel).join(' ou ') }),
		c.titleContains && t('gestionprojets', 'titre contenant « {x} »', { x: c.titleContains }),
		c.hasEquipment && t('gestionprojets', 'liée à un équipement'),
	].filter(Boolean)
	const then = (rule.actions || []).map((a) => ({
		set_priority: t('gestionprojets', 'priorité {p}', { p: priorityLabel(a.value) }),
		set_status: t('gestionprojets', 'statut « {s} »', { s: statusLabel(a.value) }),
		assign: t('gestionprojets', 'affecter à {p}', { p: person(a.value) }),
		add_label: t('gestionprojets', 'étiquette « {l} »', { l: label(a.value) }),
		add_checklist: t('gestionprojets', 'checklist de {n} point(s)', { n: (a.value || []).length }),
		set_due: t('gestionprojets', 'échéance à J+{n}', { n: a.value }),
		notify: t('gestionprojets', 'prévenir {who}', { who: RECIPIENTS.find((r) => r.id === a.to)?.label || person(a.to) }),
		chat: t('gestionprojets', 'publier dans les messageries'),
	}[a.type] || a.type))
	return when.charAt(0).toUpperCase() + when.slice(1)
		+ (ifs.length ? ', ' + t('gestionprojets', 'si {c}', { c: ifs.join(', ') }) : '')
		+ ' → ' + then.join(', ')
}

/** Modèles proposés à la création (étiquettes et personnes à compléter) */
export const TEMPLATES = [
	{
		key: 'security',
		name: t('gestionprojets', 'Tâches « Sécurité » prioritaires'),
		description: t('gestionprojets', 'Étiquette Sécurité ajoutée → priorité haute et affectation au responsable sécurité.'),
		rule: { trigger: 'label_added', triggerValue: '', conditions: {}, actions: [{ type: 'set_priority', value: 2 }, { type: 'assign', value: '' }] },
		needs: 'label',
	},
	{
		key: 'overdue',
		name: t('gestionprojets', 'Escalade des retards (3 jours)'),
		description: t('gestionprojets', 'Tâche en retard de 3 jours → les gestionnaires sont prévenus et le salon du projet aussi.'),
		rule: {
			trigger: 'overdue', triggerValue: '3', conditions: {},
			actions: [
				{ type: 'notify', to: 'managers', message: t('gestionprojets', '« {task} » est en retard depuis le {due}.') },
				{ type: 'chat', message: '⏰ ' + t('gestionprojets', '« {task} » est en retard depuis le {due}.') },
			],
		},
	},
	{
		key: 'reception',
		name: t('gestionprojets', 'Checklist de réception'),
		description: t('gestionprojets', 'Tâche terminée → ajout de la checklist de réception des travaux.'),
		rule: {
			trigger: 'status_changed', triggerValue: 'done', conditions: {},
			actions: [{ type: 'add_checklist', value: [t('gestionprojets', 'Contrôle visuel'), t('gestionprojets', 'Essais de fonctionnement'), t('gestionprojets', 'Nettoyage du chantier'), t('gestionprojets', 'Photos après travaux'), t('gestionprojets', 'PV de réception signé')] }],
		},
	},
	{
		key: 'critical',
		name: t('gestionprojets', 'Priorité critique annoncée'),
		description: t('gestionprojets', 'Tâche créée en priorité critique → échéance à J+1 et publication dans le salon.'),
		rule: {
			trigger: 'task_created', triggerValue: '', conditions: { minPriority: 3 },
			actions: [{ type: 'set_due', value: 1 }, { type: 'chat', message: '🚨 ' + t('gestionprojets', 'Nouvelle tâche critique : {task}') }],
		},
	},
]
