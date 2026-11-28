<template>
	<div v-if="store.timer" class="gp-timer" :style="{ '--gp-timer-color': store.timer.projectColor || 'var(--color-primary-element)' }">
		<TimerOutlineIcon :size="20" class="gp-timer__icon" />
		<div class="gp-timer__text">
			<strong class="gp-timer__clock">{{ clock }}</strong>
			<router-link class="gp-timer__task"
				:to="{ name: 'task', params: { id: store.timer.projectId, taskId: store.timer.taskId } }"
				:title="store.timer.projectName + ' · ' + store.timer.taskTitle">
				{{ store.timer.taskTitle }}
			</router-link>
		</div>
		<NcButton type="error"
			:aria-label="t('gestionprojets', 'Arrêter et enregistrer le temps')"
			:title="t('gestionprojets', 'Arrêter et enregistrer le temps')"
			@click="stop()">
			<template #icon>
				<StopIcon :size="20" />
			</template>
		</NcButton>
		<NcActions>
			<NcActionButton :close-after-click="true" @click="openConfirm(false)">
				<template #icon>
					<PencilIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Arrêter en corrigeant la durée…') }}
			</NcActionButton>
			<NcActionButton :close-after-click="true" @click="discard">
				<template #icon>
					<DeleteIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Abandonner sans enregistrer') }}
			</NcActionButton>
		</NcActions>

		<NcDialog v-if="confirm" :name="t('gestionprojets', 'Enregistrer le temps')" @closing="confirm = false">
			<form class="gp-modal" @submit.prevent="stop(Number(hours), comment)">
				<p v-if="tooLong" class="gp-small">
					{{ t('gestionprojets', 'Le chronomètre tourne depuis plus de 12 heures : vérifiez la durée à enregistrer.') }}
				</p>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Durée (h)') }}</span>
					<input v-model="hours" type="number" min="0.01" max="24" step="0.25">
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Commentaire') }}</span>
					<input v-model="comment" type="text">
				</label>
				<div class="gp-modal__actions">
					<NcButton @click="discard">
						{{ t('gestionprojets', 'Abandonner') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="!(Number(hours) > 0)">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcDialog>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcDialog } from '@nextcloud/vue'
import { showSuccess, showInfo } from '@nextcloud/dialogs'
import TimerOutlineIcon from 'vue-material-design-icons/TimerOutline.vue'
import StopIcon from 'vue-material-design-icons/Stop.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { store, actions } from '../store/index.js'
import { formatHours } from '../utils/dates.js'

/** Message d'arrêt du chronomètre, partagé avec les boutons ▶ des tâches */
export function timerStoppedMessage(result, t) {
	if (result?.status === 'recorded') {
		showSuccess(t('gestionprojets', '{h} enregistrées sur la tâche', { h: formatHours(result.hours) }))
	} else if (result?.status === 'short') {
		showInfo(t('gestionprojets', 'Moins d\'une minute : rien n\'a été enregistré'))
	}
}

export default {
	name: 'TimerWidget',
	components: { NcActionButton, NcActions, NcButton, NcDialog, TimerOutlineIcon, StopIcon, PencilIcon, DeleteIcon },
	data() {
		return { store, now: Date.now(), tick: null, confirm: false, tooLong: false, hours: 0, comment: '' }
	},
	computed: {
		seconds() {
			if (!store.timer) return 0
			return Math.max(0, Math.floor(this.now / 1000) - store.timerOffset - store.timer.startedAt)
		},
		clock() {
			const s = this.seconds
			const pad = (n) => String(n).padStart(2, '0')
			return Math.floor(s / 3600) + ':' + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60)
		},
	},
	watch: {
		'store.timerConfirm'(on) {
			if (on) {
				store.timerConfirm = false
				this.openConfirm(true)
			}
		},
	},
	created() {
		actions.loadTimer()
		this.tick = setInterval(() => { this.now = Date.now() }, 1000)
		// Un autre onglet ou appareil a pu démarrer / arrêter le chronomètre
		this.poll = setInterval(() => actions.loadTimer(), 60000)
	},
	beforeDestroy() {
		clearInterval(this.tick)
		clearInterval(this.poll)
	},
	methods: {
		openConfirm(tooLong) {
			this.tooLong = tooLong
			this.hours = Math.max(0.01, Math.round(this.seconds / 36) / 100)
			this.comment = ''
			this.confirm = true
		},
		async stop(hours = null, comment = '') {
			const data = hours !== null ? { hours, comment } : {}
			const result = await actions.stopTimer(data).catch(() => null)
			if (result?.status === 'confirm') {
				this.openConfirm(true)
				return
			}
			this.confirm = false
			timerStoppedMessage(result, this.t)
		},
		async discard() {
			if (!window.confirm(this.t('gestionprojets', 'Abandonner le chronomètre sans enregistrer le temps ?'))) return
			await actions.stopTimer({ discard: true }).catch(() => null)
			this.confirm = false
		},
	},
}
</script>

<style scoped lang="scss">
.gp-timer {
	display: flex;
	align-items: center;
	gap: 6px;
	margin: 4px 8px 8px;
	padding: 4px 4px 4px 10px;
	border-radius: var(--border-radius-large);
	border-left: 4px solid var(--gp-timer-color);
	background: var(--color-main-background);
	box-shadow: 0 0 6px var(--color-box-shadow);

	&__icon {
		color: #c9302c;
		animation: gp-blink 2s ease-in-out infinite;
	}

	&__text {
		flex: 1 1 auto;
		min-width: 0;
		display: flex;
		flex-direction: column;
		line-height: 1.2;
	}

	&__clock {
		font-variant-numeric: tabular-nums;
		font-size: 16px;
	}

	&__task {
		font-size: 12px;
		color: var(--color-text-maxcontrast);
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
	}
}

@keyframes gp-blink {
	50% { opacity: .4; }
}
</style>
