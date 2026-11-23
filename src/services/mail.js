import { generateUrl } from '@nextcloud/router'
import { store } from '../store/index.js'

/**
 * Lien d'écriture d'un e-mail : webmail Exchange (application « webmail ») s'il est installé, sinon éditeur de
 * l'application Mail de Nextcloud, sinon lien mailto: (client de messagerie de l'utilisateur).
 */
export function composeUrl(emails, subject = '', body = '') {
	const to = [].concat(emails).filter(Boolean).join(',')
	if (store.config.webmailEnabled) {
		// Le webmail ouvre un nouveau message à partir d'une adresse mailto: (?mailto=mailto:…)
		return generateUrl('/apps/webmail/') + '?' + new URLSearchParams({ mailto: mailtoUri(to, subject, body) }).toString()
	}
	if (store.config.mailEnabled) {
		const q = new URLSearchParams()
		if (to) q.set('to', to)
		if (subject) q.set('subject', subject)
		if (body) q.set('body', body)
		return generateUrl('/apps/mail/mailto') + '?' + q.toString()
	}
	return mailtoUri(to, subject, body)
}

function mailtoUri(to, subject, body) {
	const q = new URLSearchParams()
	if (subject) q.set('subject', subject)
	if (body) q.set('body', body)
	return 'mailto:' + encodeURIComponent(to).replace(/%2C/g, ',') + (q.toString() ? '?' + q.toString().replace(/\+/g, '%20') : '')
}

export const projectSubject = (project) => (project.code ? '[' + project.code + '] ' : '') + project.name
