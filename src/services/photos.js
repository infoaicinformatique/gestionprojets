import axios from '@nextcloud/axios'
import { generateRemoteUrl } from '@nextcloud/router'
import { getCurrentUser } from '@nextcloud/auth'

/**
 * Intégration Photos : album collaboratif du projet (WebDAV « photos »), partagé avec l'équipe.
 */
const uid = () => getCurrentUser().uid
const albumUrl = (name) => generateRemoteUrl(`dav/photos/${encodeURIComponent(uid())}/albums/${encodeURIComponent(name)}`)

export const albumName = (project) => ('Projet - ' + project.name).replace(/[/\\]+/g, '-').slice(0, 100)

/**
 * Identifiants des fichiers déjà présents dans l'album, ou null si l'album n'existe pas.
 */
async function albumFileIds(name) {
	try {
		const { data } = await axios({
			method: 'PROPFIND',
			url: albumUrl(name),
			headers: { Depth: '1', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		return new Set([...String(data).matchAll(/<oc:fileid>(\d+)<\/oc:fileid>/g)].map((m) => Number(m[1])))
	} catch (e) {
		if (e?.response?.status === 404) return null
		throw e
	}
}

export async function createAlbum(project) {
	const name = albumName(project)
	if (await albumFileIds(name) === null) {
		await axios({ method: 'MKCOL', url: albumUrl(name) })
	}
	await setCollaborators(name, project.members.filter((m) => !(m.type === 'user' && m.principal === uid())))
	return name
}

export async function setCollaborators(name, members) {
	const collaborators = members.map((m) => ({ id: m.principal, type: m.type === 'group' ? 1 : 0 }))
	const body = '<?xml version="1.0"?><d:propertyupdate xmlns:d="DAV:" xmlns:nc="http://nextcloud.org/ns"><d:set><d:prop>'
		+ '<nc:collaborators>' + JSON.stringify(collaborators).replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</nc:collaborators>'
		+ '</d:prop></d:set></d:propertyupdate>'
	await axios({ method: 'PROPPATCH', url: albumUrl(name), data: body, headers: { 'Content-Type': 'application/xml' } })
}

/**
 * Ajoute à l'album les images jointes au projet (déjà présentes : ignorées).
 * Photos n'accepte que les fichiers dont l'utilisateur est propriétaire.
 */
export async function addImages(name, attachments) {
	let added = 0
	const existing = (await albumFileIds(name)) || new Set()
	for (const a of attachments) {
		if (!a.path || !(a.mimetype || '').startsWith('image/') || existing.has(a.fileId)) continue
		const source = generateRemoteUrl(`dav/files/${encodeURIComponent(uid())}`) + a.path.split('/').map(encodeURIComponent).join('/')
		try {
			await axios({
				method: 'COPY',
				url: source,
				headers: { Destination: albumUrl(name) + '/' + encodeURIComponent(a.fileName), Overwrite: 'F' },
			})
			added++
		} catch (e) {
			// 409 : fichier d'un autre utilisateur ou déjà présent sous un autre nom
		}
	}
	return added
}
