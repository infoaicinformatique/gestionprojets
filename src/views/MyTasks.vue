<template>
	<div class="gp-page">
		<div class="gp-page__header">
			<h2>{{ t('gestionprojets', 'Mes tâches') }}</h2>
			<NcCheckboxRadioSwitch :checked.sync="includeDone">
				{{ t('gestionprojets', 'Inclure les tâches terminées') }}
			</NcCheckboxRadioSwitch>
		</div>
		<div v-if="loading" class="gp-center">
			<NcLoadingIcon :size="40" />
		</div>
		<NcEmptyContent v-else-if="!tasks.length && !approvals.length"
			class="gp-empty"
			:name="t('gestionprojets', 'Aucune tâche ne vous est affectée')">
			<template #icon>
				<CheckboxMarkedCircleOutlineIcon />
			</template>
		</NcEmptyContent>
		<template v-else>
			<section v-if="approvals.length" class="gp-mygroup">
				<h3>⏳ {{ t('gestionprojets', 'À valider') }} <span class="gp-muted">({{ approvals.length }})</span></h3>
				<ul>
					<li v-for="task in approvals"
						:key="'a' + task.id"
						v-task-drop="task"
						class="gp-mytask"
						@click="open(task)">
						<span class="gp-mytask__color" :style="{ background: task.projectColor }" />
						<div class="gp-mytask__main">
							<strong>{{ task.title }}</strong>
							<span class="gp-muted">{{ task.projectName }}</span>
						</div>
						<span class="gp-mytask__date">{{ formatDate(task.endDate) }}</span>
					</li>
				</ul>
			</section>
			<section v-for="group in groups" :key="group.id" class="gp-mygroup">
				<h3 :class="{ 'gp-overdue': group.id === 'overdue' }">
					{{ group.label }} <span class="gp-muted">({{ group.tasks.length }})</span>
				</h3>
				<ul>
					<li v-for="task in group.tasks"
						:key="task.id"
						v-task-drop="task"
						class="gp-mytask"
						@click="open(task)">
						<input type="checkbox"
							:checked="task.status === 'done'"
							:aria-label="t('gestionprojets', 'Terminée')"
							@click.stop
							@change="toggle(task)">
						<span class="gp-mytask__color" :style="{ background: task.projectColor }" />
						<div class="gp-mytask__main">
							<strong :class="{ done: task.status === 'done' }">{{ task.title }}</strong>
							<span class="gp-muted">{{ task.projectName }}</span>
						</div>
						<StatusBadge :status="task.status" />
						<StatusBadge :status="task.priority" kind="priority" :outline="true" />
						<span class="gp-mytask__date" :class="{ 'gp-overdue': isOverdue(task) }">{{ formatDate(task.endDate) }}</span>
						<ProgressBar class="gp-mytask__progress" :value="task.progress" />
						<TimerButton v-if="task.type !== 'milestone'" :task-id="task.id" />
					</li>
				</ul>
			</section>
		</template>
	</div>
</template>

<script>
import { NcCheckboxRadioSwitch, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import CheckboxMarkedCircleOutlineIcon from 'vue-material-design-icons/CheckboxMarkedCircleOutline.vue'
import StatusBadge from '../components/StatusBadge.vue'
import ProgressBar from '../components/ProgressBar.vue'
import TimerButton from '../components/TimerButton.vue'
import { api, errorMessage } from '../services/api.js'
import { formatDate, isOverdue, todayISO, addDays, startOfWeek } from '../utils/dates.js'

export default {
	name: 'MyTasks',
	components: { NcCheckboxRadioSwitch, NcEmptyContent, NcLoadingIcon, CheckboxMarkedCircleOutlineIcon, StatusBadge, ProgressBar, TimerButton },
	data() {
		return { tasks: [], approvals: [], loading: true, includeDone: false }
	},
	computed: {
		groups() {
			const today = todayISO()
			const endWeek = addDays(startOfWeek(today), 6)
			const defs = [
				{ id: 'overdue', label: this.t('gestionprojets', 'En retard'), test: (t) => isOverdue(t) },
				{ id: 'today', label: this.t('gestionprojets', 'Aujourd\'hui'), test: (t) => t.endDate === today },
				{ id: 'week', label: this.t('gestionprojets', 'Cette semaine'), test: (t) => t.endDate && t.endDate > today && t.endDate <= endWeek },
				{ id: 'later', label: this.t('gestionprojets', 'Plus tard'), test: (t) => t.endDate && t.endDate > endWeek },
				{ id: 'nodate', label: this.t('gestionprojets', 'Sans échéance'), test: (t) => !t.endDate },
				{ id: 'done', label: this.t('gestionprojets', 'Terminées'), test: () => true },
			]
			const used = new Set()
			return defs.map((d) => {
				const tasks = this.tasks.filter((t) => {
					if (used.has(t.id)) return false
					if (d.id !== 'done' && (t.status === 'done' || t.status === 'cancelled')) return false
					if (d.test(t)) {
						used.add(t.id)
						return true
					}
					return false
				})
				return { ...d, tasks }
			}).filter((g) => g.tasks.length)
		},
	},
	watch: {
		includeDone() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		isOverdue,
		async load() {
			this.loading = true
			try {
				const [tasks, approvals] = await Promise.all([api.myTasks(this.includeDone), api.pendingApprovals().catch(() => [])])
				this.tasks = tasks
				this.approvals = approvals
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		open(task) {
			this.$router.push({ name: 'task', params: { id: task.projectId, taskId: task.id } })
		},
		async toggle(task) {
			const status = task.status === 'done' ? 'todo' : 'done'
			try {
				const res = await api.updateTask(task.id, { status })
				Object.assign(task, res.task)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-center {
	display: flex;
	justify-content: center;
	padding: 60px;
}

.gp-mygroup {
	margin-bottom: 24px;

	h3 {
		font-size: 16px;
		margin: 0 0 8px;
	}
}

.gp-mytask {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
	cursor: pointer;

	&:hover {
		background: var(--color-background-hover);
	}

	&__color {
		width: 4px;
		align-self: stretch;
		border-radius: 2px;
	}

	&__main {
		flex: 1;
		min-width: 0;
		display: flex;
		flex-direction: column;

		strong.done {
			text-decoration: line-through;
		}

		.gp-muted {
			font-size: 12px;
		}
	}

	&__date {
		width: 90px;
		text-align: right;
		font-variant-numeric: tabular-nums;
	}

	&__progress {
		width: 110px;
	}
}
</style>
