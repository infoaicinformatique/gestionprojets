/**
 * Web-app mobile de Gestion de projets (à installer sur l'écran d'accueil du téléphone).
 */
import './publicPath.js'
import Vue from 'vue'
import VueRouter from 'vue-router'
import { translate, translatePlural } from '@nextcloud/l10n'
import MobileApp from './mobile/MobileApp.vue'
import { state, flush, loadProjects, loadTimer, loadNotifications } from './mobile/state.js'

import '@nextcloud/dialogs/style.css'

Vue.use(VueRouter)
Vue.mixin({ methods: { t: translate, n: translatePlural } })

const router = new VueRouter({
	mode: 'hash',
	routes: [
		{ path: '/', name: 'today', component: () => import('./mobile/views/Today.vue'), meta: { tab: 'today' } },
		{ path: '/projects', name: 'projects', component: () => import('./mobile/views/Projects.vue'), meta: { tab: 'projects' } },
		{ path: '/project/:id', name: 'project', component: () => import('./mobile/views/Project.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { tab: 'projects', back: true } },
		{ path: '/task/:id', name: 'task', component: () => import('./mobile/views/Task.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { back: true } },
		{ path: '/task/:id/report', name: 'report', component: () => import('./mobile/views/Report.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { back: true } },
		{ path: '/new', name: 'new', component: () => import('./mobile/views/NewTask.vue'), meta: { back: true } },
		{ path: '/scan', name: 'scan', component: () => import('./mobile/views/Scan.vue'), meta: { tab: 'scan' } },
		{ path: '/eq/:token', name: 'equipment-token', component: () => import('./mobile/views/Equipment.vue'), props: true, meta: { tab: 'scan', back: true } },
		{ path: '/equipment/:equipmentId', name: 'equipment', component: () => import('./mobile/views/Equipment.vue'), props: (r) => ({ equipmentId: Number(r.params.equipmentId) }), meta: { back: true } },
		{ path: '/alerts', name: 'alerts', component: () => import('./mobile/views/Alerts.vue'), meta: { tab: 'alerts' } },
		{ path: '/me', name: 'me', component: () => import('./mobile/views/Me.vue'), meta: { tab: 'me' } },
		{ path: '*', redirect: '/' },
	],
	scrollBehavior: (to, from, saved) => saved || { x: 0, y: 0 },
})

// Service worker : hors connexion et notifications push (portée limitée à la web-app)
if ('serviceWorker' in navigator && state.config.swUrl) {
	const scope = window.location.pathname.replace(/\/?$/, '')
	navigator.serviceWorker.register(state.config.swUrl, { scope }).catch((e) => console.warn('Service worker non enregistré', e))
	navigator.serviceWorker.addEventListener('message', (event) => {
		if (event.data?.type === 'navigate' && event.data.url) {
			const hash = event.data.url.split('#')[1]
			if (hash) router.push(hash).catch(() => {})
		}
	})
}

loadProjects()
loadTimer()
loadNotifications()
flush()
document.addEventListener('visibilitychange', () => {
	if (document.visibilityState === 'visible') {
		flush()
		loadTimer()
		loadNotifications()
	}
})

export default new Vue({
	el: '#gestionprojets-mobile',
	router,
	render: (h) => h(MobileApp),
})
