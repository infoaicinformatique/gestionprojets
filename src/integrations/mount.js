import Vue from 'vue'
import { translate, translatePlural } from '@nextcloud/l10n'
import ProjectTaskDialog from './ProjectTaskDialog.vue'
import '@nextcloud/dialogs/style.css'

Vue.mixin({ methods: { t: translate, n: translatePlural } })

/**
 * Ouvre la fenêtre « tâche de projet / joindre » dans la page d'une autre application.
 *
 * @return {Promise<object|null>} résultat ({url, projectId}) ou null si annulée
 */
export function openProjectDialog(props) {
	return new Promise((resolve) => {
		const el = document.createElement('div')
		document.body.appendChild(el)
		let result = null
		const vm = new Vue({
			render: (h) => h(ProjectTaskDialog, {
				props,
				on: {
					done: (r) => { result = r },
					close: () => {
						vm.$destroy()
						vm.$el.remove()
						resolve(result)
					},
				},
			}),
		}).$mount(el)
	})
}
