import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Intégration Passwords (API 1.0, session de l'utilisateur, HTTPS obligatoire).
 *
 * Les secrets ne passent que entre le navigateur et l'application Passwords ; Gestion de projets ne garde que
 * l'identifiant du mot de passe et ceux des partages.
 */
const url = (path) => generateUrl('/apps/passwords/api/1.0' + path)
let apiSession = null

async function call(method, path, data) {
	const headers = apiSession ? { 'X-API-SESSION': apiSession } : {}
	try {
		const r = await axios({ method, url: url(path), data, headers })
		if (r.headers['x-api-session']) apiSession = r.headers['x-api-session']
		return r.data
	} catch (e) {
		// Session d'API Passwords à ouvrir (comptes sans mot de passe maître : ouverture directe)
		if (e?.response?.status === 401 && !apiSession) {
			await openSession()
			return call(method, path, data)
		}
		throw e
	}
}

async function openSession() {
	const req = await axios.get(url('/session/request'))
	if (req.data && Object.keys(req.data).length) {
		throw new Error('Votre application Passwords est protégée par un mot de passe maître : ouvrez Passwords pour la déverrouiller, puis réessayez.')
	}
	const r = await axios.post(url('/session/open'), {})
	apiSession = r.headers['x-api-session'] || null
}

async function sha1(text) {
	const buf = await crypto.subtle.digest('SHA-1', new TextEncoder().encode(text))
	return [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('')
}

/** Mot de passe généré par Passwords (selon les réglages de l'utilisateur) */
export async function generatePassword() {
	const r = await call('get', '/service/password')
	return r.password
}

/**
 * Crée le mot de passe dans le coffre Passwords de l'utilisateur.
 *
 * @return {Promise<string>} identifiant du mot de passe
 */
export async function createPassword({ label, username, password, link, notes }) {
	const r = await call('post', '/password/create', {
		label, username: username || '', password, url: link || '', notes: notes || '', hash: await sha1(password), cseType: 'none',
	})
	return r.id
}

/**
 * Partage le mot de passe avec chaque utilisateur (lecture seule).
 *
 * @return {Promise<{shares: Object<string, string>, failed: string[]}>}
 */
export async function shareWith(passwordId, userIds) {
	const shares = {}
	const failed = []
	for (const uid of userIds) {
		try {
			const r = await call('post', '/share/create', { password: passwordId, receiver: uid, editable: false, shareable: false })
			shares[uid] = r.id
		} catch (e) {
			failed.push(uid)
		}
	}
	return { shares, failed }
}

/**
 * Identifiant de la copie du mot de passe dans le coffre de l'utilisateur (null si le partage n'est pas encore arrivé).
 */
export async function myPasswordId(credential) {
	if (credential.isOwner) return credential.passwordId
	if (!credential.myShareId) return null
	const list = await call('get', '/password/list')
	return list.find((p) => p.share === credential.myShareId && !p.trashed)?.id || null
}

/** Détail (dont le secret) du mot de passe, lu dans le coffre de l'utilisateur */
export const showPassword = (id) => call('post', '/password/show', { id, details: 'model' })

export const passwordsSearchUrl = (label) => generateUrl('/apps/passwords/#/search/{q}', { q: label })

export const isSecureContext = () => window.location.protocol === 'https:'
