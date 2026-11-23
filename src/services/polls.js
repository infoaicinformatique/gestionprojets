import axios from '@nextcloud/axios'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'

/**
 * Intégration Polls (API OCS v1.0, session de l'utilisateur) : sondage du projet partagé avec l'équipe.
 * Le lien du projet est placé dans la description : c'est ce qui rattache le sondage au projet.
 */
const url = (path) => generateOcsUrl('apps/polls/api/v1.0' + path)
const headers = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const data = (r) => r.data.ocs.data
const post = (p, d) => axios.post(url(p), d, { headers }).then(data)
const put = (p, d) => axios.put(url(p), d, { headers }).then(data)

/**
 * @param {object} project projet (id, name, members)
 * @param {{type: 'date'|'text', title: string, description: string, options: Array, expire: number|null}} poll
 *   options : pour un sondage de dates, des horodatages (secondes) ; sinon des textes
 * @return {Promise<{id: number, url: string, invited: number}>}
 */
export async function createProjectPoll(project, { type, title, description, options, duration, expire }) {
	const created = await post('/poll', { type: type === 'date' ? 'datePoll' : 'textPoll', title })
	const id = created.poll.id
	const link = window.location.origin + generateUrl('/apps/gestionprojets/projects/{id}', { id: project.id })
	await put(`/poll/${id}`, {
		pollConfiguration: {
			description: (description ? description.trim() + '\n\n' : '') + `Projet : [${project.name}](${link})`,
			allowMaybe: true,
			expire: expire || 0,
		},
	})
	for (const o of options) {
		await post(`/poll/${id}/option`, { option: type === 'date' ? { timestamp: o, duration: duration || 0 } : { text: o } })
	}
	let invited = 0
	for (const m of project.members) {
		if (m.type === 'user' && m.principal === project.myUid) continue
		try {
			const res = await post(`/poll/${id}/share/${m.type === 'group' ? 'group' : 'user'}`, { userId: m.principal })
			// Invitation : notification et e-mail de Polls
			await put(`/share/${res.share.token}/invite`).catch(() => {})
			invited++
		} catch (e) {
			// Partage impossible (groupe inconnu de Polls…) : on continue
		}
	}
	return { id, url: generateUrl('/apps/polls/vote/{id}', { id }), invited }
}
