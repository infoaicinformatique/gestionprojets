import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Intégration avec l'application Notes (API v1, session de l'utilisateur).
 * Les notes d'un projet sont rangées dans la catégorie « Projets/<nom du projet> » de l'utilisateur.
 */
const url = (path) => generateUrl('/apps/notes/api/v1' + path)
const headers = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

export const projectCategory = (project) => 'Projets/' + project.name.replace(/[/\\]+/g, '-').trim()
export const noteUrl = (id) => generateUrl('/apps/notes/note/{id}', { id })

export async function listNotes(project) {
	const notes = (await axios.get(url('/notes'), { headers, params: { category: projectCategory(project) } })).data
	return notes.sort((a, b) => b.modified - a.modified)
}

export async function createNote(project, title, content) {
	return (await axios.post(url('/notes'), { title, content, category: projectCategory(project) }, { headers })).data
}

export async function updateNote(id, content) {
	return (await axios.put(url(`/notes/${id}`), { content }, { headers })).data
}

/**
 * Modèle de compte rendu de réunion.
 */
export function meetingTemplate(project, participants) {
	const today = new Date().toLocaleDateString('fr-FR')
	const link = window.location.origin + generateUrl('/apps/gestionprojets/projects/{id}', { id: project.id })
	return `# Réunion — ${project.name} — ${today}

**Participants :** ${participants.join(', ')}
**Projet :** [${project.name}](${link})

## Ordre du jour

- 

## Points abordés

- 

## Décisions

- 

## Actions

- [ ] Action à réaliser @identifiant ${today}
`
}

const ACTION = /^(\s*[-*+]\s+)\[ \]\s+(.+?)\s*$/
const DATE_FR = /\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/
const DATE_ISO = /\b(\d{4})-(\d{2})-(\d{2})\b/
const MENTION = /(^|\s)@([\w.\-@]+)/g

/**
 * Extrait les actions à faire (« - [ ] … ») d'une note, hors celles déjà liées à une tâche.
 *
 * @return {Array<{line: number, title: string, endDate: string|null, assignees: string[]}>}
 */
export function parseActions(content) {
	const out = []
	content.split('\n').forEach((raw, line) => {
		const m = raw.match(ACTION)
		if (!m || raw.includes('/apps/gestionprojets/projects/')) return
		let text = m[2]
		let endDate = null
		const fr = text.match(DATE_FR)
		const iso = text.match(DATE_ISO)
		if (fr) {
			endDate = `${fr[3]}-${fr[2].padStart(2, '0')}-${fr[1].padStart(2, '0')}`
			text = text.replace(DATE_FR, '')
		} else if (iso) {
			endDate = iso[0]
			text = text.replace(DATE_ISO, '')
		}
		const assignees = []
		text = text.replace(MENTION, (_, sp, uid) => { assignees.push(uid); return sp })
		const title = text.replace(/\s+/g, ' ').replace(/[\s,;:—-]+$/, '').trim()
		if (title && !/^action à réaliser$/i.test(title)) {
			out.push({ line, title, endDate, assignees })
		}
	})
	return out
}

/**
 * Ajoute le lien de la tâche créée à la fin de chaque ligne d'action convertie.
 */
export function linkActions(content, links) {
	const lines = content.split('\n')
	for (const { line, url: href, id } of links) {
		lines[line] = lines[line].replace(/\s*$/, '') + ` → [tâche #${id}](${href})`
	}
	return lines.join('\n')
}
