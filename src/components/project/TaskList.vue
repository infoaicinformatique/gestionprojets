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
			<NcSelect v-model="groupBy"
				:options="groupOptions"
				label="label"
				:reduce="(o) => o.id"
				:clearable="false"
				:aria-label-combobox="t('gestionprojets', 'Regrouper')"
				class="gp-groupby" />
			<ViewMenu :config="viewConfig" :current="currentView" @apply="applyView" @reset="resetView" />
			<span class="spacer" />
			<NcButton v-if="!groupBy" type="tertiary" @click="toggleAll">
				{{ collapsed.length ? t('gestionprojets', 'Tout déplier') : t('gestionprojets', 'Tout replier') }}
			</NcButton>
		</div>

		<BulkBar v-if="canEdit && selectedIds.length" :ids="selectedIds" @clear="selected = []" />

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
						<th class="gp-col-check">
							<input v-if="canEdit"
								type="checkbox"
								:checked="allSelected"
								:indeterminate.prop="selectedIds.length > 0 && !allSelected"
								:aria-label="t('gestionprojets', 'Tout sélectionner')"
								@change="selectAll($event.target.checked)">
						</th>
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
					<template v-for="row in displayRows">
					<tr v-if="row.group"
						:key="'g-' + row.key"
						class="gp-group"
						@click="toggleGroup(row.key)">
						<td :colspan="columns" class="gp-group__cell">
							<div class="gp-group__head">
								<ChevronRightIcon v-if="collapsedGroups.includes(row.key)" :size="18" />
								<ChevronDownIcon v-else :size="18" />
								<span v-if="row.color" class="gp-group__dot" :style="{ background: row.color }" />
								<strong>{{ row.label }}</strong>
								<span class="gp-group__count">{{ row.stats.count }}</span>
								<span v-if="row.stats.overdue" class="gp-overdue gp-small">
									{{ n('gestionprojets', '{n} en retard', '{n} en retard', row.stats.overdue, { n: row.stats.overdue }) }}
								</span>
								<span class="spacer" />
								<span class="gp-muted gp-small">
									{{ t('gestionprojets', 'Avancement moyen {p} %', { p: row.stats.progress }) }}
									<template v-if="row.stats.estimated"> · {{ t('gestionprojets', 'Estimé {h}', { h: formatHours(row.stats.estimated) }) }}</template>
									<template v-if="row.stats.spent"> · {{ t('gestionprojets', 'Passé {h}', { h: formatHours(row.stats.spent) }) }}</template>
								</span>
							</div>
						</td>
					</tr>
					<tr v-else
						:key="row.rowKey"
						v-task-drop="canEdit ? row.task : null"
						:class="{
							'gp-row--phase': row.hasChildren,
							'gp-row--done': row.task.status === 'done' || row.task.status === 'cancelled',
							'gp-row--selected': store.sidebarTaskId === row.task.id,
							'gp-row--checked': selected.includes(row.task.id),
						}"
						@click="open(row.task)">
						<td class="gp-col-check" @click.stop>
							<input v-if="canEdit"
								type="checkbox"
								:checked="selected.includes(row.task.id)"
								:aria-label="t('gestionprojets', 'Sélectionner')"
								@click="select(row.task.id, $event)">
						</td>
						<td class="gp-col-check" @click.stop>
							<button v-if="!row.hasChildren && row.task.type !== 'phase'"
								class="gp-done"
								:class="{ 'gp-done--on': row.task.status === 'done' }"
								:disabled="!canEdit"
								:title="row.task.status === 'done' ? t('gestionprojets', 'Rouvrir') : t('gestionprojets', 'Marquer comme terminée')"
								:aria-label="t('gestionprojets', 'Terminée')"
								@click="toggleDone(row.task)">
								<CheckCircleIcon v-if="row.task.status === 'done'" :size="20" />
								<CheckCircleOutlineIcon v-else :size="20" />
							</button>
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
								<SlaChip v-if="row.task.slaContractId" :task="row.task" />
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
							<template v-if="row.task.endDate">
								{{ formatDate(row.task.endDate) }}
							</template>
							<span v-else-if="row.task.startDate && row.task.type !== 'milestone' && !row.hasChildren" class="gp-muted" :title="t('gestionprojets', 'Pas encore de date de fin')">
								{{ t('gestionprojets', 'À définir') }}
							</span>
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
						<td class="gp-col-actions" @click.stop>
							<TimerButton v-if="canEdit && !row.hasChildren && row.task.type !== 'milestone'" :task-id="row.task.id" />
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
					</template>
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
import { NcActionButton, NcActions, NcButton, NcEmptyContent, NcSelect } from '@nextcloud/vue'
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
import CheckCircleIcon from 'vue-material-design-icons/CheckCircle.vue'
import CheckCircleOutlineIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import BulkBar from './BulkBar.vue'
import ViewMenu from './ViewMenu.vue'
import TimerButton from '../TimerButton.vue'
import { GROUP_OPTIONS, groupRows } from '../../utils/grouping.js'

import TaskFilters, { emptyFilters, matchTask, isFiltering, matchCompletion, normalizeFilters } from './TaskFilters.vue'
import TaskFormModal from '../TaskFormModal.vue'
import StatusBadge from '../StatusBadge.vue'
import ProgressBar from '../ProgressBar.vue'
import AssigneeAvatars from '../AssigneeAvatars.vue'
import LabelChips from '../LabelChips.vue'
import SlaChip from '../SlaChip.vue'
import { store, getters, actions } from '../../store/index.js'
import { formatDate, formatHours, isOverdue, todayISO, addDays } from '../../utils/dates.js'

export default {
	name: 'TaskList',
	components: {
		NcActionButton, NcActions, NcButton, NcEmptyContent, TaskFilters, TaskFormModal, StatusBadge, ProgressBar, AssigneeAvatars, LabelChips, SlaChip,
		PlusIcon, ChevronRightIcon, ChevronDownIcon, CommentOutlineIcon, PaperclipIcon, CheckboxMarkedOutlineIcon,
		ArrowUpIcon, ArrowDownIcon, FormatIndentIncreaseIcon, FormatIndentDecreaseIcon, DeleteIcon, FormatListBulletedIcon,
		CheckCircleIcon, CheckCircleOutlineIcon, BulkBar, ViewMenu, NcSelect, TimerButton,
	},
	data() {
		return {
			store,
			filters: emptyFilters(),
			collapsed: [],
			showForm: false,
			formDefaults: {},
			quickTitle: '',
			selected: [],
			groupBy: '',
			groupOptions: GROUP_OPTIONS,
			collapsedGroups: [],
			currentView: null,
			lastSelected: null,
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
		/** Sélection limitée aux tâches encore présentes (une tâche supprimée en sort) */
		selectedIds() {
			const ids = new Set(store.tasks.map((t) => t.id))
			return this.selected.filter((id) => ids.has(id))
		},
		allSelected() {
			return this.rows.length > 0 && this.rows.every((r) => this.selected.includes(r.task.id))
		},
		columns() {
			return 13
		},
		viewConfig() {
			return { ...this.filters, groupBy: this.groupBy }
		},
		/** Lignes affichées : la liste en arbre, ou les groupes (en-tête puis tâches) */
		displayRows() {
			if (!this.groupBy) {
				return this.rows.map((r) => ({ ...r, rowKey: r.task.id }))
			}
			const out = []
			for (const g of groupRows(this.rows, this.groupBy, store.project?.labels || [])) {
				out.push({ group: true, key: g.key, label: g.label, color: g.color, stats: g.stats })
				if (this.collapsedGroups.includes(g.key)) continue
				for (const r of g.rows) {
					out.push({ ...r, level: 0, rowKey: g.key + '-' + r.task.id })
				}
			}
			return out
		},
		rows() {
			const filtering = isFiltering(this.filters)
			if (filtering) {
				return this.allRows.filter((r) => matchTask(r.task, this.filters))
			}
			// Arborescence : tâches correspondant au choix « non terminées / terminées / toutes », avec leurs phases parentes
			const completion = this.filters.completion || 'open'
			const keep = new Set()
			if (completion !== 'all') {
				for (const r of this.allRows) {
					if (r.hasChildren || !matchCompletion(r.task, completion)) continue
					let t = r.task
					while (t && !keep.has(t.id)) {
						keep.add(t.id)
						t = t.parentId ? getters.taskById(t.parentId) : null
					}
				}
			}
			const hidden = new Set()
			return this.allRows.filter((r) => {
				if (completion !== 'all' && !keep.has(r.task.id)) {
					hidden.add(r.task.id)
					return false
				}
				if (r.task.parentId && (hidden.has(r.task.parentId) || this.collapsed.includes(r.task.parentId))) {
					hidden.add(r.task.id)
					return false
				}
				return true
			})
		},
	},
	methods: {
		/** Clic sur une case : Maj+clic sélectionne toute la plage depuis la dernière case cochée */
		select(id, event) {
			const on = !this.selected.includes(id)
			let ids = [id]
			if (event.shiftKey && this.lastSelected !== null) {
				const order = this.rows.map((r) => r.task.id)
				const [a, b] = [order.indexOf(this.lastSelected), order.indexOf(id)].sort((x, y) => x - y)
				if (a >= 0) ids = order.slice(a, b + 1)
			}
			this.selected = on ? [...new Set([...this.selected, ...ids])] : this.selected.filter((x) => !ids.includes(x))
			this.lastSelected = id
		},
		toggleGroup(key) {
			const i = this.collapsedGroups.indexOf(key)
			if (i >= 0) this.collapsedGroups.splice(i, 1)
			else this.collapsedGroups.push(key)
		},
		applyView(v) {
			const { groupBy, ...filters } = { ...(v.config || {}) }
			this.filters = normalizeFilters(filters)
			this.groupBy = groupBy || ''
			this.currentView = v
			this.collapsedGroups = []
		},
		resetView() {
			this.filters = emptyFilters()
			this.groupBy = ''
			this.currentView = null
		},
		selectAll(on) {
			this.selected = on ? this.rows.map((r) => r.task.id) : []
		},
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

	> .gp-toolbar, > .gp-quickadd, > .gp-bulk {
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

.gp-col-actions {
	white-space: nowrap;
	text-align: right;

	> * {
		vertical-align: middle;
	}

	:deep(.action-item) {
		display: inline-flex;
	}
}

.gp-groupby {
	min-width: 215px;
	max-width: 240px;
}

.gp-group {
	cursor: pointer;

	&__cell {
		background: var(--color-background-dark);
		padding: 6px 8px !important;
	}

	&__head {
		display: flex;
		align-items: center;
		gap: 8px;

		.spacer {
			flex: 1 1 auto;
		}
	}

	&__dot {
		width: 10px;
		height: 10px;
		border-radius: 50%;
	}

	&__count {
		background: var(--color-main-background);
		border-radius: 10px;
		padding: 0 8px;
		font-size: 12px;
	}
}

.gp-row--checked {
	background: var(--color-background-hover);
}

.gp-done {
	padding: 0;
	min-height: 0;
	min-width: 0;
	width: 24px;
	height: 24px;
	border: none;
	background: transparent;
	color: var(--color-text-maxcontrast);
	display: inline-flex;
	align-items: center;
	justify-content: center;

	&--on {
		color: #2d7b41;
	}

	&:hover:not(:disabled) {
		color: #2d7b41;
	}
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
