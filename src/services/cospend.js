import axios from '@nextcloud/axios'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import { getCurrentUser } from '@nextcloud/auth'

/**
 * Intégration Cospend (API OCS v1, session de l'utilisateur) : projet de dépenses associé au projet,
 * membres et partages synchronisés avec l'équipe, ajout de dépenses rattachées aux tâches.
 */
const url = (path) => generateOcsUrl('apps/cospend/api/v1' + path)
const headers = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const data = (r) => r.data.ocs.data
const get = (p) => axios.get(url(p), { headers }).then(data)
const post = (p, d) => axios.post(url(p), d, { headers }).then(data)
const put = (p, d) => axios.put(url(p), d, { headers }).then(data)
const del = (p) => axios.delete(url(p), { headers }).then(data)

const enc = encodeURIComponent

/** Niveaux d'accès Cospend selon le rôle dans le projet */
const ACCESS = { viewer: 1, member: 2, manager: 3 }

/** Catégories adaptées à un projet (remplacent les catégories personnelles par défaut de Cospend) */
export const PROJECT_CATEGORIES = [
	{ name: 'Prestations', icon: '🤝', color: '#0082c9' },
	{ name: 'Matériel', icon: '🧰', color: '#e9a23b' },
	{ name: 'Logiciels et licences', icon: '💻', color: '#7b4fb0' },
	{ name: 'Déplacements', icon: '🚆', color: '#2d9b6f' },
	{ name: 'Hébergement et repas', icon: '🍽️', color: '#d1603d' },
	{ name: 'Impression et communication', icon: '🖨️', color: '#c2417f' },
	{ name: 'Divers', icon: '📎', color: '#7a8a99' },
]

export const cospendProjectUrl = (id) => generateUrl('/apps/cospend/p/{id}', { id })

export async function listProjects() {
	const projects = await get('/projects')
	return projects
		.filter((p) => !p.archived_ts && (p.myaccesslevel ?? 4) >= 2)
		.map((p) => ({ id: p.id, name: p.name }))
}

export const getProject = (id) => get(`/projects/${enc(id)}`)

function slug(name) {
	const base = name.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
		.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40) || 'projet'
	return base + '-' + Math.random().toString(36).slice(2, 6)
}

/**
 * Crée le projet Cospend « <nom du projet> » avec des catégories de projet et la devise de l'application.
 *
 * @return {Promise<string>} identifiant du projet Cospend
 */
export async function createProject(project, currency) {
	const created = await post('/projects', { id: slug(project.name), name: project.name })
	const id = created.id
	for (const c of Object.values(created.categories || {})) {
		await del(`/projects/${enc(id)}/category/${c.id}`).catch(() => {})
	}
	for (const [i, c] of PROJECT_CATEGORIES.entries()) {
		await post(`/projects/${enc(id)}/category`, { ...c, order: i })
	}
	if (currency) {
		await put(`/projects/${enc(id)}`, { currencyName: currency }).catch(() => {})
	}
	return id
}

/**
 * Ajoute les personnes de l'équipe comme membres du projet Cospend et le leur partage
 * (gestionnaires : mainteneurs ; membres : participants ; lecteurs : observateurs).
 *
 * @param {string} id projet Cospend
 * @param {Array<{userId: string, displayName: string, role: string}>} team
 * @return {Promise<{members: number, shares: number}>} nombre de membres et de partages ajoutés
 */
export async function syncTeam(id, team) {
	const info = await getProject(id)
	const me = getCurrentUser()?.uid
	const memberUsers = new Set((info.members || []).map((m) => m.userid).filter(Boolean))
	const shared = new Set((info.shares || []).filter((s) => s.type === 'u').map((s) => s.userid))
	let members = 0
	let shares = 0
	for (const u of team) {
		if (!memberUsers.has(u.userId)) {
			await post(`/projects/${enc(id)}/members`, { name: u.displayName, userId: u.userId })
			members++
		}
		if (u.userId !== me && u.userId !== info.userid && !shared.has(u.userId)) {
			await post(`/projects/${enc(id)}/user-share`, { userId: u.userId, accessLevel: ACCESS[u.role] || 2 })
			shares++
		}
	}
	return { members, shares }
}

/**
 * Membres actifs et catégories du projet Cospend (pour la saisie d'une dépense).
 */
export async function getBillOptions(id) {
	const info = await getProject(id)
	return {
		members: (info.active_members || info.members || []).filter((m) => m.activated !== false)
			.map((m) => ({ id: m.id, name: m.name, userId: m.userid || null })),
		categories: Object.values(info.categories || {}).sort((a, b) => (a.order - b.order) || a.name.localeCompare(b.name))
			.map((c) => ({ id: c.id, name: (c.icon ? c.icon + ' ' : '') + c.name })),
		currency: info.currencyname || null,
	}
}

/**
 * Enregistre une dépense ; `comment` porte le lien de la tâche qui rattache la dépense à celle-ci.
 */
export function createBill(id, { what, amount, payer, payedFor, date, categoryId, comment }) {
	return post(`/projects/${enc(id)}/bills`, {
		what,
		amount,
		payer,
		payedFor: payedFor.join(','),
		date,
		categoryId: categoryId || undefined,
		comment: (comment || '').slice(0, 300),
		repeat: 'n',
	})
}
