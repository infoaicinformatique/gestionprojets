<template>
	<div class="gp-gantt-wrap">
		<div class="gp-toolbar">
			<NcButton v-if="canEdit" type="primary" @click="showForm = true">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvelle tâche') }}
			</NcButton>
			<div class="gp-zoom" role="group" :aria-label="t('gestionprojets', 'Échelle')">
				<button v-for="z in zooms"
					:key="z.id"
					:class="{ active: zoom === z.id }"
					@click="setZoom(z.id)">
					{{ z.label }}
				</button>
			</div>
			<NcButton type="tertiary" @click="scrollToToday">
				<template #icon>
					<CalendarTodayIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Aujourd\'hui') }}
			</NcButton>
			<NcCheckboxRadioSwitch :checked.sync="showCritical">
				{{ t('gestionprojets', 'Chemin critique') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="showDeps">
				{{ t('gestionprojets', 'Dépendances') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-if="variance && variance.baseline" :checked.sync="showBaseline">
				{{ t('gestionprojets', 'Référence « {name} »', { name: variance.baseline.name }) }}
			</NcCheckboxRadioSwitch>
			<NcButton v-if="canManage" type="tertiary" :disabled="freezing" @click="freezeBaseline">
				<template #icon>
					<PinIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Figer le planning…') }}
			</NcButton>
			<span class="spacer" />
			<span v-if="canEdit" class="gp-muted gp-hint">
				{{ t('gestionprojets', 'Glissez une barre pour la déplacer, ses bords pour la redimensionner, et le point ● pour créer une dépendance.') }}
			</span>
		</div>

		<NcEmptyContent v-if="!rows.length"
			class="gp-empty"
			:name="t('gestionprojets', 'Aucune tâche à planifier')">
			<template #icon>
				<ChartGanttIcon />
			</template>
		</NcEmptyContent>

		<div v-else
			ref="container"
			class="gp-gantt"
			:class="{ 'gp-gantt--dragging': drag }"
			:style="{ '--row-h': ROW_H + 'px', '--left-w': leftWidth + 'px' }">
			<!-- Colonne de gauche : arborescence -->
			<div class="gp-gantt__left">
				<div class="gp-gantt__left-head">
					<span>{{ t('gestionprojets', 'Tâche') }}</span>
					<span class="gp-gantt__left-dates">{{ t('gestionprojets', 'Durée') }}</span>
				</div>
				<div ref="leftBody" class="gp-gantt__left-body" @scroll="syncScroll('left')">
					<div v-for="row in rows"
						:key="row.task.id"
						v-task-drop="canEdit ? row.task : null"
						class="gp-gantt__left-row"
						:class="{ 'gp-row--phase': row.hasChildren, selected: store.sidebarTaskId === row.task.id }"
						@click="open(row.task)">
						<span class="gp-gantt__name" :style="{ paddingLeft: (row.level * 16 + 4) + 'px' }">
							<button v-if="row.hasChildren"
								class="gp-collapse"
								@click.stop="toggle(row.task.id)">
								<ChevronRightIcon v-if="collapsed.includes(row.task.id)" :size="16" />
								<ChevronDownIcon v-else :size="16" />
							</button>
							<span v-else class="gp-collapse-spacer" />
							<span class="gp-gantt__title" :title="row.task.title">{{ row.task.title }}</span>
							<span v-if="showBaseline && slip(row.task)"
								class="gp-slip"
								:class="slip(row.task).cls"
								:title="slip(row.task).title">{{ slip(row.task).label }}</span>
						</span>
						<span class="gp-gantt__left-dates gp-muted">{{ durationLabel(row.task) }}</span>
					</div>
				</div>
			</div>

			<!-- Partie droite : chronologie -->
			<div ref="right" class="gp-gantt__right" @scroll="syncScroll('right')">
				<div class="gp-gantt__canvas" :style="{ width: totalWidth + 'px' }">
					<div class="gp-gantt__head">
						<div class="gp-gantt__head-row">
							<div v-for="g in topScale"
								:key="'t' + g.start"
								class="gp-gantt__cell"
								:style="{ left: g.x + 'px', width: g.w + 'px' }">
								{{ g.label }}
							</div>
						</div>
						<div class="gp-gantt__head-row">
							<div v-for="g in bottomScale"
								:key="'b' + g.start"
								class="gp-gantt__cell gp-gantt__cell--small"
								:class="{ weekend: g.weekend, today: g.today }"
								:style="{ left: g.x + 'px', width: g.w + 'px' }">
								{{ g.label }}
							</div>
						</div>
					</div>

					<div class="gp-gantt__body" :style="{ height: rows.length * ROW_H + 'px' }">
						<!-- Week-ends -->
						<template v-if="dayWidth >= 8">
							<div v-for="w in weekends"
								:key="'we' + w"
								class="gp-gantt__weekend"
								:style="{ left: w * dayWidth + 'px', width: dayWidth + 'px' }" />
						</template>
						<!-- Lignes -->
						<div v-for="(row, i) in rows"
							:key="'r' + row.task.id"
							class="gp-gantt__row"
							:class="{ selected: store.sidebarTaskId === row.task.id }"
							:style="{ top: i * ROW_H + 'px' }"
							@dblclick="onRowDblClick($event, row.task)" />
						<!-- Dates du projet -->
						<div v-if="projectRange"
							class="gp-gantt__project-range"
							:style="{ left: projectRange.x + 'px', width: projectRange.w + 'px' }" />
						<!-- Aujourd'hui -->
						<div class="gp-gantt__today" :style="{ left: todayX + 'px' }" />

						<!-- Dépendances -->
						<svg v-if="showDeps" class="gp-gantt__links" :width="totalWidth" :height="rows.length * ROW_H">
							<defs>
								<marker id="gp-arrow"
									viewBox="0 0 10 10"
									refX="9"
									refY="5"
									markerWidth="6"
									markerHeight="6"
									orient="auto-start-reverse">
									<path d="M 0 0 L 10 5 L 0 10 z" fill="currentColor" />
								</marker>
							</defs>
							<g v-for="link in links"
								:key="link.id"
								class="gp-gantt__link"
								:class="{ critical: link.critical }"
								@click="editLink(link)">
								<path :d="link.path" class="gp-gantt__link-hit" />
								<path :d="link.path" class="gp-gantt__link-line" marker-end="url(#gp-arrow)" />
							</g>
							<line v-if="linkDraft"
								:x1="linkDraft.x1"
								:y1="linkDraft.y1"
								:x2="linkDraft.x2"
								:y2="linkDraft.y2"
								class="gp-gantt__link-draft" />
						</svg>

						<!-- Planning de référence : dates figées, sous chaque barre -->
						<template v-if="showBaseline && variance && variance.baseline">
							<template v-for="(row, i) in rows">
								<div v-if="baselineBar(row.task)"
									:key="'bl' + row.task.id"
									class="gp-baseline-bar"
									:class="{ 'gp-baseline-bar--milestone': row.task.type === 'milestone' }"
									:style="baselineBarStyle(row.task, i)"
									:title="slip(row.task) ? slip(row.task).title : ''" />
							</template>
						</template>

						<!-- Barres -->
						<template v-for="(row, i) in rows">
							<div v-if="bar(row.task)"
								:key="'bar' + row.task.id"
								class="gp-bar"
								:class="barClass(row)"
								:data-task-id="row.task.id"
								:style="barStyle(row, i)"
								:title="tooltip(row.task)"
								@mousedown.left="startDrag($event, row.task, 'move')"
								@click.stop="onBarClick(row.task)">
								<template v-if="row.task.type !== 'milestone'">
									<div v-if="!row.hasChildren" class="gp-bar__progress" :style="{ width: row.task.progress + '%' }" />
									<span v-if="canEdit && !row.hasChildren" class="gp-bar__handle gp-bar__handle--start" @mousedown.left.stop="startDrag($event, row.task, 'start')" />
									<span v-if="canEdit && !row.hasChildren" class="gp-bar__handle gp-bar__handle--end" @mousedown.left.stop="startDrag($event, row.task, 'end')" />
								</template>
								<span v-if="canEdit" class="gp-bar__link" :title="t('gestionprojets', 'Créer une dépendance')" @mousedown.left.stop="startLink($event, row.task, i)" />
								<span class="gp-bar__label">{{ barLabel(row) }}</span>
							</div>
						</template>
					</div>
				</div>
			</div>
		</div>

		<div v-if="dragInfo" class="gp-gantt__drag-info">
			{{ dragInfo }}
		</div>

		<NcDialog v-if="editingLink"
			:name="t('gestionprojets', 'Dépendance')"
			@closing="editingLink = null">
			<div class="gp-modal">
				<p>
					<strong>{{ editingLink.fromTitle }}</strong> → <strong>{{ editingLink.toTitle }}</strong>
				</p>
				<NcSelect v-model="linkForm.type"
					:options="depTypes"
					label="label"
					:reduce="(d) => d.id"
					:clearable="false"
					:input-label="t('gestionprojets', 'Type de lien')" />
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Décalage (jours, négatif = avance)') }}</span>
					<input v-model.number="linkForm.lagDays" type="number" min="-365" max="365">
				</label>
				<div class="gp-modal__actions">
					<NcButton type="error" @click="deleteLink">
						{{ t('gestionprojets', 'Supprimer le lien') }}
					</NcButton>
					<span style="flex: 1" />
					<NcButton type="primary" @click="saveLink">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</div>
		</NcDialog>

		<TaskFormModal v-if="showForm" :defaults="formDefaults" @close="showForm = false; formDefaults = {}" />
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcDialog, NcEmptyContent, NcSelect } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import CalendarTodayIcon from 'vue-material-design-icons/CalendarToday.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import ChartGanttIcon from 'vue-material-design-icons/ChartGantt.vue'
import PinIcon from 'vue-material-design-icons/Pin.vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../../services/api.js'
import TaskFormModal from '../TaskFormModal.vue'
import { store, getters, actions } from '../../store/index.js'
import { DEPENDENCY_TYPES, statusOf } from '../../utils/constants.js'
import { toDay, fromDay, todayISO, formatDate, formatShort, isoWeek, addDays } from '../../utils/dates.js'

const ROW_H = 36
const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const ZOOM_KEY = 'gestionprojets.gantt.zoom'

export default {
	name: 'GanttChart',
	components: {
		NcButton, NcCheckboxRadioSwitch, NcDialog, NcEmptyContent, NcSelect, TaskFormModal,
		PlusIcon, CalendarTodayIcon, ChevronRightIcon, ChevronDownIcon, ChartGanttIcon,
	},
	data() {
		let zoom = 'week'
		try {
			zoom = window.localStorage.getItem(ZOOM_KEY) || 'week'
		} catch (e) {}
		return {
			store,
			ROW_H,
			zoom,
			zooms: [
				{ id: 'day', label: this.t('gestionprojets', 'Jour'), width: 32 },
				{ id: 'week', label: this.t('gestionprojets', 'Semaine'), width: 14 },
				{ id: 'month', label: this.t('gestionprojets', 'Mois'), width: 4 },
				{ id: 'quarter', label: this.t('gestionprojets', 'Trimestre'), width: 1.6 },
			],
			depTypes: DEPENDENCY_TYPES,
			collapsed: [],
			showCritical: true,
			showDeps: true,
			leftWidth: 300,
			drag: null,
			linkDraft: null,
			editingLink: null,
			linkForm: { type: 'FS', lagDays: 0 },
			showForm: false,
			formDefaults: {},
			syncing: false,
			variance: null,
			showBaseline: true,
			freezing: false,
		}
	},
	computed: {
		canManage() {
			return getters.canManage() && !store.project?.archived
		},
		canEdit() {
			return getters.canEdit()
		},
		dayWidth() {
			return this.zooms.find((z) => z.id === this.zoom)?.width || 14
		},
		rows() {
			const hidden = new Set()
			return getters.tree()
				.map(({ task, level }) => ({ task, level, hasChildren: getters.hasChildren(task.id) }))
				.filter((r) => {
					if (r.task.parentId && (hidden.has(r.task.parentId) || this.collapsed.includes(r.task.parentId))) {
						hidden.add(r.task.id)
						return false
					}
					return true
				})
		},
		rowIndex() {
			const m = {}
			this.rows.forEach((r, i) => { m[r.task.id] = i })
			return m
		},
		range() {
			let min = toDay(todayISO())
			let max = min
			const consider = (d) => {
				if (!d) return
				const n = toDay(d)
				min = Math.min(min, n)
				max = Math.max(max, n)
			}
			consider(store.project?.startDate)
			consider(store.project?.endDate)
			for (const t of store.tasks) {
				consider(t.startDate)
				consider(t.endDate || (t.startDate && t.type !== 'milestone' ? this.openEnd(t.startDate) : null))
			}
			const pad = this.zoom === 'day' ? 7 : this.zoom === 'week' ? 14 : 45
			// Aligne le début sur un lundi / début de mois
			let start = min - pad
			if (this.zoom === 'day' || this.zoom === 'week') {
				start -= (new Date(start * 86400000).getUTCDay() + 6) % 7
			} else {
				const d = new Date(start * 86400000)
				start = toDay(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1)).toISOString().slice(0, 10))
			}
			return { start, end: max + pad * 2 }
		},
		totalDays() {
			return this.range.end - this.range.start + 1
		},
		totalWidth() {
			return Math.ceil(this.totalDays * this.dayWidth)
		},
		todayX() {
			return (toDay(todayISO()) - this.range.start) * this.dayWidth + this.dayWidth / 2
		},
		projectRange() {
			const p = store.project
			if (!p?.startDate || !p?.endDate) return null
			return { x: this.x(p.startDate), w: (toDay(p.endDate) - toDay(p.startDate) + 1) * this.dayWidth }
		},
		weekends() {
			const out = []
			for (let d = this.range.start; d <= this.range.end; d++) {
				const wd = new Date(d * 86400000).getUTCDay()
				if (!store.config.workingDays.includes(wd)) out.push(d - this.range.start)
			}
			return out
		},
		topScale() {
			const out = []
			const { start, end } = this.range
			let d = start
			while (d <= end) {
				const date = new Date(d * 86400000)
				const y = date.getUTCFullYear()
				const m = date.getUTCMonth()
				let next
				let label
				if (this.zoom === 'quarter') {
					next = toDay(new Date(Date.UTC(y + 1, 0, 1)).toISOString().slice(0, 10))
					label = String(y)
				} else {
					next = toDay(new Date(Date.UTC(y, m + 1, 1)).toISOString().slice(0, 10))
					label = MONTHS[m] + ' ' + y
				}
				const e = Math.min(next, end + 1)
				out.push({ start: d, x: (d - start) * this.dayWidth, w: (e - d) * this.dayWidth, label })
				d = next
			}
			return out
		},
		bottomScale() {
			const out = []
			const { start, end } = this.range
			const today = toDay(todayISO())
			if (this.zoom === 'day') {
				for (let d = start; d <= end; d++) {
					const date = new Date(d * 86400000)
					out.push({
						start: d,
						x: (d - start) * this.dayWidth,
						w: this.dayWidth,
						label: date.getUTCDate(),
						weekend: !store.config.workingDays.includes(date.getUTCDay()),
						today: d === today,
					})
				}
			} else if (this.zoom === 'week') {
				for (let d = start; d <= end; d += 7) {
					out.push({ start: d, x: (d - start) * this.dayWidth, w: 7 * this.dayWidth, label: 'S' + isoWeek(fromDay(d)) })
				}
			} else {
				let d = start
				while (d <= end) {
					const date = new Date(d * 86400000)
					const y = date.getUTCFullYear()
					const m = date.getUTCMonth()
					const step = this.zoom === 'quarter' ? 3 : 1
					const next = toDay(new Date(Date.UTC(y, m - (m % step) + step, 1)).toISOString().slice(0, 10))
					const label = this.zoom === 'quarter' ? 'T' + (Math.floor(m / 3) + 1) : MONTHS[m]
					out.push({ start: d, x: (d - start) * this.dayWidth, w: (Math.min(next, end + 1) - d) * this.dayWidth, label })
					d = next
				}
			}
			return out
		},
		criticalSet() {
			return new Set(this.showCritical ? store.critical : [])
		},
		links() {
			const out = []
			for (const dep of store.dependencies) {
				const ia = this.rowIndex[dep.predecessorId]
				const ib = this.rowIndex[dep.successorId]
				if (ia === undefined || ib === undefined) continue
				const a = this.bar(this.rows[ia].task)
				const b = this.bar(this.rows[ib].task)
				if (!a || !b) continue
				const fromEnd = dep.type === 'FS' || dep.type === 'FF'
				const toEnd = dep.type === 'FF' || dep.type === 'SF'
				const x1 = fromEnd ? a.x + a.w : a.x
				const x2 = toEnd ? b.x + b.w : b.x
				const y1 = ia * ROW_H + ROW_H / 2
				const y2 = ib * ROW_H + ROW_H / 2
				const g = 10
				const out1 = fromEnd ? x1 + g : x1 - g
				const in2 = toEnd ? x2 + g : x2 - g
				let path
				if ((fromEnd && !toEnd && out1 <= in2) || (!fromEnd && toEnd && out1 >= in2)) {
					path = `M ${x1} ${y1} H ${out1} V ${y2} H ${x2}`
				} else {
					const midY = y1 + (y2 > y1 ? ROW_H / 2 : -ROW_H / 2)
					path = `M ${x1} ${y1} H ${out1} V ${midY} H ${in2} V ${y2} H ${x2}`
				}
				out.push({
					...dep,
					path,
					critical: this.criticalSet.has(dep.predecessorId) && this.criticalSet.has(dep.successorId),
				})
			}
			return out
		},
		dragInfo() {
			if (!this.drag || !this.drag.moved) return null
			const d = this.displayDates(this.drag.task)
			return this.drag.task.title + ' : ' + formatDate(d.start) + ' → ' + formatDate(d.end)
		},
	},
	watch: {
		'store.revision'() {
			this.loadVariance()
		},
	},
	mounted() {
		this.loadVariance()
		this.$nextTick(this.scrollToToday)
		window.addEventListener('mousemove', this.onMouseMove)
		window.addEventListener('mouseup', this.onMouseUp)
	},
	beforeDestroy() {
		window.removeEventListener('mousemove', this.onMouseMove)
		window.removeEventListener('mouseup', this.onMouseUp)
	},
	methods: {
		async loadVariance() {
			if (!store.project) return
			try {
				this.variance = await api.baselineVariance(store.project.id)
			} catch (e) {
				this.variance = null
			}
		},
		async freezeBaseline() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du planning de référence (ex. « Lancement », « Avenant n° 1 ») :'),
				this.t('gestionprojets', 'Référence du {date}', { date: formatDate(todayISO()) }))
			if (name === null) return
			this.freezing = true
			try {
				await api.createBaseline(store.project.id, name)
				await this.loadVariance()
				this.showBaseline = true
				showSuccess(this.t('gestionprojets', 'Planning figé : les écarts sont mesurés par rapport à cette référence'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.freezing = false
			}
		},
		/** Écart de fin de la tâche par rapport à la référence (badge et infobulle) */
		slip(task) {
			const v = this.variance?.tasks?.[task.id]
			if (!v) return null
			if (v.state === 'new') {
				return { label: this.t('gestionprojets', 'nouv.'), cls: 'gp-slip--new', title: this.t('gestionprojets', 'Tâche ajoutée après le planning de référence') }
			}
			if (v.endDelta === null || v.endDelta === undefined) return null
			const ref = this.t('gestionprojets', 'Référence : {start} → {end}', { start: formatDate(v.baselineStart), end: formatDate(v.baselineEnd) })
			if (v.endDelta === 0) {
				// À l'heure : pas de pastille (la barre de référence sous la barre suffit)
				return null
			}
			const label = (v.endDelta > 0 ? '+' : '−') + Math.abs(v.endDelta) + ' j'
			return {
				label,
				cls: v.endDelta > 0 ? 'gp-slip--late' : 'gp-slip--early',
				title: ref + ' · ' + (v.endDelta > 0
					? this.t('gestionprojets', 'fin {n} j plus tard que prévu', { n: v.endDelta })
					: this.t('gestionprojets', 'fin {n} j plus tôt que prévu', { n: -v.endDelta })),
			}
		},
		baselineBar(task) {
			const v = this.variance?.tasks?.[task.id]
			if (!v || !v.baselineStart || !v.baselineEnd) return null
			return {
				x: this.x(v.baselineStart),
				w: Math.max(this.dayWidth, (toDay(v.baselineEnd) - toDay(v.baselineStart) + 1) * this.dayWidth),
			}
		},
		baselineBarStyle(task, i) {
			const b = this.baselineBar(task)
			if (task.type === 'milestone') {
				return { left: (b.x + this.dayWidth / 2 - 6) + 'px', top: (i * ROW_H + ROW_H / 2 - 6) + 'px' }
			}
			return { left: b.x + 'px', width: b.w + 'px', top: (i * ROW_H + ROW_H - 9) + 'px' }
		},
		x(date) {
			return (toDay(date) - this.range.start) * this.dayWidth
		},
		setZoom(z) {
			const center = this.centerDay()
			this.zoom = z
			try {
				window.localStorage.setItem(ZOOM_KEY, z)
			} catch (e) {}
			this.$nextTick(() => this.scrollToDay(center))
		},
		centerDay() {
			const el = this.$refs.right
			if (!el) return toDay(todayISO())
			return this.range.start + Math.round((el.scrollLeft + el.clientWidth / 2) / this.dayWidth)
		},
		scrollToDay(day) {
			const el = this.$refs.right
			if (el) el.scrollLeft = Math.max(0, (day - this.range.start) * this.dayWidth - el.clientWidth / 2)
		},
		scrollToToday() {
			this.scrollToDay(toDay(todayISO()))
		},
		syncScroll(from) {
			if (this.syncing) return
			this.syncing = true
			const l = this.$refs.leftBody
			const r = this.$refs.right
			if (l && r) {
				if (from === 'left') r.scrollTop = l.scrollTop
				else l.scrollTop = r.scrollTop
			}
			requestAnimationFrame(() => { this.syncing = false })
		},
		toggle(id) {
			const i = this.collapsed.indexOf(id)
			if (i >= 0) this.collapsed.splice(i, 1)
			else this.collapsed.push(id)
		},
		open(task) {
			actions.openTask(task.id)
		},
		/** Fin affichée d'une tâche sans date de fin : deux semaines après aujourd'hui (ou après son début) */
		openEnd(start) {
			return fromDay(Math.max(toDay(todayISO()), toDay(start)) + 14)
		},
		durationLabel(task) {
			if (task.startDate && !task.endDate && task.type !== 'milestone') return '∞'
			if (!task.startDate || !task.endDate) return '–'
			if (task.type === 'milestone') return formatShort(task.endDate)
			const n = toDay(task.endDate) - toDay(task.startDate) + 1
			return n + ' j'
		},
		displayDates(task) {
			let start = task.startDate
			let end = task.endDate
			if (this.drag && this.drag.task.id === task.id && this.drag.delta && !end) {
				// Tâche sans date de fin : on déplace son début, ou on lui fixe une fin en tirant sa poignée
				const dd = this.drag.delta
				if (this.drag.mode === 'end') {
					end = addDays(this.openEnd(start), Math.max(dd, toDay(start) - toDay(this.openEnd(start))))
				} else {
					start = addDays(start, dd)
				}
				return { start, end }
			}
			if (this.drag && this.drag.task.id === task.id && this.drag.delta) {
				const dd = this.drag.delta
				if (this.drag.mode === 'move') {
					start = addDays(start, dd)
					end = addDays(end, dd)
				} else if (this.drag.mode === 'start') {
					start = addDays(start, Math.min(dd, toDay(end) - toDay(start)))
				} else if (this.drag.mode === 'end') {
					end = addDays(end, Math.max(dd, toDay(start) - toDay(end)))
				}
			}
			return { start, end }
		},
		bar(task) {
			if (!task.startDate || (!task.endDate && task.type === 'milestone')) return null
			const d = this.displayDates(task)
			const end = d.end || this.openEnd(d.start)
			const x = this.x(d.start)
			const w = Math.max(this.dayWidth, (toDay(end) - toDay(d.start) + 1) * this.dayWidth)
			return { x, w }
		},
		barStyle(row, i) {
			const b = this.bar(row.task)
			const color = row.task.color || store.project.color
			if (row.task.type === 'milestone') {
				return { left: (b.x + this.dayWidth / 2 - 9) + 'px', top: (i * ROW_H + ROW_H / 2 - 9) + 'px', '--bar-color': color }
			}
			return {
				left: b.x + 'px',
				width: b.w + 'px',
				top: (i * ROW_H + (row.hasChildren ? 12 : 7)) + 'px',
				'--bar-color': row.task.status === 'done' ? '#46ba61' : color,
			}
		},
		barClass(row) {
			return {
				'gp-bar--milestone': row.task.type === 'milestone',
				'gp-bar--summary': row.hasChildren,
				'gp-bar--critical': this.criticalSet.has(row.task.id) && row.task.status !== 'done',
				'gp-bar--done': row.task.status === 'done',
				'gp-bar--cancelled': row.task.status === 'cancelled',
				'gp-bar--selected': store.sidebarTaskId === row.task.id,
				'gp-bar--readonly': !this.canEdit || row.hasChildren,
				'gp-bar--open': !row.task.endDate && row.task.type !== 'milestone' && !row.hasChildren,
			}
		},
		barLabel(row) {
			if (row.task.type === 'milestone') return row.task.title + ' · ' + formatShort(row.task.endDate)
			const names = row.task.assignees.map((a) => a.resource?.displayName).filter(Boolean)
			return row.task.title + (names.length ? ' — ' + names.join(', ') : '')
		},
		tooltip(task) {
			let s = task.title + '\n' + formatDate(task.startDate) + ' → ' + (task.endDate ? formatDate(task.endDate) : this.t('gestionprojets', 'fin à définir (tirez la poignée pour la fixer)'))
			s += '\n' + statusOf(task.status).label + ' · ' + task.progress + ' %'
			const fl = store.float[task.id]
			if (fl !== undefined) s += '\n' + (fl <= 0 ? 'Sur le chemin critique' : 'Marge : ' + fl + ' j')
			return s
		},
		onBarClick(task) {
			if (this.justDragged) {
				this.justDragged = false
				return
			}
			this.open(task)
		},
		startDrag(evt, task, mode) {
			if (!this.canEdit || getters.hasChildren(task.id)) return
			if (task.type === 'milestone' && mode !== 'move') return
			evt.preventDefault()
			this.drag = { task, mode, startX: evt.clientX, delta: 0, moved: false }
		},
		startLink(evt, task, index) {
			const b = this.bar(task)
			this.drag = { task, mode: 'link', startX: evt.clientX, moved: false }
			const rect = this.$refs.right.getBoundingClientRect()
			const sx = this.$refs.right.scrollLeft
			const sy = this.$refs.right.scrollTop
			this.linkDraft = {
				x1: b.x + b.w,
				y1: index * ROW_H + ROW_H / 2,
				x2: evt.clientX - rect.left + sx,
				y2: evt.clientY - rect.top + sy - 48,
			}
		},
		onMouseMove(evt) {
			if (!this.drag) return
			if (this.drag.mode === 'link') {
				const rect = this.$refs.right.getBoundingClientRect()
				this.linkDraft.x2 = evt.clientX - rect.left + this.$refs.right.scrollLeft
				this.linkDraft.y2 = evt.clientY - rect.top + this.$refs.right.scrollTop - 48
				this.drag.moved = true
				return
			}
			const delta = Math.round((evt.clientX - this.drag.startX) / this.dayWidth)
			if (delta !== this.drag.delta) {
				this.drag = { ...this.drag, delta, moved: true }
			} else if (Math.abs(evt.clientX - this.drag.startX) > 3 && !this.drag.moved) {
				this.drag = { ...this.drag, moved: true }
			}
		},
		async onMouseUp(evt) {
			const drag = this.drag
			if (!drag) return
			this.drag = null
			if (drag.mode === 'link') {
				this.linkDraft = null
				const target = document.elementFromPoint(evt.clientX, evt.clientY)?.closest('[data-task-id]')
				const targetId = target ? Number(target.dataset.taskId) : null
				if (targetId && targetId !== drag.task.id) {
					this.justDragged = true
					await actions.addDependency(drag.task.id, targetId, 'FS', 0).catch(() => {})
				}
				return
			}
			if (!drag.moved) return
			this.justDragged = true
			setTimeout(() => { this.justDragged = false }, 50)
			if (!drag.delta) return
			this.drag = drag
			const d = this.displayDates(drag.task)
			this.drag = null
			await actions.updateTask(drag.task.id, { startDate: d.start, endDate: d.end }).catch(() => {})
		},
		onRowDblClick(evt, task) {
			if (!this.canEdit || task.startDate || getters.hasChildren(task.id)) return
			const rect = evt.currentTarget.getBoundingClientRect()
			const day = this.range.start + Math.floor((evt.clientX - rect.left) / this.dayWidth)
			const start = fromDay(day)
			actions.updateTask(task.id, { startDate: start, endDate: task.type === 'milestone' ? start : addDays(start, 4) })
		},
		editLink(link) {
			if (!this.canEdit) return
			this.editingLink = {
				...link,
				fromTitle: getters.taskById(link.predecessorId)?.title,
				toTitle: getters.taskById(link.successorId)?.title,
			}
			this.linkForm = { type: link.type, lagDays: link.lagDays }
		},
		async saveLink() {
			await actions.updateDependency(this.editingLink.id, this.linkForm)
			this.editingLink = null
		},
		async deleteLink() {
			await actions.deleteDependency(this.editingLink.id)
			this.editingLink = null
		},
	},
}
</script>

<style scoped lang="scss">
.gp-gantt-wrap {
	display: flex;
	flex-direction: column;
	height: 100%;
}

.gp-hint {
	font-size: 12px;
	max-width: 420px;
}

.gp-zoom {
	display: inline-flex;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-pill, 20px);
	overflow: hidden;

	button {
		border: none;
		border-radius: 0;
		margin: 0;
		background: transparent;
		padding: 6px 12px;
		min-height: 34px;

		&.active {
			background: var(--color-primary-element);
			color: var(--color-primary-element-text);
		}
	}
}

.gp-gantt {
	display: flex;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	overflow: hidden;
	flex: 1 1 auto;
	min-height: 300px;
	max-height: calc(100vh - 220px);
	user-select: none;

	&--dragging {
		cursor: grabbing;
	}

	&__left {
		width: var(--left-w);
		flex-shrink: 0;
		border-right: 1px solid var(--color-border-dark);
		display: flex;
		flex-direction: column;
		background: var(--color-main-background);
	}

	&__left-head {
		height: 48px;
		display: flex;
		align-items: flex-end;
		justify-content: space-between;
		padding: 0 8px 6px;
		border-bottom: 1px solid var(--color-border-dark);
		color: var(--color-text-maxcontrast);
		font-size: 13px;
		box-sizing: border-box;
		flex-shrink: 0;
	}

	&__left-body {
		overflow-y: auto;
		overflow-x: hidden;
		flex: 1;
		scrollbar-width: none;
		padding-bottom: 16px;

		&::-webkit-scrollbar {
			display: none;
		}
	}

	&__left-row {
		height: var(--row-h);
		display: flex;
		align-items: center;
		justify-content: space-between;
		border-bottom: 1px solid var(--color-border);
		cursor: pointer;
		padding-right: 8px;
		box-sizing: border-box;

		&:hover, &.selected {
			background: var(--color-background-hover);
		}

		&.gp-row--phase {
			font-weight: bold;
		}
	}

	&__name {
		display: flex;
		align-items: center;
		min-width: 0;
		flex: 1;
	}

	&__title {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__left-dates {
		font-size: 12px;
		white-space: nowrap;
		margin-left: 6px;
	}

	&__right {
		flex: 1 1 auto;
		overflow: auto;
		position: relative;
	}

	&__canvas {
		position: relative;
		min-height: 100%;
	}

	&__head {
		position: sticky;
		top: 0;
		z-index: 5;
		height: 48px;
		background: var(--color-main-background);
		border-bottom: 1px solid var(--color-border-dark);
	}

	&__head-row {
		position: relative;
		height: 24px;

		& + & {
			border-top: 1px solid var(--color-border);
		}
	}

	&__cell {
		position: absolute;
		top: 0;
		height: 24px;
		line-height: 24px;
		font-size: 12px;
		padding-left: 4px;
		border-left: 1px solid var(--color-border);
		box-sizing: border-box;
		overflow: hidden;
		white-space: nowrap;
		text-transform: capitalize;

		&--small {
			color: var(--color-text-maxcontrast);
			font-size: 11px;
			text-align: center;
			padding-left: 0;
		}

		&.weekend {
			background: var(--color-background-dark);
		}

		&.today {
			background: var(--color-primary-element);
			color: var(--color-primary-element-text);
			font-weight: bold;
		}
	}

	&__body {
		position: relative;
		margin-bottom: 16px;
	}

	&__weekend {
		position: absolute;
		top: 0;
		bottom: 0;
		background: var(--color-background-dark);
		opacity: .6;
	}

	&__row {
		position: absolute;
		left: 0;
		right: 0;
		height: var(--row-h);
		border-bottom: 1px solid var(--color-border);
		box-sizing: border-box;

		&.selected {
			background: var(--color-primary-element-light);
			opacity: .5;
		}
	}

	&__project-range {
		position: absolute;
		top: 0;
		bottom: 0;
		border-left: 2px dashed var(--color-border-dark);
		border-right: 2px dashed var(--color-border-dark);
		pointer-events: none;
	}

	&__today {
		position: absolute;
		top: 0;
		bottom: 0;
		width: 2px;
		background: #e9322d;
		z-index: 3;
		pointer-events: none;
	}

	&__links {
		position: absolute;
		top: 0;
		left: 0;
		z-index: 2;
		pointer-events: none;
		color: var(--color-text-maxcontrast);
		overflow: visible;
	}

	&__link {
		pointer-events: stroke;
		cursor: pointer;

		&.critical {
			color: #e9322d;
		}

		&:hover .gp-gantt__link-line {
			stroke-width: 2.5;
		}
	}

	&__link-hit {
		fill: none;
		stroke: transparent;
		stroke-width: 10;
	}

	&__link-line {
		fill: none;
		stroke: currentColor;
		stroke-width: 1.5;
	}

	&__link-draft {
		stroke: var(--color-primary-element);
		stroke-width: 2;
		stroke-dasharray: 4 3;
	}

	&__drag-info {
		position: fixed;
		bottom: 24px;
		left: 50%;
		transform: translateX(-50%);
		background: var(--color-main-text);
		color: var(--color-main-background);
		padding: 6px 14px;
		border-radius: 16px;
		z-index: 10000;
		font-size: 13px;
	}
}

.gp-bar {
	position: absolute;
	height: 22px;
	border-radius: 5px;
	background: color-mix(in srgb, var(--bar-color) 35%, var(--color-main-background));
	border: 1px solid var(--bar-color);
	box-sizing: border-box;
	cursor: grab;
	z-index: 4;

	&__progress {
		position: absolute;
		inset: 0 auto 0 0;
		background: var(--bar-color);
		border-radius: 4px 0 0 4px;
		pointer-events: none;
	}

	&__label {
		position: absolute;
		left: calc(100% + 8px);
		top: 50%;
		transform: translateY(-50%);
		white-space: nowrap;
		font-size: 12px;
		color: var(--color-main-text);
		pointer-events: none;
	}

	&__handle {
		position: absolute;
		top: 0;
		bottom: 0;
		width: 8px;
		cursor: ew-resize;

		&--start { left: -2px; }
		&--end { right: -2px; }
	}

	&__link {
		position: absolute;
		right: -14px;
		top: 50%;
		width: 10px;
		height: 10px;
		margin-top: -5px;
		border-radius: 50%;
		background: var(--color-main-background);
		border: 2px solid var(--bar-color);
		cursor: crosshair;
		opacity: 0;
		transition: opacity .15s;
		z-index: 2;
	}

	&:hover &__link {
		opacity: 1;
	}

	&--summary {
		height: 10px;
		background: var(--color-main-text);
		border: none;
		border-radius: 0;
		cursor: pointer;

		&::before, &::after {
			content: '';
			position: absolute;
			bottom: -6px;
			border: 6px solid transparent;
			border-top-color: var(--color-main-text);
		}

		&::before { left: 0; border-left-color: var(--color-main-text); }
		&::after { right: 0; border-right-color: var(--color-main-text); }
	}

	&--milestone {
		width: 18px;
		height: 18px;
		border-radius: 2px;
		transform: rotate(45deg);
		background: var(--bar-color);

		.gp-bar__label {
			transform: rotate(-45deg) translate(10px, -14px);
			transform-origin: left;
			left: 18px;
		}

		.gp-bar__link {
			right: -10px;
			top: -6px;
		}
	}

	&--critical:not(.gp-bar--summary) {
		box-shadow: 0 0 0 2px #e9322d;
	}

	&--done {
		opacity: .75;
	}

	/* Tâche sans date de fin : la barre s'estompe vers la droite */
	&--open {
		background: linear-gradient(to right, var(--bar-color) 60%, color-mix(in srgb, var(--bar-color) 15%, transparent)) !important;
		border-right: 2px dashed var(--bar-color);
		border-top-right-radius: 0;
		border-bottom-right-radius: 0;
	}

	&--cancelled {
		opacity: .4;
		background-image: repeating-linear-gradient(45deg, transparent, transparent 4px, rgba(0, 0, 0, .15) 4px, rgba(0, 0, 0, .15) 8px);
	}

	&--selected {
		outline: 2px solid var(--color-primary-element);
		outline-offset: 2px;
	}

	&--readonly {
		cursor: pointer;
	}
}

.gp-collapse {
	padding: 0;
	min-height: 0;
	min-width: 0;
	width: 20px;
	height: 20px;
	border: none;
	background: transparent;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	margin: 0;
}

.gp-collapse-spacer {
	display: inline-block;
	width: 20px;
	flex-shrink: 0;
}
.gp-baseline-bar {
	position: absolute;
	height: 5px;
	border-radius: 3px;
	background: repeating-linear-gradient(45deg, var(--color-text-maxcontrast) 0 3px, transparent 3px 6px);
	border: 1px solid var(--color-text-maxcontrast);
	opacity: .55;
	pointer-events: auto;
	z-index: 1;
}
.gp-baseline-bar--milestone {
	width: 12px;
	height: 12px;
	transform: rotate(45deg);
	background: transparent;
	border: 2px dashed var(--color-text-maxcontrast);
}
.gp-slip {
	flex-shrink: 0;
	margin-left: 6px;
	padding: 0 6px;
	border-radius: var(--border-radius-pill, 10px);
	font-size: 11px;
	line-height: 18px;
	font-weight: 600;
}
.gp-slip--late { background: #c9302c; color: #fff; }
.gp-slip--early { background: #2d7b41; color: #fff; }
.gp-slip--new { background: var(--color-background-darker); color: var(--color-main-text); font-weight: 400; }
</style>
