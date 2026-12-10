import Vue from 'vue'
import { loadState } from '@nextcloud/initial-state'
import { showError } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'

const config = loadState('gestionprojets', 'config', {
	canCreateProjects: true,
	canManageResources: true,
	currency: 'EUR',
	hoursPerDay: 7,
	workingDays: [1, 2, 3, 4, 5],
	talkEnabled: false,
})

/**
 * Store réactif minimal partagé par toute l'application.
 */
export const store = Vue.observable({
	config,
	projects: [],
	projectsLoaded: false,
	/** Classement personnel des projets (dossiers, ordre), voir utils/projectLayout.js */
	layout: [],
	/** Dossiers d'équipe : { folders: [{ id, name, projects }], canManage } */
	sharedFolders: { folders: [], canManage: false },
	project: null,
	tasks: [],
	dependencies: [],
	critical: [],
	float: {},
	resources: [],
	loadingTasks: false,
	sidebarTaskId: null,
	// Chronomètre en cours de l'utilisateur ({taskId, taskTitle, projectId, projectName, startedAt, elapsed}) ou null
	timer: null,
	// Décalage entre l'horloge du serveur et celle du navigateur (secondes)
	timerOffset: 0,
	// Arrêt demandé alors que la durée doit être confirmée (chronomètre oublié)
	timerConfirm: false,
	// Absences de l'équipe (J-30 à J+365), pour signaler les affectations pendant une absence
	absences: [],
	absencesLoaded: false,
	// Incrémenté à chaque modification pour rafraîchir les vues dépendantes (timeline, stats…)
	revision: 0,
})

const touch = () => { store.revision++ }

export const getters = {
	taskById: (id) => store.tasks.find((t) => t.id === id) || null,
	children: (parentId) => store.tasks.filter((t) => (t.parentId || null) === (parentId || null)),
	hasChildren: (id) => store.tasks.some((t) => t.parentId === id),
	labelById: (id) => (store.project?.labels || []).find((l) => l.id === id) || null,
	canEdit: () => ['manager', 'member'].includes(store.project?.role) && !store.project?.archived,
	canManage: () => store.project?.role === 'manager',
	/** Liste à plat ordonnée en arbre (parents puis enfants) avec niveau d'indentation */
	tree: () => {
		const byParent = {}
		for (const t of store.tasks) {
			const key = t.parentId || 0
			;(byParent[key] = byParent[key] || []).push(t)
		}
		for (const k in byParent) {
			byParent[k].sort((a, b) => (a.sortOrder - b.sortOrder) || (a.id - b.id))
		}
		const out = []
		const ids = new Set(store.tasks.map((t) => t.id))
		const walk = (parentId, level, path) => {
			for (const t of byParent[parentId] || []) {
				if (path.has(t.id)) continue
				out.push({ task: t, level })
				walk(t.id, level + 1, new Set([...path, t.id]))
			}
		}
		walk(0, 0, new Set())
		// Tâches orphelines (parent supprimé)
		for (const t of store.tasks) {
			if (t.parentId && !ids.has(t.parentId) && !out.find((o) => o.task.id === t.id)) {
				out.push({ task: t, level: 0 })
			}
		}
		return out
	},
}

const handle = async (promise, message) => {
	try {
		return await promise
	} catch (e) {
		showError(errorMessage(e, message))
		throw e
	}
}

export const actions = {
	async loadProjects() {
		store.projects = await handle(api.listProjects(), 'Impossible de charger les projets')
		store.projectsLoaded = true
	},

	async loadProject(id) {
		if (store.project?.id !== id) {
			store.project = null
			store.tasks = []
			store.dependencies = []
		}
		const [project] = await Promise.all([
			handle(api.getProject(id), 'Projet introuvable'),
			actions.loadTasks(id),
		])
		store.project = project
		return project
	},

	async refreshProject() {
		if (!store.project) return
		store.project = await handle(api.getProject(store.project.id))
	},

	async loadTasks(projectId) {
		store.loadingTasks = true
		try {
			const data = await handle(api.listTasks(projectId), 'Impossible de charger les tâches')
			store.tasks = data.tasks
			store.dependencies = data.dependencies
			store.critical = data.critical
			store.float = data.float || {}
		} finally {
			store.loadingTasks = false
		}
	},

	async createProject(data) {
		const project = await handle(api.createProject(data), 'Création du projet impossible')
		await actions.loadProjects()
		return project
	},

	async createFromTemplate(templateId, data) {
		const project = await handle(api.projectFromTemplate(templateId, data), 'Création du projet impossible')
		await actions.loadProjects()
		return project
	},

	async updateProject(data) {
		const project = await handle(api.updateProject(store.project.id, data), 'Enregistrement impossible')
		store.project = project
		const idx = store.projects.findIndex((p) => p.id === project.id)
		if (idx >= 0) {
			store.projects.splice(idx, 1, { ...store.projects[idx], ...project })
		}
		touch()
		return project
	},

	async deleteProject(id) {
		await handle(api.deleteProject(id), 'Suppression impossible')
		store.projects = store.projects.filter((p) => p.id !== id)
		if (store.project?.id === id) {
			store.project = null
		}
	},

	async createTask(data) {
		const task = await handle(api.createTask(store.project.id, data), 'Création de la tâche impossible')
		// Rechargement complet : les parents peuvent avoir changé (cumul des dates)
		await actions.loadTasks(store.project.id)
		touch()
		return task
	},

	/**
	 * Mise à jour optimiste d'une tâche puis synchronisation avec le serveur.
	 */
	async updateTask(id, data, { reload = null } = {}) {
		const idx = store.tasks.findIndex((t) => t.id === id)
		const previous = idx >= 0 ? { ...store.tasks[idx] } : null
		if (idx >= 0) {
			const optimistic = { ...store.tasks[idx], ...data }
			delete optimistic.assignees
			store.tasks.splice(idx, 1, { ...store.tasks[idx], ...optimistic, assignees: store.tasks[idx].assignees })
		}
		try {
			const result = await api.updateTask(id, data)
			const needsReload = reload ?? (Object.keys(result.shifted || {}).length > 0
				|| ['startDate', 'endDate', 'progress', 'status', 'parentId', 'estimatedHours'].some((k) => k in data))
			if (needsReload) {
				await actions.loadTasks(store.project.id)
			} else {
				const i = store.tasks.findIndex((t) => t.id === id)
				if (i >= 0) store.tasks.splice(i, 1, { ...store.tasks[i], ...result.task })
			}
			touch()
			return result
		} catch (e) {
			if (previous && idx >= 0) store.tasks.splice(idx, 1, previous)
			showError(errorMessage(e, 'Enregistrement impossible'))
			throw e
		}
	},

	async deleteTask(id) {
		await handle(api.deleteTask(id), 'Suppression impossible')
		if (store.sidebarTaskId === id) store.sidebarTaskId = null
		await actions.loadTasks(store.project.id)
		touch()
	},

	/**
	 * Modification groupée ; renvoie {updated, errors} (les tâches refusées sont listées, les autres sont modifiées).
	 */
	async bulk(taskIds, action, value = {}) {
		const result = await handle(api.bulkTasks(store.project.id, taskIds, action, value), 'Modification groupée impossible')
		await actions.loadTasks(store.project.id)
		touch()
		return result
	},

	async loadAbsences(force = false) {
		if (store.absencesLoaded && !force) return store.absences
		const today = new Date().toISOString().slice(0, 10)
		const shift = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10)
		try {
			store.absences = await api.listAbsences(shift(-30), shift(365))
			store.absencesLoaded = true
		} catch (e) {
			store.absences = []
		}
		return store.absences || today
	},

	async loadTimer() {
		try {
			const { timer } = await api.getTimer()
			actions.setTimer(timer)
		} catch (e) {
			// chronomètre indisponible : pas bloquant
		}
	},

	setTimer(timer) {
		store.timer = timer
		if (timer) {
			store.timerOffset = Math.floor(Date.now() / 1000) - (timer.startedAt + timer.elapsed)
		}
	},

	/** Démarre le chronomètre ; renvoie le résultat de l'arrêt du précédent (autre tâche) s'il y en avait un */
	async startTimer(taskId) {
		const { timer, stopped } = await handle(api.startTimer(taskId), 'Démarrage du chronomètre impossible')
		actions.setTimer(timer)
		if (stopped?.status === 'recorded' && store.project) {
			await actions.loadTasks(store.project.id)
		}
		return stopped
	},

	async stopTimer(data = {}) {
		const result = await handle(api.stopTimer(data), 'Arrêt du chronomètre impossible')
		if (result.status !== 'confirm') {
			store.timer = null
		}
		if (result.status === 'recorded' && store.project) {
			await actions.loadTasks(store.project.id)
			touch()
		}
		return result
	},

	async reorder(items) {
		const data = await handle(api.reorderTasks(store.project.id, items), 'Déplacement impossible')
		store.tasks = data.tasks
		store.dependencies = data.dependencies
		store.critical = data.critical
		touch()
	},

	async addDependency(predecessorId, successorId, type = 'FS', lagDays = 0) {
		await handle(api.addDependency(store.project.id, { predecessorId, successorId, type, lagDays }), 'Ajout de la dépendance impossible')
		await actions.loadTasks(store.project.id)
		touch()
	},

	async updateDependency(depId, data) {
		await handle(api.updateDependency(depId, data), 'Modification impossible')
		await actions.loadTasks(store.project.id)
		touch()
	},

	async deleteDependency(depId) {
		await handle(api.deleteDependency(depId), 'Suppression impossible')
		store.dependencies = store.dependencies.filter((d) => d.id !== depId)
		await actions.loadTasks(store.project.id)
		touch()
	},

	async loadResources() {
		store.resources = await handle(api.listResources(), 'Impossible de charger les ressources')
		return store.resources
	},

	openTask(id) {
		store.sidebarTaskId = id
	},

	closeTask() {
		store.sidebarTaskId = null
	},

	touch,
}
