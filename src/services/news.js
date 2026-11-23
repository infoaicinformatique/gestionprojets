import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Intégration News (API v1-3, session de l'utilisateur). Les abonnements de News sont personnels :
 * chacun suit la veille du projet dans son propre dossier « Projet - <nom> ».
 */
const url = (path) => generateUrl('/apps/news/api/v1-3' + path)
const get = (p, params) => axios.get(url(p), { params }).then((r) => r.data)
const post = (p, d) => axios.post(url(p), d).then((r) => r.data)

export const newsFolderName = (project) => ('Projet - ' + project.name).slice(0, 100)

/**
 * Dossier News du projet de l'utilisateur (null s'il ne suit pas encore la veille).
 */
export async function findFolder(project) {
	const { folders } = await get('/folders')
	return folders.find((f) => f.name === newsFolderName(project)) || null
}

/**
 * Crée le dossier si besoin et abonne l'utilisateur aux flux du projet qu'il ne suit pas encore.
 *
 * @return {Promise<{folderId: number, added: number, failed: string[]}>}
 */
export async function follow(project) {
	let folder = await findFolder(project)
	if (!folder) {
		folder = (await post('/folders', { name: newsFolderName(project) })).folders[0]
	}
	const { feeds } = await get('/feeds')
	const mine = new Set(feeds.filter((f) => f.folderId === folder.id).map((f) => normalize(f.url)))
	let added = 0
	const failed = []
	for (const f of project.newsFeeds || []) {
		if (mine.has(normalize(f.url))) continue
		try {
			await post('/feeds', { url: f.url, folderId: folder.id })
			added++
		} catch (e) {
			// 409 : déjà suivi ailleurs dans News ; sinon flux illisible
			if (e?.response?.status !== 409) failed.push(f.url)
		}
	}
	return { folderId: folder.id, added, failed }
}

/** Derniers articles du dossier (lus compris), du plus récent au plus ancien */
export async function latestItems(folderId, count = 8) {
	const [{ items }, { feeds }] = await Promise.all([
		get('/items', { type: 1, id: folderId, getRead: true, batchSize: count }),
		get('/feeds'),
	])
	const byId = Object.fromEntries(feeds.map((f) => [f.id, f]))
	return items
		.map((i) => ({ ...i, feedTitle: byId[i.feedId]?.title || '', faviconLink: byId[i.feedId]?.faviconLink || null }))
		.sort((a, b) => b.pubDate - a.pubDate)
}

export const markRead = (itemId) => post(`/items/${itemId}/read`).catch(() => {})

export const newsAppUrl = (folderId) => generateUrl('/apps/news/#/folder/{id}', { id: folderId })

function normalize(u) {
	return String(u || '').trim().replace(/\/+$/, '').toLowerCase()
}
