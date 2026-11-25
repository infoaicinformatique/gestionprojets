import './publicPath.js'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/**
 * Intégration Talk : « Créer une tâche de projet » dans le menu « ⋯ » de chaque message.
 * Le projet relié à la conversation est proposé d'abord.
 */
function messageText({ message, messageParameters }) {
	let text = message || ''
	for (const [key, param] of Object.entries(messageParameters || {})) {
		const label = param.type === 'user' ? '@' + param.id : (param.name || '')
		text = text.split('{' + key + '}').join(label)
	}
	return text
}

function register() {
	if (!window.OCA?.Talk?.registerMessageAction) return false
	window.OCA.Talk.registerMessageAction({
		label: t('gestionprojets', 'Créer une tâche de projet'),
		icon: 'icon-checkmark',
		async callback({ message: msg, metadata }) {
			const text = messageText(msg).trim()
			const token = msg.token || metadata?.token || null
			const link = window.location.origin + generateUrl('/call/{token}', { token }) + '#message_' + msg.id
			const quote = text.split('\n').map((l) => '> ' + l).join('\n')
			const { openProjectDialog } = await import(/* webpackChunkName: "integrations" */ './integrations/mount.js')
			openProjectDialog({
				mode: 'task',
				heading: t('gestionprojets', 'Créer une tâche de projet'),
				intro: t('gestionprojets', 'Message de {author} dans « {room} »', { author: msg.actorDisplayName || '', room: metadata?.name || '' }),
				defaultTitle: text.split('\n')[0].slice(0, 200),
				defaultDescription: quote + '\n\n— ' + (msg.actorDisplayName || '') + ', [message Talk](' + link + ')',
				talkToken: token,
			})
		},
	})
	return true
}

// Talk déclare son API après son propre chargement
if (!register()) {
	const timer = setInterval(() => { if (register()) clearInterval(timer) }, 500)
	setTimeout(() => clearInterval(timer), 30000)
}
