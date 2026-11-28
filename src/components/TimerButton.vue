<template>
	<button class="gp-timerbtn"
		:class="{ 'gp-timerbtn--on': running }"
		:title="running ? t('gestionprojets', 'Arrêter le chronomètre et enregistrer le temps') : t('gestionprojets', 'Démarrer le chronomètre sur cette tâche')"
		:aria-label="running ? t('gestionprojets', 'Arrêter le chronomètre') : t('gestionprojets', 'Démarrer le chronomètre')"
		:disabled="busy"
		@click.stop="toggle">
		<StopIcon v-if="running" :size="size" />
		<PlayIcon v-else :size="size" />
	</button>
</template>

<script>
import PlayIcon from 'vue-material-design-icons/Play.vue'
import StopIcon from 'vue-material-design-icons/Stop.vue'
import { store, actions } from '../store/index.js'
import { timerStoppedMessage } from './TimerWidget.vue'

export default {
	name: 'TimerButton',
	components: { PlayIcon, StopIcon },
	props: {
		taskId: { type: Number, required: true },
		size: { type: Number, default: 18 },
	},
	data() {
		return { busy: false }
	},
	computed: {
		running() {
			return store.timer?.taskId === this.taskId
		},
	},
	methods: {
		async toggle() {
			this.busy = true
			try {
				if (this.running) {
					const result = await actions.stopTimer()
					if (result.status === 'confirm') {
						// durée à confirmer : le widget du chronomètre la demande
						store.timerConfirm = true
						return
					}
					timerStoppedMessage(result, this.t)
				} else {
					timerStoppedMessage(await actions.startTimer(this.taskId), this.t)
				}
			} catch (e) {
				// erreur affichée par le store
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-timerbtn {
	padding: 0;
	min-height: 0;
	min-width: 0;
	width: 26px;
	height: 26px;
	border: none;
	border-radius: 50%;
	background: transparent;
	color: var(--color-text-maxcontrast);
	display: inline-flex;
	align-items: center;
	justify-content: center;

	&:hover:not(:disabled) {
		background: var(--color-background-hover);
		color: var(--color-primary-element);
	}

	&--on {
		color: #fff !important;
		background: #c9302c !important;
	}
}
</style>
