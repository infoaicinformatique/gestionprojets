import './publicPath.js'
import Vue from 'vue'
import { translate, translatePlural } from '@nextcloud/l10n'
import PersonalSettings from './views/PersonalSettings.vue'

import '@nextcloud/dialogs/style.css'

Vue.mixin({ methods: { t: translate, n: translatePlural } })

export default new Vue({
	el: '#gestionprojets-personal-settings',
	render: (h) => h(PersonalSettings),
})
