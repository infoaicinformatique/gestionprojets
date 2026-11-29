/**
 * Web-app mobile : état partagé, connexion et file des actions faites hors connexion.
 *
 * Les modifications (statut, avancement, checklist, commentaire, temps, nouvelle tâche…) passent par send() :
 * hors connexion, elles sont gardées dans le téléphone (localStorage) et rejouées dans l'ordre au retour du réseau.
 */
import Vue from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl, generateOcsUrl } from '@nextcloud/router'
import { loadState } from '@nextcloud/initial-state'
import { emit } from '@nextcloud/event-bus'

const QUEUE_KEY = 'gp-mobile-queue'
const config = loadState('gestionprojets', 'mobile', {})

const readQueue = () => {
	try {
		return JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]')
	} catch (e) {
		return []
	}
}

export const state = Vue.observable({
	config,
	online: navigator.onLine,
	queue: readQueue(),
	syncing: false,
	fromCache: false,
	projects: [],
	projectsLoaded: false,
	timer: null,
	timerOffset: 0,
	unread: 0,
	title: '',
})

const saveQueue = () => {
	try {
		localStorage.setItem(QUEUE_KEY, JSON.stringify(state.queue))
	} catch (e) {
		// stockage plein ou interdit : la file reste en mémoire
	}
}

export const api = (path) => generateUrl('/apps/gestionprojets/api/v1' + path)

/** Lecture ; signale si la réponse vient du cache (hors connexion) */
export async function get(path, params = {}) {
	const res = await axios.get(api(path), { params })
	state.fromCache = res.headers?.['x-from-cache'] === '1'
	return res.data
}

const isNetworkError = (e) => !e.response && (e.code === 'ERR_NETWORK' || e.message === 'Network Error' || !navigator.onLine)

/**
 * Modification : envoyée tout de suite, ou mise en file si le téléphone est hors connexion.
 *
 * @return {Promise<{queued: boolean, data?: any}>}
 */
export async function send(method, path, data = {}, label = '') {
	if (!state.online || state.queue.length) {
		// garde l'ordre des actions : si d'autres attendent, celle-ci passe après
		if (state.queue.length && state.online) await flush()
		if (!state.online || state.queue.length) return enqueue(method, path, data, label)
	}
	try {
		const res = await axios({ method, url: api(path), data })
		return { queued: false, data: res.data }
	} catch (e) {
		if (isNetworkError(e)) {
			state.online = false
			return enqueue(method, path, data, label)
		}
		throw e
	}
}

function enqueue(method, path, data, label) {
	state.queue.push({ method, path, data, label, at: Date.now() })
	saveQueue()
	return { queued: true }
}

/** Jeton CSRF à jour (la page a pu être ouverte depuis le cache) */
async function refreshToken() {
	try {
		const { data } = await axios.get(generateUrl('/csrftoken'))
		if (data?.token) {
			document.head.dataset.requesttoken = data.token
			emit('csrf-token-update', { token: data.token })
		}
	} catch (e) {
		// sans jeton neuf, on tente avec l'ancien
	}
}

/** Rejoue les actions en attente, dans l'ordre */
export async function flush() {
	if (state.syncing || !state.queue.length) return
	state.syncing = true
	try {
		await refreshToken()
		while (state.queue.length) {
			const op = state.queue[0]
			try {
				await axios({ method: op.method, url: api(op.path), data: op.data })
			} catch (e) {
				if (isNetworkError(e)) {
					state.online = false
					break
				}
				// refusée par le serveur (droits, tâche supprimée…) : abandonnée pour ne pas bloquer les suivantes
				console.warn('Action hors connexion refusée', op, e)
			}
			state.queue.shift()
			saveQueue()
		}
	} finally {
		state.syncing = false
	}
}

window.addEventListener('online', () => {
	state.online = true
	flush()
})
window.addEventListener('offline', () => {
	state.online = false
})

export async function loadProjects(force = false) {
	if (state.projectsLoaded && !force) return state.projects
	try {
		const list = await get('/projects')
		state.projects = (Array.isArray(list) ? list : list.projects || []).filter((p) => !p.archived)
		state.projectsLoaded = true
	} catch (e) {
		// hors connexion sans cache
	}
	return state.projects
}

export const projectById = (id) => state.projects.find((p) => p.id === Number(id)) || null
export const canEdit = (projectId) => ['manager', 'member'].includes(projectById(projectId)?.role) && !projectById(projectId)?.archived
export const isManager = (projectId) => projectById(projectId)?.role === 'manager'

export async function loadTimer() {
	try {
		const { timer } = await get('/timer')
		state.timer = timer
		if (timer) state.timerOffset = Math.floor(Date.now() / 1000) - (timer.startedAt + timer.elapsed)
	} catch (e) {
		// hors connexion
	}
}

/** Notifications Nextcloud de l'application */
export async function loadNotifications() {
	try {
		const res = await axios.get(generateOcsUrl('apps/notifications/api/v2/notifications'), { headers: { 'OCS-APIRequest': 'true' }, params: { format: 'json' } })
		const list = (res.data?.ocs?.data || []).filter((n) => n.app === 'gestionprojets')
		state.unread = list.length
		return list
	} catch (e) {
		return null
	}
}

export async function dismissNotification(id) {
	await axios.delete(generateOcsUrl('apps/notifications/api/v2/notifications/{id}', { id }), { headers: { 'OCS-APIRequest': 'true' } })
}

/** Lien d'une notification vers l'écran mobile */
export function notificationRoute(n) {
	const rich = n.subjectRichParameters || {}
	if (n.object_type === 'task' || n.object_type === 'request') return '/task/' + n.object_id
	if (rich.task?.id) return '/task/' + rich.task.id
	if (n.object_type === 'project') return '/project/' + n.object_id
	if (n.object_type === 'timesheet') return '/me'
	if (rich.project?.id) return '/project/' + rich.project.id
	return '/'
}

export const isStandalone = () => window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true
export const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
