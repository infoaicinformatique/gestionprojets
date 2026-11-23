import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { api } from './api.js'

/**
 * Intégration avec l'application Deck de Nextcloud, via son API REST (session de l'utilisateur) :
 * import d'un tableau en projet et synchronisation d'un projet vers un tableau Deck.
 */

const deckUrl = (path) => generateUrl('/apps/deck/api/v1.0' + path)
// L'en-tête de synchronisation évite que ces modifications reviennent vers le projet (DeckSyncService)
const headers = { 'OCS-APIRequest': 'true', 'X-GestionProjets-Sync': '1' }
const get = (path) => axios.get(deckUrl(path), { headers }).then((r) => r.data)
const post = (path, data) => axios.post(deckUrl(path), data, { headers }).then((r) => r.data)
const put = (path, data) => axios.put(deckUrl(path), data, { headers }).then((r) => r.data)

/** Statut de tâche ↔ colonne Deck */
export const DECK_STACKS = [
	{ status: 'todo', title: 'À faire', aliases: ['à faire', 'a faire', 'todo', 'to do', 'backlog', 'à traiter', 'nouveau'] },
	{ status: 'in_progress', title: 'En cours', aliases: ['en cours', 'in progress', 'doing', 'wip', 'en traitement'] },
	{ status: 'review', title: 'En revue', aliases: ['en revue', 'review', 'à valider', 'validation', 'test', 'recette'] },
	{ status: 'blocked', title: 'Bloquée', aliases: ['bloquée', 'bloqué', 'blocked', 'en attente', 'waiting'] },
	{ status: 'done', title: 'Terminée', aliases: ['terminée', 'terminé', 'done', 'fait', 'fini', 'clos', 'closed'] },
]

const normalize = (s) => (s || '').toLowerCase().trim()

export const statusForStack = (title) => {
	const t = normalize(title)
	return (DECK_STACKS.find((s) => s.aliases.includes(t) || s.aliases.some((a) => t.startsWith(a))) || DECK_STACKS[0]).status
}

const dateOnly = (iso) => (iso ? new Date(iso).toISOString().slice(0, 10) : null)

export async function listBoards() {
	const boards = await get('/boards')
	return boards.filter((b) => !b.archived && !b.deletedAt)
}

/**
 * Convertit un tableau Deck en tâches importables.
 */
export async function readBoardForImport(boardId) {
	const [board, stacks] = await Promise.all([get(`/boards/${boardId}`), get(`/boards/${boardId}/stacks`)])
	const tasks = []
	for (const stack of stacks.sort((a, b) => a.order - b.order)) {
		const status = statusForStack(stack.title)
		for (const card of (stack.cards || []).sort((a, b) => a.order - b.order)) {
			if (card.archived || card.deletedAt) continue
			const due = dateOnly(card.duedate)
			tasks.push({
				key: 'card-' + card.id,
				title: card.title,
				description: card.description || '',
				status: card.done ? 'done' : status,
				startDate: due,
				endDate: due,
				labels: (card.labels || []).map((l) => ({ name: l.title, color: l.color })),
				assignees: (card.assignedUsers || [])
					.filter((u) => u.type === 0 && u.participant)
					.map((u) => u.participant.uid),
				deckCardId: card.id,
			})
		}
	}
	return { board, tasks }
}

export async function importBoard(projectId, boardId) {
	const { board, tasks } = await readBoardForImport(boardId)
	const result = await api.importTasks(projectId, tasks)
	await api.setDeckBoard(projectId, boardId)
	return { board, created: result.created }
}

/**
 * Synchronise le projet vers son tableau Deck (création si besoin). Sens unique projet → Deck,
 * idempotent : les cartes déjà créées sont mises à jour grâce à la correspondance mémorisée.
 *
 * @param {object} project projet (détail) avec members et labels
 * @param {Array} tasks tâches du projet
 * @param {Function} onProgress (fait, total)
 */
export async function syncProject(project, tasks, onProgress = () => {}) {
	// 1. Tableau
	let board = null
	if (project.deckBoardId) {
		board = await get(`/boards/${project.deckBoardId}`).catch(() => null)
		if (board && (board.deletedAt || board.archived)) board = null
	}
	if (!board) {
		board = await post('/boards', { title: project.name, color: (project.color || '#0082c9').replace('#', '') })
		await api.setDeckBoard(project.id, board.id)
	}

	// 2. Équipe : les membres du projet (utilisateurs et groupes) deviennent participants
	const existingAcl = new Set((board.acl || []).map((a) => a.type + ':' + a.participant.uid))
	for (const m of project.members || []) {
		const type = m.type === 'group' ? 1 : 0
		if (m.type === 'user' && m.principal === board.owner?.uid) continue
		if (existingAcl.has(type + ':' + m.principal)) continue
		await post(`/boards/${board.id}/acl`, {
			type,
			participant: m.principal,
			permissionEdit: m.role !== 'viewer',
			permissionShare: false,
			permissionManage: m.role === 'manager',
		}).catch(() => {})
	}

	// 3. Colonnes par statut
	const stacks = await get(`/boards/${board.id}/stacks`)
	const stackByStatus = {}
	for (const s of stacks) {
		const st = statusForStack(s.title)
		if (!stackByStatus[st] && DECK_STACKS.find((d) => d.status === st && d.aliases.includes(normalize(s.title)))) {
			stackByStatus[st] = s
		}
	}
	let order = stacks.length
	for (const def of DECK_STACKS) {
		if (!stackByStatus[def.status]) {
			stackByStatus[def.status] = await post(`/boards/${board.id}/stacks`, { title: def.title, order: order++ })
			stackByStatus[def.status].cards = []
		}
	}
	const cardsById = {}
	for (const s of Object.values(stackByStatus)) {
		for (const c of s.cards || []) cardsById[c.id] = { ...c, stackId: s.id }
	}
	// Cartes éventuellement dans d'autres colonnes
	for (const s of stacks) {
		for (const c of s.cards || []) {
			if (!cardsById[c.id]) cardsById[c.id] = { ...c, stackId: s.id }
		}
	}

	// 4. Étiquettes
	const deckLabels = {}
	for (const l of board.labels || []) deckLabels[normalize(l.title)] = l
	const labelFor = async (label) => {
		const key = normalize(label.name)
		if (!deckLabels[key]) {
			deckLabels[key] = await post(`/boards/${board.id}/labels`, { title: label.name, color: (label.color || '#888888').replace('#', '') })
		}
		return deckLabels[key]
	}
	const projectLabels = Object.fromEntries((project.labels || []).map((l) => [l.id, l]))

	// 5. Cartes (tâches « feuilles » et jalons ; les phases deviennent une mention dans la description)
	const parents = new Set(tasks.filter((t) => t.parentId).map((t) => t.parentId))
	const byId = Object.fromEntries(tasks.map((t) => [t.id, t]))
	const items = tasks.filter((t) => !parents.has(t.id) && t.type !== 'phase')
	const mapping = {}
	let done = 0
	const link = window.location.origin + generateUrl('/apps/gestionprojets/projects/{p}/tasks/', { p: project.id })
	for (const task of items) {
		const status = task.status === 'cancelled' ? 'done' : task.status
		const stack = stackByStatus[status] || stackByStatus.todo
		const phase = task.parentId && byId[task.parentId] ? '**Phase :** ' + byId[task.parentId].title + '\n\n' : ''
		const description = phase + (task.description || '') + '\n\n---\n[Ouvrir dans Gestion de projets](' + link + task.id + ')'
		const duedate = task.endDate ? new Date(task.endDate + 'T17:00:00').toISOString() : null
		const title = (task.type === 'milestone' ? '◆ ' : '') + task.title
		let card = task.deckCardId ? cardsById[task.deckCardId] : null
		if (card) {
			if (card.stackId !== stack.id) {
				await put(`/boards/${board.id}/stacks/${card.stackId}/cards/${card.id}/reorder`, { stackId: stack.id, order: task.sortOrder })
				card.stackId = stack.id
			}
			card = await put(`/boards/${board.id}/stacks/${stack.id}/cards/${card.id}`, {
				title, type: 'plain', owner: card.owner?.uid || card.owner, description, order: task.sortOrder, duedate,
				done: task.status === 'done' ? new Date(task.completedAt ? task.completedAt * 1000 : Date.now()).toISOString() : null,
			}).then((c) => ({ ...cardsById[task.deckCardId], ...c, stackId: stack.id }))
		} else {
			card = await post(`/boards/${board.id}/stacks/${stack.id}/cards`, { title, type: 'plain', order: task.sortOrder, description, duedate })
			card.stackId = stack.id
			card.labels = []
			card.assignedUsers = []
			if (task.status === 'done') {
				await put(`/boards/${board.id}/stacks/${stack.id}/cards/${card.id}`, {
					title, type: 'plain', owner: card.owner?.uid || card.owner, description, order: task.sortOrder, duedate,
					done: new Date().toISOString(),
				}).catch(() => {})
			}
		}
		mapping[task.id] = card.id

		// Étiquettes
		const wanted = new Set()
		for (const lid of task.labels || []) {
			const pl = projectLabels[lid]
			if (pl) wanted.add((await labelFor(pl)).id)
		}
		const current = new Set((card.labels || []).map((l) => l.id))
		for (const id of wanted) {
			if (!current.has(id)) await put(`/boards/${board.id}/stacks/${stack.id}/cards/${card.id}/assignLabel`, { labelId: id }).catch(() => {})
		}
		for (const id of current) {
			if (!wanted.has(id)) await put(`/boards/${board.id}/stacks/${stack.id}/cards/${card.id}/removeLabel`, { labelId: id }).catch(() => {})
		}

		// Affectations (personnes uniquement)
		const wantedUsers = new Set(task.assignees.map((a) => a.resource?.userId).filter(Boolean))
		const currentUsers = new Set((card.assignedUsers || []).filter((u) => u.type === 0).map((u) => u.participant.uid))
		for (const uid of wantedUsers) {
			if (!currentUsers.has(uid)) await put(`/boards/${board.id}/stacks/${stack.id}/cards/${card.id}/assignUser`, { userId: uid }).catch(() => {})
		}
		for (const uid of currentUsers) {
			if (!wantedUsers.has(uid)) await put(`/boards/${board.id}/stacks/${stack.id}/cards/${card.id}/unassignUser`, { userId: uid }).catch(() => {})
		}
		onProgress(++done, items.length)
	}
	await api.setDeckCards(project.id, mapping)
	await api.setDeckBoard(project.id, board.id)
	return { board, count: items.length }
}

export const boardUrl = (boardId) => generateUrl('/apps/deck/board/{id}', { id: boardId })
