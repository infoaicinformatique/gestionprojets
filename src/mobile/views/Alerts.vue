<template>
	<div class="m-page">
		<div v-if="list === null" class="m-empty">
			…
		</div>
		<div v-else-if="!list.length" class="m-empty">
			<span class="m-empty__icon">🔔</span>
			{{ t('gestionprojets', 'Aucune notification') }}
		</div>
		<template v-else>
			<div class="m-actions" style="justify-content: flex-end; margin: 0 0 8px">
				<button class="m-btn" @click="dismissAll">
					{{ t('gestionprojets', 'Tout effacer') }}
				</button>
			</div>
			<ul class="m-list">
				<li v-for="nf in list" :key="nf.notification_id" class="m-row" @click="open(nf)">
					<div class="m-row__main">
						<span class="m-alert__subject">{{ nf.subject }}</span>
						<span v-if="nf.message" class="m-row__sub">{{ nf.message }}</span>
						<span class="m-row__sub">{{ when(nf) }}</span>
					</div>
					<button class="m-alert__x" :aria-label="t('gestionprojets', 'Effacer')" @click.stop="dismiss(nf)">
						<CloseIcon :size="20" />
					</button>
				</li>
			</ul>
		</template>
	</div>
</template>

<script>
import CloseIcon from 'vue-material-design-icons/Close.vue'
import { state, loadNotifications, dismissNotification, notificationRoute } from '../state.js'
import { relativeTime } from '../../utils/dates.js'

export default {
	name: 'Alerts',
	components: { CloseIcon },
	data() {
		return { list: null }
	},
	created() {
		state.title = this.t('gestionprojets', 'Notifications')
		this.load()
	},
	methods: {
		async load() {
			this.list = (await loadNotifications()) || []
		},
		when(nf) {
			return nf.datetime ? relativeTime(Math.floor(new Date(nf.datetime).getTime() / 1000)) : ''
		},
		async open(nf) {
			this.dismiss(nf)
			this.$router.push(notificationRoute(nf))
		},
		async dismiss(nf) {
			this.list = this.list.filter((x) => x !== nf)
			state.unread = this.list.length
			try {
				await dismissNotification(nf.notification_id)
			} catch (e) {
				// hors connexion : elle réapparaîtra
			}
		},
		async dismissAll() {
			const all = this.list
			this.list = []
			state.unread = 0
			await Promise.all(all.map((nf) => dismissNotification(nf.notification_id).catch(() => {})))
		},
	},
}
</script>

<style scoped>
.m-alert__subject {
	display: block;
	font-weight: 600;
	overflow-wrap: anywhere;
}

.m-alert__x {
	border: none;
	background: transparent;
	color: var(--color-text-maxcontrast);
	min-height: 40px;
	padding: 0 4px;
}

.m-row__sub {
	white-space: normal !important;
}
</style>
