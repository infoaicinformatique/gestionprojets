import { generateUrl } from '@nextcloud/router'
import { store } from '../store/index.js'

/**
 * Lien d'écriture d'un e-mail : éditeur de l'application Mail de Nextcloud si elle est disponible,
 * sinon lien mailto: (client de messagerie de l'utilisateur).
 */
export function composeUrl(emails, subject = '', body = '') {
	const to = [].concat(emails).filter(Boolean).join(',')
	if (store.config.mailEnabled) {
		const q = new URLSearchParams()
		if (to) q.set('to', to)
		if (subject) q.set('subject', subject)
		if (body) q.set('body', body)
		return generateUrl('/apps/mail/mailto') + '?' + q.toString()
	}
	const q = new URLSearchParams()
	if (subject) q.set('subject', subject)
	if (body) q.set('body', body)
	return 'mailto:' + encodeURIComponent(to).replace(/%2C/g, ',') + (q.toString() ? '?' + q.toString().replace(/\+/g, '%20') : '')
}

export const projectSubject = (project) => (project.code ? '[' + project.code + '] ' : '') + project.name
