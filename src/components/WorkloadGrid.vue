<template>
	<div class="gp-workload">
		<div class="gp-toolbar">
			<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Période précédente')" @click="shift(-1)">
				<template #icon>
					<ChevronLeftIcon :size="20" />
				</template>
			</NcButton>
			<strong>{{ formatDate(from) }} → {{ formatDate(to) }}</strong>
			<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Période suivante')" @click="shift(1)">
				<template #icon>
					<ChevronRightIcon :size="20" />
				</template>
			</NcButton>
			<NcSelect :aria-label-combobox="t('gestionprojets', 'Échelle')" v-model="scale"
				:options="scales"
				label="label"
				:reduce="(s) => s.id"
				:clearable="false" />
			<NcCheckboxRadioSwitch :checked.sync="hideIdle">
				{{ t('gestionprojets', 'Masquer les ressources sans charge') }}
			</NcCheckboxRadioSwitch>
			<span class="spacer" />
			<span class="gp-legend-item"><i style="background: #46ba61" />&lt; 80 %</span>
			<span class="gp-legend-item"><i style="background: #eca700" />80–100 %</span>
			<span class="gp-legend-item"><i style="background: #e9322d" />&gt; 100 %</span>
		</div>

		<div v-if="loading && !data" class="gp-center">
			<NcLoadingIcon :size="32" />
		</div>
		<p v-else-if="data && !resources.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucune ressource affectée sur cette période. Affectez des personnes ou du matériel aux tâches pour voir leur charge.') }}
		</p>
		<div v-else-if="data" class="gp-workload__scroll">
			<table class="gp-workload__table">
				<thead>
					<tr>
						<th class="gp-workload__res">
							{{ t('gestionprojets', 'Ressource') }}
						</th>
						<th class="num">
							{{ t('gestionprojets', 'Charge') }}
						</th>
						<th v-for="b in buckets" :key="b.start" :class="{ today: b.isToday }">
							{{ b.label }}
						</th>
					</tr>
				</thead>
				<tbody>
					<template v-for="r in resources">
						<tr :key="r.id" class="gp-workload__row" @click="toggle(r.id)">
							<td class="gp-workload__res">
								<div class="gp-workload__name">
									<ChevronRightIcon v-if="!expanded.includes(r.id)" :size="16" />
									<ChevronDownIcon v-else :size="16" />
									<NcAvatar v-if="r.userId" :user="r.userId" :size="24" :show-user-status="false" />
									<span v-else class="gp-workload__icon" :style="{ background: r.color || '#777' }" />
									<span>{{ r.displayName }}</span>
									<span v-if="r.overloadedDays" class="gp-badge" style="--gp-badge-color: #e9322d" :title="t('gestionprojets', 'Jours en surcharge')">
										{{ r.overloadedDays }} j
									</span>
								</div>
							</td>
							<td class="num" :class="levelClass(r.utilization)">
								{{ r.utilization }} %
							</td>
							<td v-for="b in buckets"
								:key="b.start"
								class="gp-workload__cell"
								:class="{ 'gp-workload__cell--absent': absentDays(r, b) > 0 && absentDays(r, b) >= b.days }"
								:title="cellTitle(r, b)">
								<span v-if="absentDays(r, b) && !cellLoad(r, b)" class="gp-workload__absent">🏖</span>
								<div v-if="cellLoad(r, b) > 0"
									class="gp-workload__fill"
									:style="{ background: color(cellLoad(r, b) / capacity(r, b)), opacity: 0.35 + Math.min(1, cellLoad(r, b) / capacity(r, b)) * 0.65 }">
									{{ Math.round(cellLoad(r, b) / capacity(r, b) * 100) }}
								</div>
							</td>
						</tr>
						<tr v-for="tk in expanded.includes(r.id) ? r.tasks : []" :key="r.id + '-' + tk.taskId + '-' + tk.startDate" class="gp-workload__task">
							<td class="gp-workload__res">
								<span class="gp-workload__dot" :style="{ background: tk.color || '#999' }" />
								<a v-if="tk.taskId" :href="taskUrl(tk)" @click.prevent="goTask(tk)">{{ tk.title }}</a>
								<span v-else class="gp-muted">{{ tk.title }}</span>
								<span class="gp-muted"> · {{ tk.projectName }} · {{ tk.allocation }} %</span>
							</td>
							<td class="num gp-muted">
								{{ formatHours(tk.hours) }}
							</td>
							<td v-for="b in buckets" :key="b.start" class="gp-workload__cell">
								<div v-if="tk.startDate <= b.end && tk.endDate >= b.start" class="gp-workload__span" :style="{ background: tk.color || '#999' }" />
							</td>
						</tr>
					</template>
				</tbody>
			</table>
		</div>
	</div>
</template>

<script>
import { NcAvatar, NcButton, NcCheckboxRadioSwitch, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import { generateUrl } from '@nextcloud/router'
import ChevronLeftIcon from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import { api } from '../services/api.js'
import { store } from '../store/index.js'
import { todayISO, addDays, startOfWeek, formatDate, formatShort, formatHours, isoWeek, parseDate } from '../utils/dates.js'

export default {
	name: 'WorkloadGrid',
	components: { NcAvatar, NcButton, NcCheckboxRadioSwitch, NcLoadingIcon, NcSelect, ChevronLeftIcon, ChevronRightIcon, ChevronDownIcon },
	props: {
		projectId: { type: Number, default: null },
	},
	data() {
		return {
			store,
			scale: 'week',
			scales: [
				{ id: 'day', label: this.t('gestionprojets', 'Par jour (4 semaines)') },
				{ id: 'week', label: this.t('gestionprojets', 'Par semaine (12 semaines)') },
			],
			anchor: startOfWeek(todayISO()),
			data: null,
			loading: false,
			hideIdle: true,
			expanded: [],
		}
	},
	computed: {
		from() {
			return this.anchor
		},
		to() {
			return addDays(this.anchor, this.scale === 'day' ? 27 : 83)
		},
		buckets() {
			const out = []
			const today = todayISO()
			const step = this.scale === 'day' ? 1 : 7
			for (let d = this.from; d <= this.to; d = addDays(d, step)) {
				const end = addDays(d, step - 1)
				const wd = parseDate(d).getUTCDay()
				out.push({
					start: d,
					end,
					label: this.scale === 'day' ? formatShort(d) : 'S' + isoWeek(d),
					days: this.scale === 'day' ? (store.config.workingDays.includes(wd) ? 1 : 0) : this.workingDaysIn(d, end),
					isToday: today >= d && today <= end,
				})
			}
			return out
		},
		resources() {
			const list = this.data?.resources || []
			return this.hideIdle ? list.filter((r) => r.totalHours > 0) : list
		},
	},
	watch: {
		scale() {
			this.load()
		},
		anchor() {
			this.load()
		},
		'store.revision'() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		formatHours,
		workingDaysIn(start, end) {
			let n = 0
			for (let d = start; d <= end; d = addDays(d, 1)) {
				if (store.config.workingDays.includes(parseDate(d).getUTCDay())) n++
			}
			return n
		},
		async load() {
			this.loading = true
			try {
				this.data = await api.workload(this.from, this.to, this.projectId)
			} finally {
				this.loading = false
			}
		},
		shift(dir) {
			this.anchor = addDays(this.anchor, dir * (this.scale === 'day' ? 28 : 84))
		},
		toggle(id) {
			const i = this.expanded.indexOf(id)
			if (i >= 0) this.expanded.splice(i, 1)
			else this.expanded.push(id)
		},
		cellLoad(r, b) {
			let sum = 0
			for (let d = b.start; d <= b.end; d = addDays(d, 1)) sum += r.days[d] || 0
			return sum
		},
		/** Jours ouvrés d'absence de la ressource dans la colonne */
		absentDays(r, b) {
			if (!r.absent) return 0
			let n = 0
			for (let d = b.start; d <= b.end; d = addDays(d, 1)) if (r.absent[d]) n++
			return n
		},
		capacity(r, b) {
			return Math.max(0.01, (r.capacity || 7) * Math.max(0, b.days - this.absentDays(r, b)))
		},
		color(ratio) {
			if (ratio > 1.001) return '#e9322d'
			if (ratio >= 0.8) return '#eca700'
			return '#46ba61'
		},
		levelClass(pct) {
			return pct > 100 ? 'gp-overdue' : ''
		},
		cellTitle(r, b) {
			const l = this.cellLoad(r, b)
			const abs = this.absentDays(r, b)
			return `${r.displayName} — ${formatDate(b.start)} : ${formatHours(l)} / ${formatHours(abs >= b.days ? 0 : this.capacity(r, b))}`
				+ (abs ? ' — ' + this.n('gestionprojets', '{n} jour d\'absence', '{n} jours d\'absence', abs, { n: abs }) : '')
		},
		taskUrl(tk) {
			return generateUrl('/apps/gestionprojets/projects/{p}/tasks/{t}', { p: tk.projectId, t: tk.taskId })
		},
		goTask(tk) {
			this.$router.push({ name: 'task', params: { id: tk.projectId, taskId: tk.taskId } })
		},
	},
}
</script>

<style scoped lang="scss">
.gp-workload {
	&__scroll {
		overflow-x: auto;
	}

	&__table {
		border-collapse: collapse;
		width: 100%;

		th, td {
			border-bottom: 1px solid var(--color-border);
			padding: 4px;
			font-size: 12px;
		}

		th {
			color: var(--color-text-maxcontrast);
			font-weight: normal;
			white-space: nowrap;

			&.today {
				color: var(--color-primary-element);
				font-weight: bold;
			}
		}

		.num {
			text-align: right;
			white-space: nowrap;
		}
	}

	&__res {
		min-width: 240px;
		max-width: 320px;
		text-align: left;
		position: sticky;
		left: 0;
		background: var(--color-main-background);
		z-index: 1;
	}

	&__row {
		cursor: pointer;

		&:hover td {
			background: var(--color-background-hover);
		}
	}

	&__name {
		display: flex;
		align-items: center;
		gap: 6px;
		font-size: 14px;
	}

	&__icon {
		width: 24px;
		height: 24px;
		border-radius: 6px;
	}

	&__cell {
		min-width: 38px;
		padding: 2px !important;
	}

	&__fill {
		border-radius: 4px;
		height: 24px;
		line-height: 24px;
		text-align: center;
		color: #fff;
		font-weight: bold;
		font-size: 11px;
	}

	&__task td {
		background: var(--color-background-hover);
	}

	&__dot {
		display: inline-block;
		width: 8px;
		height: 8px;
		border-radius: 50%;
		margin: 0 6px 0 22px;
	}

	&__span {
		height: 8px;
		border-radius: 4px;
		opacity: .7;
	}
}

.gp-legend-item {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	font-size: 12px;

	i {
		width: 12px;
		height: 12px;
		border-radius: 3px;
		display: inline-block;
	}
}

.gp-center {
	display: flex;
	justify-content: center;
	padding: 40px;
}

.gp-workload__cell--absent {
	background: repeating-linear-gradient(45deg, rgba(70, 186, 97, .15), rgba(70, 186, 97, .15) 4px, transparent 4px, transparent 8px);
}

.gp-workload__absent {
	font-size: 12px;
}
</style>
