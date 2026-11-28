<template>
	<div class="gp-tasklist">
		<div class="gp-toolbar">
			<NcButton v-if="canEdit" type="primary" @click="showForm = true">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvelle tâche') }}
			</NcButton>
			<TaskFilters v-model="filters" />
			<span class="spacer" />
			<NcButton type="tertiary" @click="toggleAll">
				{{ collapsed.length ? t('gestionprojets', 'Tout déplier') : t('gestionprojets', 'Tout replier') }}
			</NcButton>
		</div>

		<NcEmptyContent v-if="!store.loadingTasks && store.tasks.length === 0"
			class="gp-empty"
			:name="t('gestionprojets', 'Aucune tâche pour le moment')"
			:description="t('gestionprojets', 'Structurez votre projet en phases, tâches, sous-tâches et jalons.')">
			<template #icon>
				<FormatListBulletedIcon />
			</template>
			<template v-if="canEdit" #action>
				<NcButton type="primary" @click="showForm = true">
					{{ t('gestionprojets', 'Créer la première tâche') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<div v-else class="gp-tasklist__scroll">
			<table class="gp-table">
				<thead>
					<tr>
						<th class="gp-col-check" />
						<th>{{ t('gestionprojets', 'WBS') }}</th>
						<th class="gp-col-title">
							{{ t('gestionprojets', 'Tâche') }}
						</th>
						<th>{{ t('gestionprojets', 'Statut') }}</th>
						<th>{{ t('gestionprojets', 'Priorité') }}</th>
						<th>{{ t('gestionprojets', 'Affectés') }}</th>
						<th>{{ t('gestionprojets', 'Début') }}</th>
						<th>{{ t('gestionprojets', 'Fin') }}</th>
						<th>{{ t('gestionprojets', 'Avancement') }}</th>
						<th class="num">
							{{ t('gestionprojets', 'Estimé') }}
						</th>
						<th class="num">
							{{ t('gestionprojets', 'Passé') }}
						</th>
						<th />
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in rows"
						:key="row.task.id"
						:class="{
							'gp-row--phase': row.hasChildren,
							'gp-row--done': row.task.status === 'done' || row.task.status === 'cancelled',
							'gp-row--selected': store.sidebarTaskId === row.task.id,
						}"
						@click="open(row.task)">
						<td class="gp-col-check" @click.stop>
							<input v-if="!row.hasChildren && row.task.type !== 'phase'"
								type="checkbox"
								:checked="row.task.status === 'done'"
								:disabled="!canEdit"
								:aria-label="t('gestionprojets', 'Terminée')"
								@change="toggleDone(row.task)">
						</td>
						<td class="gp-muted gp-wbs">
							{{ row.wbs }}
						</td>
						<td class="gp-col-title">
							<div class="gp-title" :style="{ paddingLeft: (row.level * 20) + 'px' }">
								<button v-if="row.hasChildren"
									class="gp-collapse"
									:aria-label="t('gestionprojets', 'Déplier/replier')"
									@click.stop="toggle(row.task.id)">
									<ChevronRightIcon v-if="collapsed.includes(row.task.id)" :size="18" />
									<ChevronDownIcon v-else :size="18" />
								</button>
								<span v-else class="gp-collapse-spacer" />
								<span v-if="row.task.type === 'milestone'" class="gp-milestone">◆</span>
								<span class="gp-title__text" :class="{ 'gp-critical': isCritical(row.task) }">{{ row.task.title }}</span>
								<span v-if="row.task.recurrence" class="gp-muted" :title="t('gestionprojets', 'Tâche récurrente')">🔁</span>
								<span v-if="row.task.approvalStatus === 'pending'" :title="t('gestionprojets', 'En attente de validation')">⏳</span>
								<span v-else-if="row.task.approvalStatus === 'rejected'" :title="t('gestionprojets', 'Refusée par le validateur')">👎</span>
								<LabelChips :ids="row.task.labels" />
								<span v-if="row.task.commentCount" class="gp-meta" :title="t('gestionprojets', 'Commentaires')">
									<CommentOutlineIcon :size="14" />{{ row.task.commentCount }}
								</span>
								<span v-if="row.task.attachmentCount" class="gp-meta" :title="t('gestionprojets', 'Pièces jointes')">
									<PaperclipIcon :size="14" />{{ row.task.attachmentCount }}
								</span>
								<span v-if="row.task.checklist.total" class="gp-meta" :title="t('gestionprojets', 'Checklist')">
									<CheckboxMarkedOutlineIcon :size="14" />{{ row.task.checklist.done }}/{{ row.task.checklist.total }}
								</span>
							</div>
						</td>
						<td><StatusBadge :status="row.task.status" /></td>
						<td><StatusBadge :status="row.task.priority" kind="priority" :outline="true" /></td>
						<td><AssigneeAvatars :assignees="row.task.assignees" /></td>
						<td class="gp-date">
							{{ formatDate(row.task.startDate) }}
						</td>
						<td class="gp-date" :class="{ 'gp-overdue': isOverdue(row.task) }">
							{{ formatDate(row.task.endDate) }}
						</td>
						<td class="gp-col-progress">
							<ProgressBar :value="row.task.progress" />
						</td>
						<td class="num">
							{{ row.task.estimatedHours ? formatHours(row.task.estimatedHours) : '' }}
						</td>
						<td class="num" :class="{ 'gp-overdue': row.task.estimatedHours && row.task.spentHours > row.task.estimatedHours }">
							{{ row.task.spentHours ? formatHours(row.task.spentHours) : '' }}
						</td>
						<td @click.stop>
							<NcActions v-if="canEdit">
								<NcActionButton :close-after-click="true" @click="addChild(row.task)">
									<template #icon>
										<PlusIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Ajouter une sous-tâche') }}
								</NcActionButton>
								<NcActionButton :close-after-click="true" @click="move(row, -1)">
									<template #icon>
										<ArrowUpIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Monter') }}
								</NcActionButton>
								<NcActionButton :close-after-click="true" @click="move(row, 1)">
									<template #icon>
										<ArrowDownIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Descendre') }}
								</NcActionButton>
								<NcActionButton :close-after-click="true" @click="indent(row)">
									<template #icon>
										<FormatIndentIncreaseIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Indenter (sous-tâche de la précédente)') }}
								</NcActionButton>
								<NcActionButton v-if="row.task.parentId" :close-after-click="true" @click="outdent(row)">
									<template #icon>
										<FormatIndentDecreaseIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Désindenter') }}
								</NcActionButton>
								<NcActionButton :close-after-click="true" @click="remove(row.task)">
									<template #icon>
										<DeleteIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Supprimer') }}
								</NcActionButton>
							</NcActions>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<form v-if="canEdit" class="gp-quickadd" @submit.prevent="quickAdd">
			<PlusIcon :size="18" />
			<input v-model="quickTitle" type="text" :placeholder="t('gestionprojets', 'Ajouter rapidement une tâche (Entrée pour valider)…')">
		</form>

		<TaskFormModal v-if="showForm" :defaults="formDefaults" @close="showForm = false; formDefaults = {}" />
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcEmptyContent } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import CommentOutlineIcon from 'vue-material-design-icons/CommentOutline.vue'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import CheckboxMarkedOutlineIcon from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import ArrowUpIcon from 'vue-material-design-icons/ArrowUp.vue'
import ArrowDownIcon from 'vue-material-design-icons/ArrowDown.vue'
import FormatIndentIncreaseIcon from 'vue-material-design-icons/FormatIndentIncrease.vue'
import FormatIndentDecreaseIcon from 'vue-material-design-icons/FormatIndentDecrease.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import FormatListBulletedIcon from 'vue-material-design-icons/FormatListBulleted.vue'

import TaskFilters, { emptyFilters, matchTask, isFiltering } from './TaskFilters.vue'
import TaskFormModal from '../TaskFormModal.vue'
import StatusBadge from '../StatusBadge.vue'
import ProgressBar from '../ProgressBar.vue'
import AssigneeAvatars from '../AssigneeAvatars.vue'
import LabelChips from '../LabelChips.vue'
import { store, getters, actions } from '../../store/index.js'
import { formatDate, formatHours, isOverdue, todayISO, addDays } from '../../utils/dates.js'

export default {
	name: 'TaskList',
	components: {
		NcActionButton, NcActions, NcButton, NcEmptyContent, TaskFilters, TaskFormModal, StatusBadge, ProgressBar, AssigneeAvatars, LabelChips,
		PlusIcon, ChevronRightIcon, ChevronDownIcon, CommentOutlineIcon, PaperclipIcon, CheckboxMarkedOutlineIcon,
		ArrowUpIcon, ArrowDownIcon, FormatIndentIncreaseIcon, FormatIndentDecreaseIcon, DeleteIcon, FormatListBulletedIcon,
	},
	data() {
		return {
			store,
			filters: emptyFilters(),
			collapsed: [],
			showForm: false,
			formDefaults: {},
			quickTitle: '',
		}
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		allRows() {
			const tree = getters.tree()
			const counters = []
			return tree.map(({ task, level }) => {
				counters.length = level + 1
				counters[level] = (counters[level] || 0) + 1
				return { task, level, wbs: counters.join('.'), hasChildren: getters.hasChildren(task.id) }
			})
		},
		rows() {
			const filtering = isFiltering(this.filters)
			if (filtering) {
				return this.allRows.filter((r) => matchTask(r.task, this.filters))
			}
			const hidden = new Set()
			return this.allRows.filter((r) => {
				if (r.task.parentId && (hidden.has(r.task.parentId) || this.collapsed.includes(r.task.parentId))) {
					hidden.add(r.task.id)
					return false
				}
				return true
			})
		},
	},
	methods: {
		formatDate,
		formatHours,
		isOverdue,
		isCritical(task) {
			return store.critical.includes(task.id) && task.status !== 'done'
		},
		open(task) {
			actions.openTask(task.id)
		},
		toggle(id) {
			const i = this.collapsed.indexOf(id)
			if (i >= 0) this.collapsed.splice(i, 1)
			else this.collapsed.push(id)
		},
		toggleAll() {
			this.collapsed = this.collapsed.length ? [] : this.allRows.filter((r) => r.hasChildren).map((r) => r.task.id)
		},
		toggleDone(task) {
			actions.updateTask(task.id, { status: task.status === 'done' ? 'todo' : 'done' })
		},
		addChild(task) {
			this.formDefaults = { parentId: task.type === 'milestone' ? task.parentId : task.id, startDate: task.startDate }
			this.showForm = true
		},
		async quickAdd() {
			const title = this.quickTitle.trim()
			if (!title) return
			this.quickTitle = ''
			const start = store.project.startDate && store.project.startDate > todayISO() ? store.project.startDate : todayISO()
			await actions.createTask({ title, startDate: start, endDate: addDays(start, 2) })
		},
		siblings(row) {
			return getters.children(row.task.parentId).sort((a, b) => (a.sortOrder - b.sortOrder) || (a.id - b.id))
		},
		async move(row, dir) {
			const sib = this.siblings(row)
			const i = sib.findIndex((t) => t.id === row.task.id)
			const j = i + dir
			if (j < 0 || j >= sib.length) return
			const reordered = [...sib]
			reordered.splice(i, 1)
			reordered.splice(j, 0, row.task)
			await actions.reorder(reordered.map((t, k) => ({ id: t.id, sortOrder: (k + 1) * 10 })))
		},
		async indent(row) {
			const sib = this.siblings(row)
			const i = sib.findIndex((t) => t.id === row.task.id)
			if (i <= 0) return
			const newParent = sib[i - 1]
			if (newParent.type === 'milestone') return
			const lastChild = getters.children(newParent.id).reduce((m, t) => Math.max(m, t.sortOrder), 0)
			await actions.reorder([{ id: row.task.id, parentId: newParent.id, sortOrder: lastChild + 10 }])
		},
		async outdent(row) {
			const parent = getters.taskById(row.task.parentId)
			await actions.reorder([{ id: row.task.id, parentId: parent?.parentId || null, sortOrder: (parent?.sortOrder || 0) + 5 }])
		},
		async remove(task) {
			const msg = getters.hasChildren(task.id)
				? this.t('gestionprojets', 'Supprimer « {title} » et toutes ses sous-tâches ?', { title: task.title })
				: this.t('gestionprojets', 'Supprimer « {title} » ?', { title: task.title })
			if (window.confirm(msg)) {
				await actions.deleteTask(task.id)
			}
		},
	},
}
</script>

<style scoped lang="scss">
/* Barre d'outils, en-têtes de colonnes et saisie rapide restent visibles : seule la liste défile */
.gp-tasklist {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;

	> .gp-toolbar, > .gp-quickadd {
		flex: 0 0 auto;
	}
}

.gp-tasklist__scroll {
	flex: 1 1 auto;
	min-height: 0;
	overflow: auto;
	border-top: 1px solid var(--color-border);
}

.gp-table thead th {
	position: sticky;
	top: 0;
	z-index: 2;
	background: var(--color-main-background);
	box-shadow: inset 0 -1px 0 var(--color-border);
}

.gp-table {
	min-width: 1100px;

	tbody tr {
		cursor: pointer;
	}
}

.gp-col-check {
	width: 28px;
}

.gp-col-title {
	min-width: 320px;
}

.gp-col-progress {
	width: 130px;
}

.gp-wbs {
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}

.gp-date {
	white-space: nowrap;
	font-variant-numeric: tabular-nums;
}

.gp-title {
	display: flex;
	align-items: center;
	gap: 6px;
	min-width: 0;

	&__text {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}

.gp-critical::after {
	content: ' ●';
	color: #e9322d;
	font-size: 10px;
	vertical-align: middle;
}

.gp-collapse {
	padding: 0;
	min-height: 0;
	min-width: 0;
	width: 22px;
	height: 22px;
	border: none;
	background: transparent;
	display: inline-flex;
	align-items: center;
	justify-content: center;
}

.gp-collapse-spacer {
	display: inline-block;
	width: 22px;
}

.gp-milestone {
	color: #9b59b6;
}

.gp-meta {
	display: inline-flex;
	align-items: center;
	gap: 2px;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.gp-row--phase td {
	font-weight: bold;
}

.gp-row--done .gp-title__text {
	text-decoration: line-through;
	color: var(--color-text-maxcontrast);
}

.gp-row--selected {
	background: var(--color-primary-element-light) !important;
}

.gp-quickadd {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 8px;
	color: var(--color-text-maxcontrast);

	input {
		flex: 1;
		border: none;
		background: transparent;
		margin: 0;

		&:focus {
			border-bottom: 1px solid var(--color-primary-element);
		}
	}
}
</style>
