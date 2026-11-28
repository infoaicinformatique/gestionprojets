<template>
	<div class="m-page">
		<div class="m-today__hello">
			<strong>{{ hello }}</strong>
			<span class="m-muted m-small">{{ todayText }}</span>
		</div>

		<div v-if="loading && !tasks.length" class="m-empty">
			…
		</div>
		<template v-else>
			<template v-if="approvals.length">
				<div class="m-section-title">
					👍 {{ t('gestionprojets', 'À valider') }} <span class="m-count">{{ approvals.length }}</span>
				</div>
				<ul class="m-list">
					<TaskRow v-for="tk in approvals" :key="'a' + tk.id" :task="tk" />
				</ul>
			</template>
			<template v-for="g in groups">
				<div v-if="g.tasks.length" :key="g.id" class="m-section-title" :class="{ danger: g.id === 'late' }">
					{{ g.label }} <span class="m-count">{{ g.tasks.length }}</span>
				</div>
				<ul v-if="g.tasks.length" :key="g.id + '-l'" class="m-list">
					<TaskRow v-for="tk in g.tasks" :key="tk.id" :task="tk" @changed="onChanged" @error="onError" />
				</ul>
			</template>
			<div v-if="!open.length && !approvals.length" class="m-empty">
				<span class="m-empty__icon">🎉</span>
				{{ t('gestionprojets', 'Rien à faire pour le moment.') }}
			</div>
			<div v-if="recentlyDone.length">
				<div class="m-section-title">
					{{ t('gestionprojets', 'Terminées à l\'instant') }}
				</div>
				<ul class="m-list">
					<TaskRow v-for="tk in recentlyDone" :key="'d' + tk.id" :task="tk" />
				</ul>
			</div>
		</template>

		<button class="m-fab" :aria-label="t('gestionprojets', 'Nouvelle tâche')" @click="$router.push('/new')">
			<PlusIcon :size="30" />
		</button>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import TaskRow from '../TaskRow.vue'
import { state, get } from '../state.js'
import { todayISO, addDays, startOfWeek } from '../../utils/dates.js'
import { errorMessage } from '../../services/api.js'

export default {
	name: 'Today',
	components: { TaskRow, PlusIcon },
	data() {
		return { tasks: [], approvals: [], loading: true, recentlyDone: [] }
	},
	computed: {
		hello() {
			const h = new Date().getHours()
			const name = (state.config.displayName || '').split(' ')[0]
			return (h < 18 ? this.t('gestionprojets', 'Bonjour {name}', { name }) : this.t('gestionprojets', 'Bonsoir {name}', { name }))
		},
		todayText() {
			return new Date().toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })
		},
		open() {
			return this.tasks.filter((t) => t.status !== 'done' && t.status !== 'cancelled')
		},
		groups() {
			const today = todayISO()
			const weekEnd = addDays(startOfWeek(today), 6)
			const g = { late: [], today: [], week: [], later: [], none: [] }
			for (const tk of this.open) {
				const d = tk.endDate
				if (!d) g.none.push(tk)
				else if (d < today) g.late.push(tk)
				else if (d === today || (tk.status === 'in_progress' && tk.startDate && tk.startDate <= today)) g.today.push(tk)
				else if (d <= weekEnd) g.week.push(tk)
				else g.later.push(tk)
			}
			return [
				{ id: 'late', label: '⚠ ' + this.t('gestionprojets', 'En retard'), tasks: g.late },
				{ id: 'today', label: this.t('gestionprojets', 'Aujourd\'hui'), tasks: g.today },
				{ id: 'week', label: this.t('gestionprojets', 'Cette semaine'), tasks: g.week },
				{ id: 'later', label: this.t('gestionprojets', 'Plus tard'), tasks: g.later },
				{ id: 'none', label: this.t('gestionprojets', 'Sans échéance'), tasks: g.none },
			]
		},
	},
	activated() {
		this.load()
	},
	methods: {
		async load() {
			try {
				const [tasks, approvals] = await Promise.all([get('/my-tasks'), get('/approvals').catch(() => [])])
				this.tasks = tasks
				this.approvals = approvals.map((a) => a.task || a)
			} catch (e) {
				if (!this.tasks.length) showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		onChanged(tk) {
			if (tk.status === 'done') this.recentlyDone.unshift(tk)
		},
		onError(e) {
			showError(errorMessage(e))
		},
	},
}
</script>

<style scoped>
.m-today__hello {
	display: flex;
	flex-direction: column;
	margin: 4px 4px 4px;
	font-size: 20px;
}
</style>
