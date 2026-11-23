<template>
	<div class="gp-page">
		<div class="gp-page__header">
			<h2>{{ t('gestionprojets', 'Planning global') }}</h2>
			<NcCheckboxRadioSwitch :checked.sync="onlyOpen">
				{{ t('gestionprojets', 'Projets ouverts uniquement') }}
			</NcCheckboxRadioSwitch>
		</div>
		<p v-if="!rows.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucun projet daté. Renseignez les dates de début et de fin de vos projets pour les voir ici.') }}
		</p>
		<div v-else class="gp-pt">
			<div class="gp-pt__head">
				<div class="gp-pt__label" />
				<div class="gp-pt__scale">
					<div v-for="m in months"
						:key="m.key"
						class="gp-pt__month"
						:style="{ left: m.left + '%', width: m.width + '%' }">
						{{ m.label }}
					</div>
				</div>
			</div>
			<div v-for="r in rows" :key="r.project.id" class="gp-pt__row">
				<router-link class="gp-pt__label" :to="{ name: 'project', params: { id: r.project.id, view: 'gantt' } }">
					<span class="gp-pt__dot" :style="{ background: r.project.color }" />
					{{ r.project.name }}
				</router-link>
				<div class="gp-pt__track">
					<div class="gp-pt__today" :style="{ left: todayPos + '%' }" />
					<router-link class="gp-pt__bar"
						:to="{ name: 'project', params: { id: r.project.id } }"
						:style="{ left: r.left + '%', width: r.width + '%', '--c': r.project.color }"
						:title="r.project.name + ' — ' + formatDate(r.project.startDate) + ' → ' + formatDate(r.project.endDate) + ' — ' + (r.project.progress || 0) + ' %'">
						<span class="gp-pt__progress" :style="{ width: (r.project.progress || 0) + '%' }" />
						<span class="gp-pt__text">{{ r.project.progress || 0 }} %</span>
					</router-link>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'
import { store } from '../store/index.js'
import { toDay, fromDay, todayISO, formatDate } from '../utils/dates.js'

const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']

export default {
	name: 'PortfolioTimeline',
	components: { NcCheckboxRadioSwitch },
	data() {
		return { onlyOpen: true }
	},
	computed: {
		projects() {
			return store.projects.filter((p) => p.startDate && p.endDate && !p.archived
				&& (!this.onlyOpen || ['planned', 'active', 'on_hold'].includes(p.status)))
				.sort((a, b) => a.startDate.localeCompare(b.startDate))
		},
		bounds() {
			const today = toDay(todayISO())
			let min = today - 30
			let max = today + 90
			for (const p of this.projects) {
				min = Math.min(min, toDay(p.startDate))
				max = Math.max(max, toDay(p.endDate))
			}
			const first = fromDay(min).slice(0, 8) + '01'
			return { min: toDay(first), max: max + 15 }
		},
		span() {
			return this.bounds.max - this.bounds.min + 1
		},
		rows() {
			return this.projects.map((p) => {
				const s = toDay(p.startDate) - this.bounds.min
				const e = toDay(p.endDate) - this.bounds.min + 1
				return { project: p, left: s / this.span * 100, width: Math.max(0.5, (e - s) / this.span * 100) }
			})
		},
		months() {
			const out = []
			let d = new Date(this.bounds.min * 86400000)
			while (toDay(d.toISOString().slice(0, 10)) <= this.bounds.max) {
				const start = toDay(d.toISOString().slice(0, 10))
				const next = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 1))
				const end = Math.min(toDay(next.toISOString().slice(0, 10)), this.bounds.max + 1)
				out.push({
					key: start,
					label: MONTHS[d.getUTCMonth()] + (d.getUTCMonth() === 0 || out.length === 0 ? ' ' + d.getUTCFullYear() : ''),
					left: (start - this.bounds.min) / this.span * 100,
					width: (end - start) / this.span * 100,
				})
				d = next
			}
			return out
		},
		todayPos() {
			return (toDay(todayISO()) - this.bounds.min) / this.span * 100
		},
	},
	methods: {
		formatDate,
	},
}
</script>

<style scoped lang="scss">
.gp-pt {
	overflow-x: auto;
	min-width: 0;

	&__head, &__row {
		display: flex;
		min-width: 900px;
	}

	&__label {
		width: 240px;
		flex-shrink: 0;
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 0 8px;
		overflow: hidden;
		white-space: nowrap;
		text-overflow: ellipsis;
		color: inherit;
	}

	&__dot {
		width: 10px;
		height: 10px;
		border-radius: 50%;
		flex-shrink: 0;
	}

	&__scale, &__track {
		position: relative;
		flex: 1;
	}

	&__scale {
		height: 28px;
		border-bottom: 1px solid var(--color-border-dark);
	}

	&__month {
		position: absolute;
		top: 0;
		height: 28px;
		line-height: 28px;
		font-size: 12px;
		padding-left: 4px;
		border-left: 1px solid var(--color-border);
		color: var(--color-text-maxcontrast);
		overflow: hidden;
		white-space: nowrap;
		box-sizing: border-box;
	}

	&__row {
		height: 40px;
		border-bottom: 1px solid var(--color-border);

		&:hover {
			background: var(--color-background-hover);
		}
	}

	&__today {
		position: absolute;
		top: 0;
		bottom: 0;
		width: 2px;
		background: #e9322d;
		z-index: 1;
	}

	&__bar {
		position: absolute;
		top: 9px;
		height: 22px;
		border-radius: 11px;
		background: color-mix(in srgb, var(--c) 30%, var(--color-main-background));
		border: 1px solid var(--c);
		overflow: hidden;
		box-sizing: border-box;
	}

	&__progress {
		position: absolute;
		inset: 0 auto 0 0;
		background: var(--c);
	}

	&__text {
		position: relative;
		font-size: 11px;
		font-weight: bold;
		padding-left: 8px;
		line-height: 20px;
		color: var(--color-main-text);
	}
}
</style>
