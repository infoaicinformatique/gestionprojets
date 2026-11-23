import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

/**
 * Intégration avec l'application Collectives (et ses équipes / Teams) via leurs API OCS,
 * avec la session de l'utilisateur.
 */
const coll = (path) => generateOcsUrl('/apps/collectives/api/v1.0' + path)
const circles = (path) => generateOcsUrl('/apps/circles' + path)
const headers = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const data = (r) => r.data.ocs.data

export const collectivePath = (c) => (c.slug ? c.slug + '-' + c.id : c.name)

export async function listCollectives() {
	return data(await axios.get(coll('/collectives'), { headers })).collectives || []
}

/**
 * Ajoute les membres du projet à l'équipe (Teams) du collectif.
 */
export async function addMembers(circleId, members) {
	const list = members.map((m) => ({ id: m.principal, type: m.type === 'group' ? 2 : 1 }))
	if (!list.length) return
	try {
		await axios.post(circles(`/circles/${circleId}/members/multi`), { members: list }, { headers })
	} catch (e) {
		// Repli : un par un (un membre déjà présent fait échouer l'ajout groupé)
		for (const m of list) {
			await axios.post(circles(`/circles/${circleId}/members`), { userId: m.id, type: m.type }, { headers }).catch(() => {})
		}
	}
}

/**
 * Crée le collectif du projet, y ajoute l'équipe et les pages de départ.
 */
export async function createForProject(project, pageTitles = []) {
	let collective = null
	const base = project.name.slice(0, 100)
	for (const name of [base, base + ' (projet)', base + ' ' + project.id]) {
		try {
			collective = data(await axios.post(coll('/collectives'), { name, emoji: '📁' }, { headers })).collective
			break
		} catch (e) {
			if (e?.response?.status !== 400) throw e // nom déjà pris : on essaie le suivant
		}
	}
	if (!collective) throw new Error('Nom de collectif indisponible')
	await addMembers(collective.circleId, project.members.filter((m) => m.principal !== project.ownerId))
	if (pageTitles.length) {
		const pages = data(await axios.get(coll(`/collectives/${collective.id}/pages`), { headers })).pages || []
		const root = pages.find((p) => p.parentId === 0) || pages[0]
		if (root) {
			for (const title of pageTitles) {
				await axios.post(coll(`/collectives/${collective.id}/pages/${root.id}`), { title }, { headers }).catch(() => {})
			}
		}
	}
	return collective
}
