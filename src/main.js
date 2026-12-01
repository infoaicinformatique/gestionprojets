import './publicPath.js'
import Vue from 'vue'
import VueRouter from 'vue-router'
import { generateUrl } from '@nextcloud/router'
import { translate, translatePlural } from '@nextcloud/l10n'
import App from './App.vue'
import taskDrop from './directives/taskDrop.js'

import '@nextcloud/dialogs/style.css'
import './styles/main.scss'

Vue.use(VueRouter)
Vue.directive('task-drop', taskDrop)
Vue.mixin({
	methods: {
		t: translate,
		n: translatePlural,
	},
})

const router = new VueRouter({
	mode: 'history',
	base: generateUrl('/apps/gestionprojets/'),
	linkActiveClass: 'active',
	routes: [
		{ path: '/', name: 'home', component: () => import('./views/Portfolio.vue') },
		{ path: '/s/my-tasks', name: 'my-tasks', component: () => import('./views/MyTasks.vue') },
		{ path: '/s/resources', name: 'resources', component: () => import('./views/Resources.vue') },
		{ path: '/s/weather', name: 'weather', component: () => import('./views/WeatherReport.vue') },
		{ path: '/s/stock', name: 'stock', component: () => import('./views/Stock.vue') },
		{ path: '/s/timesheets', name: 'timesheets', component: () => import('./views/Timesheets.vue') },
		{ path: '/s/absences', name: 'absences', component: () => import('./views/Absences.vue') },
		{ path: '/s/workload', name: 'workload', component: () => import('./views/Workload.vue') },
		{ path: '/eq/:token', name: 'equipment-scan', component: () => import('./views/EquipmentScan.vue'), props: true },
		{ path: '/s/timeline', name: 'timeline', component: () => import('./views/PortfolioTimeline.vue') },
		{ path: '/projects/:id(\\d+)/tasks/:taskId(\\d+)', name: 'task', component: () => import('./views/ProjectView.vue'), props: (r) => ({ id: Number(r.params.id), view: 'list', taskId: Number(r.params.taskId) }) },
		{ path: '/projects/:id(\\d+)/:view?', name: 'project', component: () => import('./views/ProjectView.vue'), props: (r) => ({ id: Number(r.params.id), view: r.params.view || 'overview' }) },
		{ path: '*', redirect: '/' },
	],
})

export default new Vue({
	el: '#gestionprojets',
	name: 'GestionProjets',
	router,
	render: (h) => h(App),
})
