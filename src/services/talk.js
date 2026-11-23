import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

/**
 * Intégration Talk côté navigateur (session de l'utilisateur, qui est modérateur de la conversation du projet).
 */
const ocs = (path) => generateOcsUrl('/apps/spreed/api' + path)
const headers = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/**
 * Active le bot « Gestion de projets » dans la conversation.
 */
export async function enableBot(token, botName) {
	const bots = (await axios.get(ocs(`/v1/bot/${token}`), { headers })).data.ocs.data
	const bot = bots.find((b) => b.name === botName)
	if (!bot) return false
	if (bot.state !== 1) {
		await axios.post(ocs(`/v1/bot/${token}/${bot.id}`), {}, { headers })
	}
	return true
}

/**
 * Ajoute les membres du projet (utilisateurs et groupes) comme participants de la conversation.
 */
export async function syncParticipants(token, members) {
	const current = (await axios.get(ocs(`/v4/room/${token}/participants`), { headers, params: { includeStatus: false } })).data.ocs.data
	const present = new Set(current.map((p) => p.actorType + ':' + p.actorId))
	let added = 0
	for (const m of members) {
		const key = (m.type === 'group' ? 'groups' : 'users') + ':' + m.principal
		if (present.has(key)) continue
		try {
			await axios.post(ocs(`/v4/room/${token}/participants`), { newParticipant: m.principal, source: m.type === 'group' ? 'groups' : 'users' }, { headers })
			added++
		} catch (e) {
			// utilisateur désactivé, déjà présent… : sans gravité
		}
	}
	return added
}
