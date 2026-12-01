<template>
	<div class="gp-kanban-wrap">
		<div class="gp-toolbar">
			<TaskFilters v-model="filters" :show-completion="false" />
			<span class="spacer" />
			<NcCheckboxRadioSwitch :checked.sync="showCancelled">
				{{ t('gestionprojets', 'Colonne « Annulée »') }}
			</NcCheckboxRadioSwitch>
		</div>
		<div class="gp-kanban">
			<section v-for="col in columns"
				:key="col.id"
				class="gp-kanban__col"
				:style="{ '--col-color': col.color }">
				<header class="gp-kanban__head">
					<span class="gp-kanban__dot" />
					<strong>{{ col.label }}</strong>
					<span class="gp-muted">{{ grouped[col.id].length }}</span>
					<span class="spacer" />
					<NcButton v-if="canEdit"
						type="tertiary"
						:aria-label="t('gestionprojets', 'Ajouter une tâche')"
						@click="add(col.id)">
						<template #icon>
							<PlusIcon :size="18" />
						</template>
					</NcButton>
				</header>
				<draggable :list="grouped[col.id]"
					class="gp-kanban__list"
					group="tasks"
					:animation="150"
					:disabled="!canEdit"
					ghost-class="gp-card-ghost"
					:data-status="col.id"
					@change="onChange(col.id, $event)">
					<article v-for="task in grouped[col.id]"
						:key="task.id"
						v-task-drop="canEdit ? task : null"
						class="gp-kcard"
						:class="{ 'gp-kcard--selected': store.sidebarTaskId === task.id }"
						:style="{ borderLeftColor: priorityColor(task) }"
						@click="open(task)">
						<div v-if="parentTitle(task)" class="gp-kcard__parent">
							{{ parentTitle(task) }}
						</div>
						<div class="gp-kcard__title">
							<span v-if="task.type === 'milestone'" class="gp-milestone">◆</span>
							{{ task.title }}
							<span v-if="task.recurrence" :title="t('gestionprojets', 'Tâche récurrente')">🔁</span>
							<span v-if="task.approvalStatus === 'pending'" :title="t('gestionprojets', 'En attente de validation')">⏳</span>
						</div>
						<LabelChips :ids="task.labels" />
						<ProgressBar v-if="task.progress > 0 && task.status !== 'done'" :value="task.progress" />
						<footer class="gp-kcard__foot">
							<span v-if="task.endDate" class="gp-kcard__date" :class="{ 'gp-overdue': isOverdue(task) }">
								<CalendarIcon :size="14" />{{ formatShort(task.endDate) }}
							</span>
							<span v-else-if="task.startDate && task.type !== 'milestone'" class="gp-kcard__date gp-muted" :title="t('gestionprojets', 'Pas encore de date de fin')">
								<CalendarIcon :size="14" />{{ t('gestionprojets', 'Fin à définir') }}
							</span>
							<span v-if="task.checklist.total" class="gp-kcard__meta">
								<CheckboxMarkedOutlineIcon :size="14" />{{ task.checklist.done }}/{{ task.checklist.total }}
							</span>
							<span v-if="task.commentCount" class="gp-kcard__meta">
								<CommentOutlineIcon :size="14" />{{ task.commentCount }}
							</span>
							<span v-if="task.attachmentCount" class="gp-kcard__meta">
								<PaperclipIcon :size="14" />{{ task.attachmentCount }}
							</span>
							<span class="spacer" />
							<AssigneeAvatars :assignees="task.assignees" :size="22" />
						</footer>
					</article>
				</draggable>
			</section>
		</div>
		<TaskFormModal v-if="newStatus" :defaults="{ status: newStatus }" @close="newStatus = null" />
	</div>
</template>

<script>
import draggable from 'vuedraggable'
import { NcButton, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import CalendarIcon from 'vue-material-design-icons/Calendar.vue'
import CommentOutlineIcon from 'vue-material-design-icons/CommentOutline.vue'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import CheckboxMarkedOutlineIcon from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import TaskFilters, { emptyFilters, matchTask } from './TaskFilters.vue'
import TaskFormModal from '../TaskFormModal.vue'
import ProgressBar from '../ProgressBar.vue'
import AssigneeAvatars from '../AssigneeAvatars.vue'
import LabelChips from '../LabelChips.vue'
import { TASK_STATUSES, priorityOf } from '../../utils/constants.js'
import { formatShort, isOverdue } from '../../utils/dates.js'
import { store, getters, actions } from '../../store/index.js'

export default {
	name: 'KanbanBoard',
	components: {
		draggable, NcButton, NcCheckboxRadioSwitch, TaskFilters, TaskFormModal, ProgressBar, AssigneeAvatars, LabelChips,
		PlusIcon, CalendarIcon, CommentOutlineIcon, PaperclipIcon, CheckboxMarkedOutlineIcon,
	},
	data() {
		return { store, filters: emptyFilters(), showCancelled: false, newStatus: null, grouped: {} }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		columns() {
			return TASK_STATUSES.filter((s) => this.showCancelled || s.id !== 'cancelled')
		},
		source() {
			// Seules les tâches « feuilles » apparaissent sur le tableau
			return store.tasks
				.filter((t) => !getters.hasChildren(t.id) && t.type !== 'phase')
				.filter((t) => matchTask(t, { ...this.filters, completion: 'all' }))
		},
	},
	watch: {
		source: {
			immediate: true,
			handler() {
				this.rebuild()
			},
		},
	},
	methods: {
		formatShort,
		isOverdue,
		rebuild() {
			const g = {}
			for (const s of TASK_STATUSES) g[s.id] = []
			for (const t of this.source) (g[t.status] || g.todo).push(t)
			for (const k in g) g[k].sort((a, b) => (a.sortOrder - b.sortOrder) || (a.id - b.id))
			this.grouped = g
		},
		priorityColor(task) {
			return priorityOf(task.priority).color
		},
		parentTitle(task) {
			return task.parentId ? getters.taskById(task.parentId)?.title : null
		},
		open(task) {
			actions.openTask(task.id)
		},
		add(status) {
			this.newStatus = status
		},
		async onChange(status, evt) {
			const item = evt.added || evt.moved
			if (!item) return
			const list = this.grouped[status]
			const updates = list.map((t, i) => ({ id: t.id, sortOrder: (i + 1) * 10 }))
			if (evt.added) {
				const u = updates.find((x) => x.id === evt.added.element.id)
				u.status = status
			}
			await actions.reorder(updates)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-kanban {
	display: flex;
	gap: 12px;
	align-items: flex-start;
	overflow-x: auto;
	padding-bottom: 12px;
	min-height: 60vh;

	&__col {
		flex: 0 0 280px;
		background: var(--color-background-dark);
		border-radius: var(--border-radius-large);
		padding: 8px;
		display: flex;
		flex-direction: column;
		max-height: calc(100vh - 230px);
	}

	&__head {
		display: flex;
		align-items: center;
		gap: 6px;
		padding: 4px 4px 8px;

		.spacer {
			flex: 1;
		}
	}

	&__dot {
		width: 10px;
		height: 10px;
		border-radius: 50%;
		background: var(--col-color);
	}

	&__list {
		flex: 1;
		overflow-y: auto;
		min-height: 60px;
		display: flex;
		flex-direction: column;
		gap: 8px;
		padding: 2px;
	}
}

.gp-kcard {
	background: var(--color-main-background);
	border-radius: var(--border-radius-large);
	border-left: 4px solid transparent;
	box-shadow: 0 1px 3px var(--color-box-shadow);
	padding: 8px 10px;
	cursor: grab;
	display: flex;
	flex-direction: column;
	gap: 6px;

	&:hover {
		box-shadow: 0 2px 8px var(--color-box-shadow);
	}

	&--selected {
		outline: 2px solid var(--color-primary-element);
	}

	&__parent {
		font-size: 11px;
		color: var(--color-text-maxcontrast);
		text-transform: uppercase;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__title {
		font-weight: 600;
		word-break: break-word;
	}

	&__foot {
		display: flex;
		align-items: center;
		gap: 8px;
		font-size: 12px;
		color: var(--color-text-maxcontrast);

		.spacer {
			flex: 1;
		}
	}

	&__date, &__meta {
		display: inline-flex;
		align-items: center;
		gap: 2px;
	}
}

.gp-card-ghost {
	opacity: .4;
}

.gp-milestone {
	color: #9b59b6;
}
</style>
