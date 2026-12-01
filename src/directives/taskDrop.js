/**
 * Glisser-déposer de fichiers (depuis l'ordinateur) directement sur une tâche : ligne de la liste, carte Kanban,
 * panneau de la tâche… Les fichiers sont joints à la tâche sans passer par l'onglet « Fichiers ».
 *
 *   <tr v-task-drop="canEdit ? task : null">
 *
 * Les glisser-déposer internes (réorganisation des tâches, cartes Kanban) ne sont pas concernés : seuls les
 * fichiers venant du système déclenchent l'envoi.
 */
import { showError, showSuccess, showInfo } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import { api, errorMessage } from '../services/api.js'

export const hasFiles = (e) => Array.from(e.dataTransfer?.types || []).includes('Files')

/** Envoie des fichiers sur une tâche et prévient le reste de l'interface */
export async function uploadToTask(task, files) {
	if (!task || !files.length) return []
	const notice = showInfo(n('gestionprojets', 'Envoi de {n} fichier sur « {task} »…', 'Envoi de {n} fichiers sur « {task} »…', files.length, { n: files.length, task: task.title }), { timeout: -1 })
	try {
		const added = await api.uploadAttachments(task.projectId, task.id, files, () => {})
		const count = Array.isArray(added) ? added.length : files.length
		if (typeof task.attachmentCount === 'number') task.attachmentCount += count
		emit('gestionprojets:attachments-changed', { taskId: task.id, projectId: task.projectId })
		showSuccess(n('gestionprojets', '{n} fichier joint à « {task} »', '{n} fichiers joints à « {task} »', count, { n: count, task: task.title }))
		return added
	} catch (e) {
		showError(errorMessage(e, t('gestionprojets', 'Envoi impossible')))
		return []
	} finally {
		notice?.hideToast?.()
	}
}

const state = new WeakMap()

function bind(el, binding) {
	const s = state.get(el) || { depth: 0 }
	s.task = binding.value || null
	if (s.handlers) {
		state.set(el, s)
		return
	}
	const over = (on) => el.classList.toggle('gp-filedrop--over', on)
	s.handlers = {
		dragenter(e) {
			if (!s.task || e.defaultPrevented || !hasFiles(e)) return
			e.preventDefault()
			s.depth++
			over(true)
		},
		dragover(e) {
			if (!s.task || e.defaultPrevented || !hasFiles(e)) return
			e.preventDefault()
			e.dataTransfer.dropEffect = 'copy'
		},
		dragleave(e) {
			if (!s.task || !hasFiles(e)) return
			s.depth = Math.max(0, s.depth - 1)
			if (s.depth === 0) over(false)
		},
		drop(e) {
			s.depth = 0
			over(false)
			// Déjà pris en charge par une zone plus précise (liste des fichiers de la tâche)
			if (!s.task || e.defaultPrevented || !hasFiles(e)) return
			e.preventDefault()
			e.stopPropagation()
			uploadToTask(s.task, Array.from(e.dataTransfer.files || []))
		},
	}
	for (const [name, fn] of Object.entries(s.handlers)) el.addEventListener(name, fn)
	el.classList.add('gp-filedrop')
	// v-task-drop.label : message affiché par-dessus la zone pendant le survol
	if (binding.modifiers?.label) {
		el.classList.add('gp-filedrop--label')
		el.dataset.dropLabel = t('gestionprojets', 'Déposez les fichiers pour les joindre à la tâche')
	}
	state.set(el, s)
}

export default {
	bind,
	update: bind,
	unbind(el) {
		const s = state.get(el)
		if (s?.handlers) {
			for (const [name, fn] of Object.entries(s.handlers)) el.removeEventListener(name, fn)
		}
		state.delete(el)
	},
}
