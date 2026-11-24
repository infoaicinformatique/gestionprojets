import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { api } from './api.js'
import { statusOf, priorityOf, TASK_TYPES } from '../utils/constants.js'

/**
 * Intégration avec l'application Tables (API v1, session de l'utilisateur) :
 * synchronisation complète projet → table de suivi, une ligne par tâche. Les modifications faites ensuite dans la
 * table remontent dans le projet, et inversement, côté serveur (TablesSyncService).
 */
const url = (path) => generateUrl('/apps/tables/api/1' + path)
// L'en-tête de synchronisation évite que ces écritures reviennent vers le projet (TablesSyncService)
const headers = { 'OCS-APIRequest': 'true', 'X-GestionProjets-Sync': '1' }
const get = (p) => axios.get(url(p), { headers }).then((r) => r.data)
const post = (p, d) => axios.post(url(p), d, { headers }).then((r) => r.data)
const put = (p, d) => axios.put(url(p), d, { headers }).then((r) => r.data)
const del = (p) => axios.delete(url(p), { headers }).then((r) => r.data)

/** Colonnes de la table de suivi */
const COLUMNS = [
	{ key: 'id', title: 'N°', type: 'number', subtype: '', numberDecimals: 0 },
	{ key: 'wbs', title: 'WBS', type: 'text', subtype: 'line' },
	{ key: 'title', title: 'Tâche', type: 'text', subtype: 'line' },
	{ key: 'phase', title: 'Phase', type: 'text', subtype: 'line' },
	{ key: 'type', title: 'Type', type: 'text', subtype: 'line' },
	{ key: 'status', title: 'Statut', type: 'text', subtype: 'line' },
	{ key: 'priority', title: 'Priorité', type: 'text', subtype: 'line' },
	{ key: 'start', title: 'Début', type: 'datetime', subtype: 'date' },
	{ key: 'end', title: 'Fin', type: 'datetime', subtype: 'date' },
	{ key: 'progress', title: 'Avancement', type: 'number', subtype: 'progress' },
	{ key: 'estimated', title: 'Charge estimée (h)', type: 'number', subtype: '', numberDecimals: 2 },
	{ key: 'spent', title: 'Temps passé (h)', type: 'number', subtype: '', numberDecimals: 2 },
	{ key: 'assignees', title: 'Affectés', type: 'text', subtype: 'line' },
	{ key: 'labels', title: 'Étiquettes', type: 'text', subtype: 'line' },
	{ key: 'link', title: 'Lien', type: 'text', subtype: 'line' },
]

/**
 * Partage de la table avec l'équipe : modification pour les membres et gestionnaires (les changements remontent
 * dans le projet), lecture pour les lecteurs. Les partages existants sont mis à jour.
 */
async function shareWithTeam(project, table) {
	const existing = await get(`/tables/${table.id}/shares`).catch(() => [])
	for (const m of project.members) {
		if (m.type === 'user' && m.principal === table.ownership) continue
		const edit = m.role !== 'viewer'
		const receiverType = m.type === 'group' ? 'group' : 'user'
		const share = existing.find((s) => s.receiver === m.principal && s.receiverType === receiverType)
		if (!share) {
			await post('/shares', {
				nodeId: table.id,
				nodeType: 'table',
				receiver: m.principal,
				receiverType,
				permissionRead: true,
				permissionCreate: edit,
				permissionUpdate: edit,
			}).catch(() => {})
			continue
		}
		for (const type of ['create', 'update']) {
			const key = 'permission' + type[0].toUpperCase() + type.slice(1)
			if (!!share[key] !== edit) {
				await put(`/shares/${share.id}`, { permissionType: type, permissionValue: edit }).catch(() => {})
			}
		}
	}
}

export const tableUrl = (id) => generateUrl('/apps/tables/#/table/{id}', { id })

/**
 * @param {object} project détail du projet (members, labels)
 * @param {Array<{task: object, level: number}>} tree arborescence des tâches (ordre WBS)
 */
export async function syncProjectToTable(project, tree, onProgress = () => {}) {
	// 1. Table
	let table = null
	if (project.tableId) {
		table = await get(`/tables/${project.tableId}`).catch(() => null)
	}
	if (!table) {
		table = await post('/tables', { title: 'Projet : ' + project.name, emoji: '📊' })
		await api.setTable(project.id, table.id)
	}
	await shareWithTeam(project, table)

	// 2. Colonnes (créées si absentes, retrouvées par leur titre)
	const existing = await get(`/tables/${table.id}/columns`)
	const col = {}
	for (const def of COLUMNS) {
		let c = existing.find((x) => x.title === def.title)
		if (!c) {
			c = await post(`/tables/${table.id}/columns`, {
				title: def.title,
				type: def.type,
				subtype: def.subtype,
				mandatory: false,
				numberDecimals: def.numberDecimals ?? null,
				numberMin: def.subtype === 'progress' ? 0 : null,
				numberMax: def.subtype === 'progress' ? 100 : null,
			})
		}
		col[def.key] = c.id
	}

	// 3. Lignes
	const rows = await get(`/tables/${table.id}/rows`)
	const rowById = Object.fromEntries(rows.map((r) => [r.id, r]))
	const labels = Object.fromEntries((project.labels || []).map((l) => [l.id, l.name]))
	const byId = Object.fromEntries(tree.map(({ task }) => [task.id, task]))
	const base = window.location.origin + generateUrl('/apps/gestionprojets/projects/{p}/tasks/', { p: project.id })
	const counters = []
	const mapping = {}
	let done = 0
	for (const { task, level } of tree) {
		counters.length = level + 1
		counters[level] = (counters[level] || 0) + 1
		const values = {
			id: task.id,
			wbs: counters.join('.'),
			title: task.title,
			phase: task.parentId && byId[task.parentId] ? byId[task.parentId].title : '',
			type: (TASK_TYPES.find((t) => t.id === task.type) || {}).label || task.type,
			status: statusOf(task.status).label,
			priority: priorityOf(task.priority).label,
			start: task.startDate || '',
			end: task.endDate || '',
			progress: task.progress,
			estimated: task.estimatedHours ?? '',
			spent: task.spentHours || 0,
			assignees: task.assignees.map((a) => a.resource?.displayName).filter(Boolean).join(', '),
			labels: task.labels.map((id) => labels[id]).filter(Boolean).join(', '),
			link: base + task.id,
		}
		const payload = Object.fromEntries(Object.entries(values).map(([k, v]) => [col[k], v]))
		let row = task.tableRowId ? rowById[task.tableRowId] : null
		if (row) {
			await put(`/rows/${row.id}`, { data: payload })
		} else {
			row = await post(`/tables/${table.id}/rows`, { data: payload })
		}
		mapping[task.id] = row.id
		onProgress(++done, tree.length)
	}

	// 4. Suppression des lignes de tâches supprimées
	const kept = new Set(Object.values(mapping))
	for (const r of rows) {
		const idCell = (r.data || []).find((d) => d.columnId === col.id)
		if (!kept.has(r.id) && idCell) {
			await del(`/rows/${r.id}`).catch(() => {})
		}
	}
	await api.setTableRows(project.id, mapping)
	return { table, count: tree.length }
}
