/**
 * Regroupement de la liste des tâches (par personne, étiquette, statut, priorité ou échéance).
 */
import { translate as t } from '@nextcloud/l10n'
import { TASK_STATUSES, PRIORITIES } from './constants.js'
import { todayISO, addDays, startOfWeek } from './dates.js'

export const GROUP_OPTIONS = [
	{ id: '', label: t('gestionprojets', 'Sans regroupement') },
	{ id: 'assignee', label: t('gestionprojets', 'Par personne') },
	{ id: 'label', label: t('gestionprojets', 'Par étiquette') },
	{ id: 'status', label: t('gestionprojets', 'Par statut') },
	{ id: 'priority', label: t('gestionprojets', 'Par priorité') },
	{ id: 'due', label: t('gestionprojets', 'Par échéance') },
]

const closed = (task) => task.status === 'done' || task.status === 'cancelled'

/** Tranche d'échéance d'une tâche, dans l'ordre d'affichage */
export function dueBucket(task, today = todayISO()) {
	if (closed(task)) return { key: '5', label: t('gestionprojets', 'Terminées') }
	if (!task.endDate) return { key: '4', label: t('gestionprojets', 'Sans échéance') }
	const nextMonday = addDays(startOfWeek(today), 7)
	if (task.endDate < today) return { key: '0', label: t('gestionprojets', 'En retard'), color: '#c9302c' }
	if (task.endDate < nextMonday) return { key: '1', label: t('gestionprojets', 'Cette semaine'), color: '#c08a00' }
	if (task.endDate < addDays(nextMonday, 7)) return { key: '2', label: t('gestionprojets', 'Semaine prochaine') }
	return { key: '3', label: t('gestionprojets', 'Plus tard') }
}

/** Groupes auxquels appartient une tâche (une tâche affectée à deux personnes apparaît dans les deux groupes) */
function groupsOf(task, by, labels) {
	switch (by) {
	case 'assignee': {
		const list = task.assignees.filter((a) => a.resource).map((a) => ({ key: 'r' + a.resourceId, label: a.resource.displayName, sort: a.resource.displayName.toLowerCase() }))
		return list.length ? list : [{ key: 'none', label: t('gestionprojets', 'Non affectées'), sort: '￿' }]
	}
	case 'label': {
		const list = task.labels.map((id) => labels.find((l) => l.id === id)).filter(Boolean)
			.map((l) => ({ key: 'l' + l.id, label: l.name, color: l.color, sort: l.name.toLowerCase() }))
		return list.length ? list : [{ key: 'none', label: t('gestionprojets', 'Sans étiquette'), sort: '￿' }]
	}
	case 'status': {
		const i = TASK_STATUSES.findIndex((s) => s.id === task.status)
		const s = TASK_STATUSES[i] || TASK_STATUSES[0]
		return [{ key: s.id, label: s.label, color: s.color, sort: String(i).padStart(2, '0') }]
	}
	case 'priority': {
		const p = PRIORITIES.find((x) => x.id === task.priority) || PRIORITIES[1]
		return [{ key: 'p' + p.id, label: p.label, color: p.color, sort: String(9 - p.id) }]
	}
	case 'due': {
		const b = dueBucket(task)
		return [{ ...b, sort: b.key }]
	}
	}
	return []
}

/**
 * Lignes regroupées : seules les tâches « feuilles » (pas les phases, dont les valeurs sont calculées) sont rangées.
 *
 * @param {Array<{task: object}>} rows lignes de la liste (déjà filtrées)
 * @param {string} by critère
 * @param {Array} labels étiquettes du projet
 * @return {Array<{key: string, label: string, color?: string, rows: Array, stats: object}>}
 */
export function groupRows(rows, by, labels = []) {
	const groups = new Map()
	for (const row of rows) {
		if (row.hasChildren) continue
		for (const g of groupsOf(row.task, by, labels)) {
			if (!groups.has(g.key)) groups.set(g.key, { ...g, rows: [] })
			groups.get(g.key).rows.push(row)
		}
	}
	return [...groups.values()]
		.sort((a, b) => a.sort.localeCompare(b.sort))
		.map((g) => ({ ...g, stats: stats(g.rows.map((r) => r.task)) }))
}

/** Sous-totaux d'un groupe */
export function stats(tasks) {
	const open = tasks.filter((x) => !closed(x))
	const today = todayISO()
	return {
		count: tasks.length,
		open: open.length,
		overdue: open.filter((x) => x.endDate && x.endDate < today).length,
		estimated: tasks.reduce((s, x) => s + (x.estimatedHours || 0), 0),
		spent: tasks.reduce((s, x) => s + (x.spentHours || 0), 0),
		progress: tasks.length ? Math.round(tasks.reduce((s, x) => s + (x.progress || 0), 0) / tasks.length) : 0,
	}
}
