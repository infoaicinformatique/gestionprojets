import './publicPath.js'
import Vue from 'vue'
import { translate, translatePlural } from '@nextcloud/l10n'
import AdminSettings from './views/AdminSettings.vue'

import '@nextcloud/dialogs/style.css'

Vue.mixin({ methods: { t: translate, n: translatePlural } })

export default new Vue({
	el: '#gestionprojets-admin-settings',
	render: (h) => h(AdminSettings),
})
