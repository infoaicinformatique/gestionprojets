import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { getCurrentUser } from '@nextcloud/auth'

/**
 * Intégration Bookmarks (session de l'utilisateur) : dossier de signets du projet,
 * partagé avec l'équipe (utilisateurs et groupes), lecture seule pour les lecteurs.
 */
// Routes internes de Bookmarks (session du navigateur ; l'API REST publique attend une authentification HTTP)
const url = (path) => generateUrl('/apps/bookmarks' + path)
const check = (r) => {
	if (r.data?.status === 'error') throw new Error((r.data.data || []).join(' ') || 'Erreur Bookmarks')
	return r.data
}
const get = (p, params) => axios.get(url(p), { params }).then(check)
const post = (p, d) => axios.post(url(p), d).then(check)
const del = (p) => axios.delete(url(p)).then(check)

export const folderName = (project) => ('Projet - ' + project.name).slice(0, 200)

export async function createFolder(project) {
	const res = await post('/folder', { title: folderName(project), parent_folder: -1 })
	return res.item.id
}

/**
 * Partage le dossier avec les membres du projet qui ne l'ont pas encore (écriture sauf pour les lecteurs).
 *
 * @return {Promise<number>} nombre de partages ajoutés
 */
export async function shareWithTeam(folderId, members) {
	const existing = (await get(`/folder/${folderId}/shares`)).data || []
	const key = (type, id) => type + ':' + id
	const done = new Set(existing.map((s) => key(s.type, s.participant)))
	const me = getCurrentUser()?.uid
	let added = 0
	for (const m of members) {
		const type = m.type === 'group' ? 1 : 0
		if (type === 0 && m.principal === me) continue
		if (done.has(key(type, m.principal))) continue
		await post(`/folder/${folderId}/shares`, { participant: m.principal, type, canWrite: m.role !== 'viewer', canShare: false })
		added++
	}
	return added
}

export async function listBookmarks(folderId) {
	const res = await get('/bookmark', { folder: folderId, limit: 300, sortby: 'title' })
	return res.data || []
}

export function addBookmark(folderId, { link, title, description }) {
	return post('/bookmark', { url: link, title: title || undefined, description: description || '', folders: [folderId] }).then((r) => r.item)
}

export const removeBookmark = (folderId, bookmarkId) => del(`/folder/${folderId}/bookmarks/${bookmarkId}`)

export const faviconUrl = (bookmarkId) => url(`/bookmark/${bookmarkId}/favicon`)
