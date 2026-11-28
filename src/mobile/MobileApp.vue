<template>
	<div class="m-app">
		<header class="m-head">
			<button v-if="$route.meta.back" class="m-head__back" :aria-label="t('gestionprojets', 'Retour')" @click="back">
				<ChevronLeftIcon :size="28" />
			</button>
			<h1 class="m-head__title">
				{{ state.title || defaultTitle }}
			</h1>
			<span v-if="!state.online" class="m-chip warn">{{ t('gestionprojets', 'Hors connexion') }}</span>
			<span v-else-if="state.queue.length" class="m-chip warn">{{ state.syncing ? t('gestionprojets', 'Envoi…') : n('gestionprojets', '{n} en attente', '{n} en attente', state.queue.length, { n: state.queue.length }) }}</span>
		</header>
		<div v-if="!state.online || state.fromCache" class="m-offline">
			{{ state.queue.length
				? n('gestionprojets', 'Hors connexion : {n} modification sera envoyée au retour du réseau.', 'Hors connexion : {n} modifications seront envoyées au retour du réseau.', state.queue.length, { n: state.queue.length })
				: t('gestionprojets', 'Hors connexion : affichage des dernières données reçues.') }}
		</div>

		<main class="m-main">
			<keep-alive include="Today,Projects">
				<router-view :key="$route.fullPath" />
			</keep-alive>
		</main>

		<div v-if="state.timer" class="m-timer" @click="$router.push('/task/' + state.timer.taskId)">
			<span class="m-timer__dot" />
			<span class="m-timer__clock">{{ clock }}</span>
			<span class="m-timer__task">{{ state.timer.taskTitle }}</span>
			<button class="m-btn danger" @click.stop="stopTimer">
				<StopIcon :size="18" />
				{{ t('gestionprojets', 'Arrêter') }}
			</button>
		</div>

		<nav class="m-tabs">
			<router-link v-for="tab in tabs"
				:key="tab.id"
				:to="tab.to"
				class="m-tab"
				:class="{ on: $route.meta.tab === tab.id }">
				<component :is="tab.icon" :size="26" />
				<span>{{ tab.label }}</span>
				<span v-if="tab.id === 'alerts' && state.unread" class="m-tab__badge">{{ state.unread > 9 ? '9+' : state.unread }}</span>
			</router-link>
		</nav>
	</div>
</template>

<script>
import { showSuccess, showInfo } from '@nextcloud/dialogs'
import ChevronLeftIcon from 'vue-material-design-icons/ChevronLeft.vue'
import StopIcon from 'vue-material-design-icons/Stop.vue'
import CalendarTodayIcon from 'vue-material-design-icons/CalendarToday.vue'
import FolderMultipleIcon from 'vue-material-design-icons/FolderMultiple.vue'
import QrcodeScanIcon from 'vue-material-design-icons/QrcodeScan.vue'
import BellIcon from 'vue-material-design-icons/Bell.vue'
import AccountCircleIcon from 'vue-material-design-icons/AccountCircle.vue'
import { state, send, loadTimer } from './state.js'
import { formatHours } from '../utils/dates.js'
import './mobile.scss'

export default {
	name: 'MobileApp',
	components: { ChevronLeftIcon, StopIcon },
	data() {
		return {
			state,
			now: Date.now(),
			tabs: [
				{ id: 'today', to: '/', icon: CalendarTodayIcon, label: this.t('gestionprojets', 'Aujourd\'hui') },
				{ id: 'projects', to: '/projects', icon: FolderMultipleIcon, label: this.t('gestionprojets', 'Projets') },
				{ id: 'scan', to: '/scan', icon: QrcodeScanIcon, label: this.t('gestionprojets', 'Scanner') },
				{ id: 'alerts', to: '/alerts', icon: BellIcon, label: this.t('gestionprojets', 'Alertes') },
				{ id: 'me', to: '/me', icon: AccountCircleIcon, label: this.t('gestionprojets', 'Moi') },
			],
		}
	},
	computed: {
		defaultTitle() {
			return this.t('gestionprojets', 'Gestion de projets')
		},
		clock() {
			if (!state.timer) return ''
			const s = Math.max(0, Math.floor(this.now / 1000) - state.timerOffset - state.timer.startedAt)
			const pad = (x) => String(x).padStart(2, '0')
			return Math.floor(s / 3600) + ':' + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60)
		},
	},
	watch: {
		$route() {
			state.title = ''
		},
	},
	created() {
		this.tick = setInterval(() => { this.now = Date.now() }, 1000)
	},
	beforeDestroy() {
		clearInterval(this.tick)
	},
	methods: {
		back() {
			if (window.history.length > 1) this.$router.back()
			else this.$router.push('/')
		},
		async stopTimer() {
			const res = await send('POST', '/timer/stop', {}, this.t('gestionprojets', 'Arrêt du chronomètre'))
			if (res.queued) {
				state.timer = null
				showInfo(this.t('gestionprojets', 'Le temps sera enregistré au retour du réseau'))
				return
			}
			if (res.data?.status === 'confirm') {
				const hours = window.prompt(this.t('gestionprojets', 'Le chronomètre tourne depuis plus de 12 heures. Durée à enregistrer (h) :'), String(res.data.hours))
				if (hours === null) return
				await send('POST', '/timer/stop', { hours: Number(String(hours).replace(',', '.')) })
			} else if (res.data?.status === 'recorded') {
				showSuccess(this.t('gestionprojets', '{h} enregistrées sur la tâche', { h: formatHours(res.data.hours) }))
			}
			await loadTimer()
			state.timer = null
		},
	},
}
</script>

<style lang="scss">
.m-head {
	position: sticky;
	top: 0;
	z-index: 30;
	display: flex;
	align-items: center;
	gap: 6px;
	padding: calc(var(--m-safe-top) + 8px) 12px 8px;
	min-height: var(--m-head-h);
	background: var(--color-main-background);
	border-bottom: 1px solid var(--color-border);

	&__title {
		flex: 1 1 auto;
		margin: 0;
		font-size: 19px;
		font-weight: 700;
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
	}

	&__back {
		border: none;
		background: transparent;
		padding: 0;
		min-height: 40px;
		min-width: 36px;
		color: var(--color-primary-element);
		display: flex;
		align-items: center;
	}
}

.m-offline {
	background: #fff4e0;
	color: #7a4f00;
	font-size: 13px;
	padding: 6px 14px;
}

.m-timer {
	position: fixed;
	left: 10px;
	right: 10px;
	bottom: calc(var(--m-tab-h) + var(--m-safe-bottom) + 8px);
	z-index: 25;
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 6px 6px 6px 14px;
	border-radius: 26px;
	background: var(--color-main-background);
	box-shadow: 0 3px 14px rgba(0, 0, 0, .2);

	&__dot {
		width: 10px;
		height: 10px;
		border-radius: 50%;
		background: #c9302c;
		animation: m-blink 1.6s infinite;
	}

	&__clock {
		font-variant-numeric: tabular-nums;
		font-weight: 700;
	}

	&__task {
		flex: 1;
		min-width: 0;
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
		font-size: 14px;
	}
}

@keyframes m-blink {
	50% { opacity: .3; }
}

.m-tabs {
	position: fixed;
	left: 0;
	right: 0;
	bottom: 0;
	z-index: 30;
	display: flex;
	height: calc(var(--m-tab-h) + var(--m-safe-bottom));
	padding-bottom: var(--m-safe-bottom);
	background: var(--color-main-background);
	border-top: 1px solid var(--color-border);
}

.m-tab {
	flex: 1;
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 1px;
	font-size: 11px;
	color: var(--color-text-maxcontrast);
	position: relative;

	&.on {
		color: var(--color-primary-element);
		font-weight: 600;
	}

	&__badge {
		position: absolute;
		top: 4px;
		left: calc(50% + 6px);
		min-width: 18px;
		height: 18px;
		padding: 0 4px;
		border-radius: 9px;
		background: #c9302c;
		color: #fff;
		font-size: 11px;
		line-height: 18px;
		text-align: center;
	}
}
</style>
