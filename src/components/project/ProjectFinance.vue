<template>
	<div class="gp-fin">
		<div v-if="!f" class="gp-loading">
			<NcLoadingIcon :size="32" />
		</div>
		<template v-else>
			<!-- Réglages (responsables) -->
			<form v-if="f.canEdit" class="gp-card gp-fin__settings" @submit.prevent="save">
				<label>
					{{ t('gestionprojets', 'Budget du projet ({c})', { c: cur }) }}
					<input v-model="form.budget"
						type="number"
						min="0"
						step="100"
						:placeholder="t('gestionprojets', 'Somme des tâches : {v}', { v: money(f.tasksBudget) })">
				</label>
				<label>
					{{ t('gestionprojets', 'Taux de refacturation ({c}/h)', { c: cur }) }}
					<input v-model="form.billingRate"
						type="number"
						min="0"
						step="1"
						:placeholder="t('gestionprojets', 'Aucun')">
				</label>
				<NcButton native-type="submit" :disabled="saving || !dirty">
					{{ t('gestionprojets', 'Enregistrer') }}
				</NcButton>
			</form>

			<p v-if="f.missingRates.length" class="gp-fin__warn">
				⚠ {{ t('gestionprojets', 'Taux horaire non renseigné pour {names} : leur temps n\'est pas compté dans le coût. Renseignez-le dans « Ressources ».', { names: f.missingRates.join(', ') }) }}
			</p>
			<p v-if="!f.bac" class="gp-fin__warn">
				{{ t('gestionprojets', 'Aucun budget : indiquez le budget du projet, ou une charge estimée (et le taux horaire des personnes affectées) ou un budget sur les tâches.') }}
			</p>

			<!-- Chiffres clés -->
			<div class="gp-fin__kpis">
				<div class="gp-card gp-fin__kpi">
					<span class="gp-muted">{{ t('gestionprojets', 'Budget') }}</span>
					<strong>{{ money(f.bac) }}</strong>
					<span class="gp-small gp-muted">{{ f.budgetSource === 'project' ? t('gestionprojets', 'budget du projet') : t('gestionprojets', 'somme des tâches') }}</span>
				</div>
				<div class="gp-card gp-fin__kpi">
					<span class="gp-muted">{{ t('gestionprojets', 'Coût réel') }}</span>
					<strong :class="{ 'gp-overdue': f.consumed > 100 }">{{ money(f.ac) }}</strong>
					<span class="gp-small gp-muted">
						<template v-if="f.consumed !== null">{{ t('gestionprojets', '{p} du budget', { p: pct(f.consumed) }) }} · </template>
						{{ t('gestionprojets', '{h} de temps', { h: formatHours(f.hours) }) }}<template v-if="f.expenses"> + {{ t('gestionprojets', '{m} de dépenses', { m: money(f.expenses) }) }}<template v-if="f.parts"> {{ t('gestionprojets', '(dont {m} de pièces)', { m: money(f.parts) }) }}</template></template>
					</span>
				</div>
				<div class="gp-card gp-fin__kpi">
					<span class="gp-muted">{{ t('gestionprojets', 'Travail réalisé (valeur acquise)') }}</span>
					<strong>{{ money(f.ev) }}</strong>
					<span class="gp-small gp-muted">{{ t('gestionprojets', 'prévu à ce jour : {m}', { m: money(f.pv) }) }}</span>
				</div>
				<div class="gp-card gp-fin__kpi" :class="f.vac < 0 ? 'bad' : 'good'">
					<span class="gp-muted">{{ t('gestionprojets', 'Coût prévu à la fin') }}</span>
					<strong>{{ money(f.eac) }}</strong>
					<span class="gp-small" :class="f.vac < 0 ? 'gp-overdue' : 'gp-fin__ok'">
						{{ f.vac < 0 ? t('gestionprojets', 'dépassement prévu : {m}', { m: money(-f.vac) }) : t('gestionprojets', 'marge prévue : {m}', { m: money(f.vac) }) }}
					</span>
				</div>
			</div>

			<!-- Lecture en clair -->
			<div class="gp-card gp-fin__verdict">
				<div class="gp-fin__bars">
					<div v-for="b in bars" :key="b.label" class="gp-fin__bar">
						<span>{{ b.label }}</span>
						<span class="gp-fin__track"><span :style="{ width: Math.min(100, b.value) + '%', background: b.color }" /></span>
						<strong>{{ b.value !== null ? pct(b.value) : '—' }}</strong>
					</div>
				</div>
				<ul>
					<li v-for="(m, i) in messages" :key="i" :class="m.level">
						{{ m.text }}
					</li>
				</ul>
			</div>

			<!-- Courbe en S -->
			<div v-if="f.curve.length > 1 && f.bac" class="gp-card">
				<h3>{{ t('gestionprojets', 'Prévu et dépensé (cumul)') }}</h3>
				<svg :viewBox="`0 0 ${W} ${H}`" class="gp-fin__chart" role="img" :aria-label="t('gestionprojets', 'Courbe du budget prévu et du coût réel')">
					<line v-for="g in grid"
						:key="'g' + g.v"
						:x1="P"
						:x2="W - 10"
						:y1="g.y"
						:y2="g.y"
						class="grid" />
					<text v-for="g in grid"
						:key="'t' + g.v"
						:x="P - 6"
						:y="g.y + 4"
						text-anchor="end"
						class="axis">{{ short(g.v) }}</text>
					<line :x1="P"
						:x2="W - 10"
						:y1="y(f.bac)"
						:y2="y(f.bac)"
						class="bac" />
					<text :x="W - 12" :y="y(f.bac) - 5" text-anchor="end" class="axis">{{ t('gestionprojets', 'Budget') }}</text>
					<line v-if="todayX !== null"
						:x1="todayX"
						:x2="todayX"
						:y1="10"
						:y2="H - 24"
						class="today" />
					<polyline :points="pvPoints" class="pv" />
					<polyline :points="acPoints" class="ac" />
					<circle v-if="todayX !== null"
						:cx="todayX"
						:cy="y(f.ev)"
						r="5"
						class="ev" />
					<text v-for="(l, i) in xLabels"
						:key="'x' + i"
						:x="l.x"
						:y="H - 6"
						text-anchor="middle"
						class="axis">{{ l.text }}</text>
				</svg>
				<div class="gp-fin__legend gp-small">
					<span><i class="pv" /> {{ t('gestionprojets', 'Budget prévu selon le planning') }}</span>
					<span><i class="ac" /> {{ t('gestionprojets', 'Coût réel') }}</span>
					<span><i class="ev" /> {{ t('gestionprojets', 'Travail réalisé aujourd\'hui') }}</span>
				</div>
			</div>

			<!-- Phases -->
			<div v-if="f.phases.length" class="gp-card">
				<h3>{{ t('gestionprojets', 'Par phase') }}</h3>
				<table class="gp-fin__table">
					<thead>
						<tr>
							<th>{{ t('gestionprojets', 'Phase') }}</th>
							<th>{{ t('gestionprojets', 'Budget') }}</th>
							<th>{{ t('gestionprojets', 'Coût réel') }}</th>
							<th>{{ t('gestionprojets', 'Réalisé') }}</th>
							<th>{{ t('gestionprojets', 'Prévu à la fin') }}</th>
							<th>{{ t('gestionprojets', 'Écart') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="p in f.phases" :key="p.id">
							<td>
								<a href="#" @click.prevent="openTask(p.id)">{{ p.title }}</a>
								<span v-if="p.manualBudget" class="gp-muted gp-small" :title="t('gestionprojets', 'Budget saisi sur la phase')"> ✎</span>
							</td>
							<td>{{ money(p.bac) }}</td>
							<td>{{ money(p.ac) }} <span v-if="p.consumed !== null" class="gp-muted gp-small">({{ pct(p.consumed) }})</span></td>
							<td>{{ money(p.ev) }}</td>
							<td>{{ money(p.eac) }}</td>
							<td :class="p.vac < 0 ? 'gp-overdue' : 'gp-fin__ok'">
								{{ p.vac < 0 ? '−' : '+' }}{{ money(Math.abs(p.vac)) }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Refacturation -->
			<div class="gp-card">
				<h3>{{ t('gestionprojets', 'Heures facturables') }}</h3>
				<div class="gp-fin__billing">
					<select v-model="period" @change="load">
						<option value="month">
							{{ t('gestionprojets', 'Ce mois-ci') }}
						</option>
						<option value="last">
							{{ t('gestionprojets', 'Le mois dernier') }}
						</option>
						<option value="all">
							{{ t('gestionprojets', 'Depuis le début') }}
						</option>
					</select>
					<span><strong>{{ formatHours(f.billing.periodHours) }}</strong> {{ t('gestionprojets', 'facturables') }}</span>
					<span v-if="f.billing.rate !== null">
						× {{ money(f.billing.rate) }}/h = <strong>{{ money(f.billing.periodAmount) }}</strong> {{ t('gestionprojets', 'à refacturer') }}
					</span>
					<span v-else class="gp-muted">{{ t('gestionprojets', 'Indiquez un taux de refacturation pour obtenir le montant.') }}</span>
				</div>
				<p class="gp-muted gp-small">
					{{ t('gestionprojets', 'Total depuis le début : {h}', { h: formatHours(f.billing.billableHours) }) }}<template v-if="f.billing.amount !== null"> · {{ money(f.billing.amount) }}</template>.
					{{ t('gestionprojets', 'Le détail est exportable depuis « Feuilles de temps » (valideurs) ou l\'onglet « Temps ».') }}
				</p>
			</div>

			<details class="gp-fin__help gp-small">
				<summary>{{ t('gestionprojets', 'Comment ces chiffres sont-ils calculés ?') }}</summary>
				<p>{{ t('gestionprojets', 'Budget d\'une tâche : le budget saisi sur la tâche, sinon sa charge estimée × le taux horaire des personnes affectées. Le budget du projet, s\'il est renseigné, remplace la somme des tâches.') }}</p>
				<p>{{ t('gestionprojets', 'Prévu à ce jour : la part du budget de chaque tâche qui devrait être faite aujourd\'hui d\'après ses dates. Travail réalisé : le budget de chaque tâche × son avancement.') }}</p>
				<p>{{ t('gestionprojets', 'Coût réel : temps saisi × taux horaire de chacun, plus les dépenses Cospend. Coût prévu à la fin : si l\'on dépense plus vite qu\'on n\'avance, la tendance est prolongée jusqu\'à la fin ; sinon coût réel + reste du budget.') }}</p>
				<p v-if="f.thresholds.length">
					{{ t('gestionprojets', 'Les responsables sont prévenus quand le budget est consommé à {t} %, et quand un dépassement est prévu.', { t: f.thresholds.join(' %, ') }) }}
				</p>
			</details>
		</template>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../../services/api.js'
import { store, actions } from '../../store/index.js'
import { formatHours, formatMoney, todayISO, parseDate } from '../../utils/dates.js'

export default {
	name: 'ProjectFinance',
	components: { NcButton, NcLoadingIcon },
	data() {
		return { f: null, form: { budget: '', billingRate: '' }, saving: false, period: 'month', W: 760, H: 260, P: 64 }
	},
	computed: {
		projectId() {
			return store.project.id
		},
		cur() {
			return this.f?.currency === 'EUR' ? '€' : this.f?.currency
		},
		dirty() {
			const n = (v) => (v === '' || v === null || v === undefined ? null : Number(v))
			return n(this.form.budget) !== n(this.f.budget) || n(this.form.billingRate) !== n(this.f.billing.rate)
		},
		bars() {
			return [
				{ label: this.t('gestionprojets', 'Prévu à ce jour'), value: this.f.plannedProgress, color: '#8a8a8a' },
				{ label: this.t('gestionprojets', 'Réalisé'), value: this.f.earnedProgress, color: '#0082c9' },
				{ label: this.t('gestionprojets', 'Budget consommé'), value: this.f.consumed, color: this.f.consumed > (this.f.earnedProgress ?? 0) + 5 ? '#e9322d' : '#46ba61' },
			]
		},
		messages() {
			const f = this.f
			const out = []
			if (f.cpi === null) {
				out.push({ level: 'info', text: this.t('gestionprojets', 'Aucun coût enregistré pour le moment.') })
			} else if (f.cpi < 0.95) {
				out.push({ level: 'bad', text: this.t('gestionprojets', 'On dépense plus vite qu\'on n\'avance : chaque {a} dépensés n\'ont produit que {b} de travail.', { a: this.money(100), b: this.money(Math.round(f.cpi * 100)) }) })
			} else {
				out.push({ level: 'good', text: this.t('gestionprojets', 'Les dépenses sont en ligne avec l\'avancement.') })
			}
			if (f.spi !== null && f.spi < 0.9) {
				out.push({ level: 'bad', text: this.t('gestionprojets', 'Le projet prend du retard : {e} du travail est fait alors que {p} était prévu à cette date.', { e: this.pct(f.earnedProgress), p: this.pct(f.plannedProgress) }) })
			} else if (f.spi !== null) {
				out.push({ level: 'good', text: this.t('gestionprojets', 'L\'avancement suit le planning ({e} réalisé pour {p} prévu).', { e: this.pct(f.earnedProgress), p: this.pct(f.plannedProgress) }) })
			}
			if (f.vac < 0) {
				out.push({ level: 'bad', text: this.t('gestionprojets', 'À ce rythme, le projet coûtera {m} de plus que prévu.', { m: this.money(-f.vac) }) })
			}
			return out
		},
		maxY() {
			const vals = [this.f.bac, this.f.eac, ...this.f.curve.map((c) => c.pv), ...this.f.curve.map((c) => c.ac || 0)]
			return Math.max(1, ...vals) * 1.08
		},
		grid() {
			const step = this.niceStep(this.maxY / 4)
			const out = []
			for (let v = 0; v <= this.maxY; v += step) out.push({ v, y: this.y(v) })
			return out
		},
		pvPoints() {
			return this.f.curve.map((c, i) => this.x(i) + ',' + this.y(c.pv)).join(' ')
		},
		acPoints() {
			return this.f.curve.map((c, i) => (c.ac === null ? null : this.x(i) + ',' + this.y(c.ac))).filter(Boolean).join(' ')
		},
		todayX() {
			const today = todayISO()
			const idx = this.f.curve.findIndex((c, i) => c.week <= today && (!this.f.curve[i + 1] || this.f.curve[i + 1].week > today))
			return idx >= 0 ? this.x(idx) : null
		},
		xLabels() {
			const n = this.f.curve.length
			const every = Math.max(1, Math.ceil(n / 8))
			return this.f.curve.map((c, i) => ({ i, c })).filter(({ i }) => i % every === 0)
				.map(({ i, c }) => ({ x: this.x(i), text: parseDate(c.week).toLocaleDateString(undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' }) }))
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatHours,
		pct(v) {
			return (v ?? 0).toLocaleString(undefined, { maximumFractionDigits: 1 }) + ' %'
		},
		money(v) {
			return formatMoney(v ?? 0, this.f?.currency || 'EUR')
		},
		short(v) {
			return v >= 1000 ? Math.round(v / 100) / 10 + ' k' : String(Math.round(v))
		},
		niceStep(raw) {
			const p = Math.pow(10, Math.floor(Math.log10(Math.max(1, raw))))
			const n = raw / p
			return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p
		},
		x(i) {
			const n = Math.max(1, this.f.curve.length - 1)
			return this.P + (i / n) * (this.W - this.P - 10)
		},
		y(v) {
			return this.H - 24 - (v / this.maxY) * (this.H - 34)
		},
		range() {
			const today = todayISO()
			if (this.period === 'all') return {}
			const d = parseDate(today)
			const first = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + (this.period === 'last' ? -1 : 0), 1))
			const last = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0))
			return { from: first.toISOString().slice(0, 10), to: last.toISOString().slice(0, 10) }
		},
		async load() {
			try {
				this.f = await api.projectFinance(this.projectId, this.range())
				this.form = { budget: this.f.budget ?? '', billingRate: this.f.billing.rate ?? '' }
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async save() {
			this.saving = true
			try {
				await api.updateProjectFinance(this.projectId, { budget: this.form.budget === '' ? null : this.form.budget, billingRate: this.form.billingRate === '' ? null : this.form.billingRate })
				await this.load()
				showSuccess(this.t('gestionprojets', 'Enregistré'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
		openTask(id) {
			actions.openTask(id)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-fin {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 4px 0 24px;

	h3 {
		margin: 0 0 10px;
	}

	&__settings {
		display: flex;
		gap: 16px;
		align-items: flex-end;
		flex-wrap: wrap;

		label {
			display: flex;
			flex-direction: column;
			gap: 4px;
		}

		input {
			width: 220px;
		}
	}

	&__warn {
		margin: 0;
		padding: 8px 12px;
		border-radius: 8px;
		background: #fff4e0;
		color: #7a4f00;
	}

	&__kpis {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
		gap: 12px;
	}

	&__kpi {
		display: flex;
		flex-direction: column;
		gap: 2px;
		border-top: 4px solid var(--color-primary-element);

		strong {
			font-size: 24px;
		}

		&.bad {
			border-top-color: #e9322d;
		}

		&.good {
			border-top-color: #46ba61;
		}
	}

	&__ok {
		color: #2d7a46;
	}

	&__verdict {
		display: grid;
		grid-template-columns: minmax(260px, 1fr) 2fr;
		gap: 20px;

		ul {
			margin: 0;
			padding: 0;
			list-style: none;
		}

		li {
			padding: 4px 0 4px 26px;
			position: relative;

			&::before {
				position: absolute;
				left: 0;
			}

			&.good::before { content: '✅'; }
			&.bad::before { content: '⚠️'; }
			&.info::before { content: 'ℹ️'; }
		}
	}

	&__bars {
		display: flex;
		flex-direction: column;
		gap: 8px;
	}

	&__bar {
		display: grid;
		grid-template-columns: 130px 1fr 60px;
		align-items: center;
		gap: 8px;

		strong {
			text-align: right;
		}
	}

	&__track {
		height: 10px;
		border-radius: 5px;
		background: var(--color-background-dark);
		overflow: hidden;

		span {
			display: block;
			height: 100%;
		}
	}

	&__chart {
		width: 100%;
		max-width: 900px;
		height: auto;

		.grid {
			stroke: var(--color-border);
		}

		.axis {
			font-size: 11px;
			fill: var(--color-text-maxcontrast);
		}

		.bac {
			stroke: #e9322d;
			stroke-dasharray: 2 4;
		}

		.today {
			stroke: var(--color-primary-element);
			stroke-dasharray: 3 3;
		}

		.pv {
			fill: none;
			stroke: #8a8a8a;
			stroke-width: 2;
			stroke-dasharray: 6 4;
		}

		.ac {
			fill: none;
			stroke: #e67e22;
			stroke-width: 2.5;
		}

		.ev {
			fill: #0082c9;
		}
	}

	&__legend {
		display: flex;
		gap: 18px;
		flex-wrap: wrap;

		i {
			display: inline-block;
			width: 18px;
			height: 3px;
			vertical-align: middle;
			margin-right: 4px;

			&.pv { background: #8a8a8a; }
			&.ac { background: #e67e22; }
			&.ev { background: #0082c9; width: 9px; height: 9px; border-radius: 50%; }
		}
	}

	&__table {
		width: 100%;
		border-collapse: collapse;

		th, td {
			text-align: right;
			padding: 6px 8px;
			border-bottom: 1px solid var(--color-border);
			white-space: nowrap;
		}

		th:first-child, td:first-child {
			text-align: left;
			white-space: normal;
		}
	}

	&__billing {
		display: flex;
		gap: 12px;
		align-items: center;
		flex-wrap: wrap;
	}

	&__help p {
		margin: 6px 0;
	}
}

@media (max-width: 800px) {
	.gp-fin__verdict {
		grid-template-columns: 1fr;
	}
}
</style>
