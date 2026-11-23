import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

/**
 * Intégration avec l'application Formulaires (API OCS v3, session de l'utilisateur).
 */
const url = (path) => generateOcsUrl('/apps/forms/api/v3' + path)
const headers = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const data = (r) => r.data.ocs.data

export async function listForms() {
	return data(await axios.get(url('/forms'), { headers }))
}

const PRIORITIES = ['Basse', 'Normale', 'Haute', 'Critique']

/**
 * Crée le formulaire de demandes du projet : chaque réponse deviendra une tâche du projet.
 */
export async function createRequestForm(project) {
	const form = data(await axios.post(url('/forms'), {}, { headers }))
	await axios.patch(url(`/forms/${form.id}`), {
		keyValuePairs: {
			title: 'Demandes – ' + project.name,
			description: 'Chaque réponse crée une tâche dans le projet « ' + project.name + ' ».',
			submitMultiple: true,
		},
	}, { headers })
	const question = async (type, text, required = false, options = null) => {
		const q = data(await axios.post(url(`/forms/${form.id}/questions`), { type, text }, { headers }))
		if (required) {
			await axios.patch(url(`/forms/${form.id}/questions/${q.id}`), { keyValuePairs: { isRequired: true } }, { headers })
		}
		if (options) {
			await axios.post(url(`/forms/${form.id}/questions/${q.id}/options`), { optionTexts: options }, { headers })
		}
		return q
	}
	await question('short', 'Objet de la demande', true)
	await question('long', 'Description')
	await question('multiple_unique', 'Priorité', false, PRIORITIES)
	await question('date', 'Échéance souhaitée')
	await shareWithMembers(form.id, project.members.filter((m) => !(m.type === 'user' && m.principal === project.ownerId)))
	return form
}

/**
 * Partage le formulaire (droit de répondre) avec les membres du projet.
 */
export async function shareWithMembers(formId, members) {
	for (const m of members) {
		await axios.post(url(`/forms/${formId}/shares`), {
			shareType: m.type === 'group' ? 1 : 0,
			shareWith: m.principal,
			permissions: ['submit'],
		}, { headers }).catch(() => {})
	}
}
