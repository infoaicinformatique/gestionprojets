<template>
	<li class="m-row" @click="$router.push('/task/' + task.id)">
		<span class="m-row__bar" :style="{ background: color }" />
		<button v-if="editable"
			class="m-check"
			:class="{ on: done }"
			:aria-label="done ? t('gestionprojets', 'Rouvrir') : t('gestionprojets', 'Terminer')"
			@click.stop="toggle">
			<CheckIcon v-if="done" :size="18" />
		</button>
		<div class="m-row__main">
			<span class="m-row__title" :class="{ done }">{{ task.title }}</span>
			<span class="m-row__sub">
				<template v-if="showProject && task.projectName">{{ task.projectName }} · </template>
				<span :class="{ 'm-overdue': overdue }">{{ dueText }}</span>
				<template v-if="task.progress && !done"> · {{ task.progress }} %</template>
				<template v-if="task.checklist && task.checklist.total"> · ☑ {{ task.checklist.done }}/{{ task.checklist.total }}</template>
			</span>
		</div>
		<span v-if="task.priority >= 2" class="m-chip" :class="task.priority === 3 ? 'danger' : 'warn'">{{ priorityLabel }}</span>
		<span v-else-if="task.status === 'blocked'" class="m-chip danger">{{ t('gestionprojets', 'Bloquée') }}</span>
	</li>
</template>

<script>
import CheckIcon from 'vue-material-design-icons/Check.vue'
import { send, projectById, canEdit } from './state.js'
import { formatShort, isOverdue, todayISO, addDays } from '../utils/dates.js'
import { PRIORITIES } from '../utils/constants.js'

export default {
	name: 'TaskRow',
	components: { CheckIcon },
	props: {
		task: { type: Object, required: true },
		showProject: { type: Boolean, default: true },
	},
	computed: {
		done() {
			return this.task.status === 'done'
		},
		overdue() {
			return isOverdue(this.task)
		},
		editable() {
			return this.task.type !== 'phase' && canEdit(this.task.projectId)
		},
		color() {
			return this.task.projectColor || projectById(this.task.projectId)?.color || 'var(--color-primary-element)'
		},
		priorityLabel() {
			return PRIORITIES.find((p) => p.id === this.task.priority)?.label
		},
		dueText() {
			const d = this.task.endDate
			if (!d) return this.t('gestionprojets', 'Sans échéance')
			const today = todayISO()
			if (d === today) return this.t('gestionprojets', 'Aujourd\'hui')
			if (d === addDays(today, 1)) return this.t('gestionprojets', 'Demain')
			if (d < today) return this.t('gestionprojets', 'En retard · {d}', { d: formatShort(d) })
			return formatShort(d)
		},
	},
	methods: {
		async toggle() {
			const status = this.done ? 'todo' : 'done'
			const previous = this.task.status
			this.$set(this.task, 'status', status)
			try {
				await send('PUT', '/tasks/' + this.task.id, { status }, this.task.title)
				this.$emit('changed', this.task)
			} catch (e) {
				this.$set(this.task, 'status', previous)
				this.$emit('error', e)
			}
		},
	},
}
</script>
