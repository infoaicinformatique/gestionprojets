/**
 * Portail client : page publique ouverte par un lien secret, sans compte.
 */
import './publicPath.js'
import Vue from 'vue'
import { translate, translatePlural } from '@nextcloud/l10n'
import PortalApp from './portal/PortalApp.vue'

Vue.mixin({ methods: { t: translate, n: translatePlural } })

const el = document.getElementById('gestionprojets-portal')
if (el) {
	new Vue({ render: (h) => h(PortalApp) }).$mount(el)
}
