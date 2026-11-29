<template>
	<div class="gp-page gp-ts">
		<div class="gp-ts__head">
			<h2>{{ t('gestionprojets', 'Feuilles de temps') }}</h2>
			<div v-if="canApprove" class="gp-ts__tabs">
				<NcButton :type="tab === 'week' ? 'primary' : 'tertiary'" @click="setTab('week')">
					{{ t('gestionprojets', 'Ma semaine') }}
				</NcButton>
				<NcButton :type="tab === 'approvals' ? 'primary' : 'tertiary'" @click="setTab('approvals')">
					{{ t('gestionprojets', 'À valider') }}
					<span v-if="approvals && approvals.pending.length" class="gp-ts__badge">{{ approvals.pending.length }}</span>
				</NcButton>
			</div>
		</div>

		<!-- Ma semaine (ou celle d'une personne, pour le valideur) -->
		<template v-if="tab === 'week'">
			<div class="gp-ts__nav">
				<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Semaine précédente')" @click="go(-1)">
					‹
				</NcButton>
				<strong v-if="sheet">{{ weekLabel(sheet) }}</strong>
				<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Semaine suivante')" @click="go(1)">
					›
				</NcButton>
				<NcButton v-if="sheet && !sheet.current" type="tertiary" @click="week = ''; load()">
					{{ t('gestionprojets', 'Cette semaine') }}
				</NcButton>
				<span v-if="viewUser" class="gp-ts__who">
					{{ t('gestionprojets', 'Feuille de {name}', { name: sheet ? sheet.displayName : viewUser }) }}
					<NcButton type="tertiary" @click="viewUser = ''; load()">{{ t('gestionprojets', 'Revenir à la mienne') }}</NcButton>
				</span>
			</div>

			<div v-if="!sheet" class="gp-loading">
				<NcLoadingIcon :size="32" />
			</div>
			<template v-else>
				<div class="gp-card gp-ts__status" :class="'is-' + sheet.status">
					<span class="gp-ts__pill">{{ statusLabel(sheet.status) }}</span>
					<span>
						<strong>{{ fmtH(sheet.total) }}</strong> / {{ fmtH(sheet.expected) }} {{ t('gestionprojets', 'attendues') }}
						<span class="gp-muted"> · {{ t('gestionprojets', '{h} facturables', { h: fmtH(sheet.billable) }) }}</span>
					</span>
					<span v-if="sheet.decidedByName && sheet.status !== 'draft'" class="gp-muted gp-small">
						{{ t('gestionprojets', 'par {name}, {when}', { name: sheet.decidedByName, when: relativeTime(sheet.decidedAt) }) }}
					</span>
					<span class="gp-ts__spacer" />
					<template v-if="!viewUser">
						<NcButton v-if="editable" type="primary" :disabled="busy" @click="submit">
							{{ sheet.status === 'rejected' ? t('gestionprojets', 'Soumettre à nouveau') : t('gestionprojets', 'Soumettre la semaine') }}
						</NcButton>
						<NcButton v-else-if="sheet.status === 'submitted'" :disabled="busy" @click="recall">
							{{ t('gestionprojets', 'Rappeler pour modifier') }}
						</NcButton>
					</template>
					<template v-else-if="sheet.canApprove && sheet.id">
						<template v-if="sheet.status === 'submitted'">
							<NcButton type="primary" :disabled="busy" @click="decide(sheet.id, 'approve')">
								{{ t('gestionprojets', 'Valider') }}
							</NcButton>
							<NcButton :disabled="busy" @click="decide(sheet.id, 'reject')">
								{{ t('gestionprojets', 'Renvoyer') }}
							</NcButton>
						</template>
						<NcButton v-else-if="sheet.status === 'approved'" :disabled="busy" @click="decide(sheet.id, 'reopen')">
							{{ t('gestionprojets', 'Rouvrir') }}
						</NcButton>
					</template>
				</div>
				<p v-if="sheet.comment" class="gp-ts__comment" :class="{ warn: sheet.status === 'rejected' }">
					💬 {{ sheet.comment }}
				</p>

				<div class="gp-ts__table-wrap">
					<table class="gp-ts__table">
						<thead>
							<tr>
								<th class="gp-ts__task">
									{{ t('gestionprojets', 'Tâche') }}
								</th>
								<th v-for="d in sheet.days" :key="d" :class="{ today: d === today, off: !isWorking(d) }">
									{{ dayName(d) }}<br><span class="gp-muted">{{ d.slice(8) }}</span>
								</th>
								<th>{{ t('gestionprojets', 'Total') }}</th>
							</tr>
						</thead>
						<tbody>
							<tr v-if="!sheet.rows.length">
								<td :colspan="sheet.days.length + 2" class="gp-muted">
									{{ t('gestionprojets', 'Aucun temps saisi cette semaine.') }}
								</td>
							</tr>
							<tr v-for="r in sheet.rows" :key="r.taskId">
								<td class="gp-ts__task">
									<span class="gp-ts__dot" :style="{ background: r.projectColor || 'var(--color-primary-element)' }" />
									<router-link :to="{ name: 'task', params: { id: r.projectId, taskId: r.taskId } }">
										{{ r.taskTitle }}
									</router-link>
									<span class="gp-muted gp-small">{{ r.projectName }}</span>
								</td>
								<td v-for="d in sheet.days" :key="d" :class="{ today: d === today, off: !isWorking(d) }">
									{{ r.days[d] ? fmtH(r.days[d]) : '' }}
								</td>
								<td><strong>{{ fmtH(r.total) }}</strong></td>
							</tr>
						</tbody>
						<tfoot>
							<tr>
								<td class="gp-ts__task">
									{{ t('gestionprojets', 'Total par jour') }}
								</td>
								<td v-for="d in sheet.days" :key="d" :class="{ today: d === today, off: !isWorking(d) }">
									{{ sheet.byDay[d] ? fmtH(sheet.byDay[d]) : '' }}
								</td>
								<td><strong>{{ fmtH(sheet.total) }}</strong></td>
							</tr>
						</tfoot>
					</table>
				</div>

				<!-- Saisie rapide -->
				<form v-if="editable && !viewUser" class="gp-card gp-ts__add" @submit.prevent="addEntry">
					<strong>{{ t('gestionprojets', 'Ajouter du temps') }}</strong>
					<select v-model="entry.taskId" required>
						<option :value="null" disabled>
							{{ t('gestionprojets', 'Tâche…') }}
						</option>
						<option v-for="tk in taskChoices" :key="tk.id" :value="tk.id">
							{{ tk.projectName }} — {{ tk.title }}
						</option>
					</select>
					<select v-model="entry.date">
						<option v-for="d in sheet.days" :key="d" :value="d">
							{{ dayName(d) }} {{ d.slice(8) }}
						</option>
					</select>
					<input v-model="entry.hours"
						type="text"
						inputmode="decimal"
						class="gp-ts__hours"
						:placeholder="t('gestionprojets', 'Heures')"
						required>
					<input v-model="entry.comment" type="text" :placeholder="t('gestionprojets', 'Commentaire (facultatif)')">
					<NcButton native-type="submit" :disabled="!entry.taskId || !entry.hours || busy">
						{{ t('gestionprojets', 'Ajouter') }}
					</NcButton>
				</form>
				<p v-else-if="!viewUser && sheet.status !== 'draft'" class="gp-muted gp-small">
					{{ sheet.status === 'approved'
						? t('gestionprojets', 'Semaine validée : ses temps ne peuvent plus être modifiés.')
						: t('gestionprojets', 'Semaine soumise : rappelez-la pour modifier ses temps.') }}
				</p>

				<details v-if="sheet.rows.length" class="gp-ts__details">
					<summary>{{ t('gestionprojets', 'Détail des saisies') }}</summary>
					<ul>
						<li v-for="e in allEntries" :key="e.id">
							<span>{{ dayName(e.date) }} {{ e.date.slice(8) }}</span>
							<strong>{{ fmtH(e.hours) }}</strong>
							<span>{{ e.taskTitle }}</span>
							<span class="gp-muted">{{ e.comment }}</span>
							<NcButton v-if="editable && !viewUser" type="tertiary" @click="removeEntry(e)">
								{{ t('gestionprojets', 'Supprimer') }}
							</NcButton>
						</li>
					</ul>
				</details>

				<div v-if="!viewUser && history.length" class="gp-ts__history">
					<h3>{{ t('gestionprojets', 'Semaines précédentes') }}</h3>
					<button v-for="h in history"
						:key="h.week"
						class="gp-ts__hist"
						:class="'is-' + h.status"
						@click="week = h.week; load()">
						<span>{{ t('gestionprojets', 'S{n}', { n: Number(h.week.slice(6)) }) }}</span>
						<strong>{{ fmtH(h.total) }}</strong>
						<span class="gp-small">{{ statusLabel(h.status) }}</span>
					</button>
				</div>
			</template>
		</template>

		<!-- Valideur -->
		<template v-else>
			<div v-if="!approvals" class="gp-loading">
				<NcLoadingIcon :size="32" />
			</div>
			<template v-else>
				<h3>{{ t('gestionprojets', 'En attente de validation') }}</h3>
				<p v-if="!approvals.pending.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucune feuille de temps en attente.') }}
				</p>
				<div v-for="p in approvals.pending" :key="p.id" class="gp-card gp-ts__pending">
					<div>
						<strong>{{ p.displayName }}</strong>
						<span class="gp-muted"> · {{ weekLabel(p) }}</span>
						<div class="gp-small">
							<span :class="{ 'gp-overdue': p.hours < p.expected }">{{ fmtH(p.hours) }}</span> / {{ fmtH(p.expected) }}
							<span class="gp-muted"> · {{ t('gestionprojets', 'soumise {when}', { when: relativeTime(p.submittedAt) }) }}</span>
						</div>
						<div v-if="p.comment" class="gp-small">
							💬 {{ p.comment }}
						</div>
					</div>
					<span class="gp-ts__spacer" />
					<NcButton type="tertiary" @click="openSheet(p.userId, p.week)">
						{{ t('gestionprojets', 'Voir le détail') }}
					</NcButton>
					<NcButton type="primary" :disabled="busy" @click="decide(p.id, 'approve')">
						{{ t('gestionprojets', 'Valider') }}
					</NcButton>
					<NcButton :disabled="busy" @click="decide(p.id, 'reject')">
						{{ t('gestionprojets', 'Renvoyer') }}
					</NcButton>
				</div>

				<h3>{{ t('gestionprojets', 'Suivi de la {w}', { w: weekLabel(approvals) }) }}</h3>
				<table v-if="approvals.people.length" class="gp-ts__people">
					<tr v-for="p in approvals.people" :key="p.userId">
						<td>{{ p.displayName }}</td>
						<td :class="{ 'gp-overdue': p.hours < p.expected }">
							{{ fmtH(p.hours) }} / {{ fmtH(p.expected) }}
						</td>
						<td><span class="gp-ts__pill" :class="'is-' + p.status">{{ statusLabel(p.status) }}</span></td>
						<td>
							<NcButton type="tertiary" @click="openSheet(p.userId, approvals.week)">
								{{ t('gestionprojets', 'Voir') }}
							</NcButton>
						</td>
					</tr>
				</table>
				<p v-else class="gp-muted">
					{{ t('gestionprojets', 'Aucun temps saisi cette semaine-là.') }}
				</p>

				<div class="gp-card gp-ts__export">
					<strong>{{ t('gestionprojets', 'Export pour la paie ou la facturation (CSV)') }}</strong>
					<label>{{ t('gestionprojets', 'Du') }} <input v-model="exp.from" type="date"></label>
					<label>{{ t('gestionprojets', 'Au') }} <input v-model="exp.to" type="date"></label>
					<NcCheckboxRadioSwitch :checked.sync="exp.approvedOnly">
						{{ t('gestionprojets', 'Semaines validées uniquement') }}
					</NcCheckboxRadioSwitch>
					<NcButton :href="exportUrl" :disabled="!exp.from || !exp.to">
						{{ t('gestionprojets', 'Télécharger') }}
					</NcButton>
				</div>
			</template>
		</template>
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { loadState } from '@nextcloud/initial-state'
import { api, errorMessage } from '../services/api.js'
import { todayISO, addDays, formatHours, relativeTime, parseDate } from '../utils/dates.js'

export default {
	name: 'Timesheets',
	components: { NcButton, NcCheckboxRadioSwitch, NcLoadingIcon },
	data() {
		const today = todayISO()
		return {
			tab: 'week',
			week: '',
			viewUser: '',
			sheet: null,
			history: [],
			approvals: null,
			canApprove: false,
			myTasks: [],
			busy: false,
			today,
			entry: { taskId: null, date: today, hours: '', comment: '' },
			exp: { from: addDays(today, -30), to: today, approvedOnly: true },
			workingDays: loadState('gestionprojets', 'config', {}).workingDays || [1, 2, 3, 4, 5],
		}
	},
	computed: {
		editable() {
			return this.sheet && ['draft', 'rejected'].includes(this.sheet.status)
		},
		allEntries() {
			return (this.sheet?.rows || []).flatMap((r) => r.entries.map((e) => ({ ...e, taskTitle: r.taskTitle })))
				.sort((a, b) => a.date.localeCompare(b.date))
		},
		taskChoices() {
			const seen = new Map()
			for (const r of this.sheet?.rows || []) seen.set(r.taskId, { id: r.taskId, title: r.taskTitle, projectName: r.projectName })
			for (const tk of this.myTasks) if (!seen.has(tk.id)) seen.set(tk.id, { id: tk.id, title: tk.title, projectName: tk.projectName })
			return [...seen.values()].sort((a, b) => (a.projectName + a.title).localeCompare(b.projectName + b.title))
		},
		exportUrl() {
			return generateUrl('/apps/gestionprojets/api/v1/timesheets/export') + '?from=' + this.exp.from + '&to=' + this.exp.to + '&approvedOnly=' + (this.exp.approvedOnly ? 1 : 0)
		},
	},
	created() {
		const hash = window.location.hash.replace('#', '')
		if (hash.startsWith('week=')) this.week = hash.slice(5)
		this.load()
		api.myTasks().then((list) => { this.myTasks = list }).catch(() => {})
		if (hash === 'approvals') this.setTab('approvals')
	},
	methods: {
		formatHours,
		relativeTime,
		fmtH(h) {
			return formatHours(h || 0)
		},
		isWorking(d) {
			return this.workingDays.includes(parseDate(d).getUTCDay())
		},
		dayName(d) {
			return parseDate(d).toLocaleDateString(undefined, { weekday: 'short', timeZone: 'UTC' })
		},
		weekLabel(s) {
			const from = s.from
			return this.t('gestionprojets', 'Semaine {n} — du {from} au {to}', {
				n: Number(s.week.slice(6)),
				from: parseDate(from).toLocaleDateString(undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' }),
				to: parseDate(addDays(from, 6)).toLocaleDateString(undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' }),
			})
		},
		statusLabel(s) {
			return {
				draft: this.t('gestionprojets', 'Non soumise'),
				submitted: this.t('gestionprojets', 'En attente de validation'),
				approved: this.t('gestionprojets', 'Validée'),
				rejected: this.t('gestionprojets', 'À corriger'),
			}[s] || s
		},
		setTab(tab) {
			this.tab = tab
			if (tab === 'approvals') this.loadApprovals()
		},
		async load() {
			try {
				this.sheet = await api.timesheetWeek(this.week, this.viewUser)
				this.week = this.sheet.week
				this.canApprove = this.sheet.canApprove
				if (!this.entry.date || !this.sheet.days.includes(this.entry.date)) {
					this.entry.date = this.sheet.days.includes(this.today) ? this.today : this.sheet.days[0]
				}
				if (!this.viewUser) this.history = (await api.timesheetHistory()).filter((h) => h.week !== this.sheet.week)
				if (this.canApprove && !this.approvals) this.loadApprovals()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async loadApprovals() {
			try {
				this.approvals = await api.timesheetApprovals()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		go(delta) {
			const monday = addDays(this.sheet.from, delta * 7)
			const d = parseDate(monday)
			// semaine ISO du lundi
			const thursday = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate() + 3))
			const yearStart = new Date(Date.UTC(thursday.getUTCFullYear(), 0, 1))
			const n = Math.ceil(((thursday - yearStart) / 86400000 + 1) / 7)
			this.week = thursday.getUTCFullYear() + '-W' + String(n).padStart(2, '0')
			this.load()
		},
		openSheet(userId, week) {
			this.viewUser = userId
			this.week = week
			this.tab = 'week'
			this.sheet = null
			this.load()
		},
		async submit() {
			const total = this.sheet.total
			if (total < this.sheet.expected && !window.confirm(this.t('gestionprojets', '{h} saisies pour {e} attendues. Soumettre quand même ?', { h: this.fmtH(total), e: this.fmtH(this.sheet.expected) }))) return
			this.busy = true
			try {
				this.sheet = await api.submitTimesheet(this.sheet.week)
				showSuccess(this.t('gestionprojets', 'Semaine soumise à validation'))
				this.history = (await api.timesheetHistory()).filter((h) => h.week !== this.sheet.week)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async recall() {
			this.busy = true
			try {
				this.sheet = await api.recallTimesheet(this.sheet.week)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async decide(id, decision) {
			let comment = ''
			if (decision === 'reject') {
				comment = window.prompt(this.t('gestionprojets', 'Que faut-il corriger ?'))
				if (!comment) return
			}
			this.busy = true
			try {
				const res = await api.decideTimesheet(id, decision, comment)
				if (this.viewUser) this.sheet = res
				showSuccess(decision === 'approve' ? this.t('gestionprojets', 'Feuille de temps validée') : decision === 'reject' ? this.t('gestionprojets', 'Feuille de temps renvoyée') : this.t('gestionprojets', 'Semaine rouverte'))
				this.loadApprovals()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async addEntry() {
			const hours = Number(String(this.entry.hours).replace(',', '.'))
			if (!(hours > 0 && hours <= 24)) {
				showError(this.t('gestionprojets', 'Durée invalide (0 à 24 h)'))
				return
			}
			this.busy = true
			try {
				await api.addTimeEntry(this.entry.taskId, { hours, date: this.entry.date, comment: this.entry.comment || null })
				this.entry.hours = ''
				this.entry.comment = ''
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async removeEntry(e) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer cette saisie ?'))) return
			try {
				await api.deleteTimeEntry(e.id)
				await this.load()
			} catch (err) {
				showError(errorMessage(err))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-ts {
	padding: 16px 16px 16px 56px;
	display: flex;
	flex-direction: column;
	gap: 14px;

	&__head {
		display: flex;
		align-items: center;
		gap: 16px;
		flex-wrap: wrap;

		h2 {
			margin: 0;
		}
	}

	&__tabs {
		display: flex;
		gap: 4px;
	}

	&__badge {
		margin-left: 6px;
		background: #c9302c;
		color: #fff;
		border-radius: 9px;
		padding: 0 6px;
		font-size: 12px;
	}

	&__nav {
		display: flex;
		align-items: center;
		gap: 6px;
		flex-wrap: wrap;
	}

	&__who {
		margin-left: 12px;
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__status {
		display: flex;
		align-items: center;
		gap: 12px;
		flex-wrap: wrap;
		border-left: 5px solid #8a8a8a;

		&.is-submitted { border-left-color: #9b59b6; }
		&.is-approved { border-left-color: #46ba61; }
		&.is-rejected { border-left-color: #e9322d; }
	}

	&__pill {
		padding: 2px 10px;
		border-radius: 12px;
		background: var(--color-background-dark);
		font-weight: 600;
		font-size: 13px;

		&.is-submitted { background: #f1e6f6; color: #6c3483; }
		&.is-approved { background: #e8f5ee; color: #1d5c37; }
		&.is-rejected { background: #fde8e7; color: #a42a24; }
	}

	&__status.is-submitted &__pill { background: #f1e6f6; color: #6c3483; }
	&__status.is-approved &__pill { background: #e8f5ee; color: #1d5c37; }
	&__status.is-rejected &__pill { background: #fde8e7; color: #a42a24; }

	&__spacer {
		flex: 1;
	}

	&__comment {
		margin: 0;
		padding: 8px 12px;
		border-radius: 8px;
		background: var(--color-background-hover);

		&.warn {
			background: #fde8e7;
			color: #a42a24;
		}
	}

	&__table-wrap {
		overflow-x: auto;
	}

	&__table {
		width: 100%;
		border-collapse: collapse;

		th, td {
			padding: 8px 6px;
			text-align: center;
			border-bottom: 1px solid var(--color-border);
			white-space: nowrap;
			font-variant-numeric: tabular-nums;
		}

		th {
			font-weight: 600;
			font-size: 13px;
		}

		.today {
			background: var(--color-primary-element-light);
		}

		.off {
			color: var(--color-text-maxcontrast);
			background: var(--color-background-hover);
		}

		tfoot td {
			font-weight: 600;
			border-bottom: none;
		}
	}

	&__task {
		text-align: left !important;
		white-space: normal !important;
		min-width: 220px;

		a {
			font-weight: 600;
			margin-right: 6px;
		}
	}

	&__dot {
		display: inline-block;
		width: 9px;
		height: 9px;
		border-radius: 50%;
		margin-right: 6px;
	}

	&__add, &__export {
		display: flex;
		align-items: center;
		gap: 8px;
		flex-wrap: wrap;

		select {
			max-width: 340px;
		}
	}

	&__hours {
		width: 90px;
	}

	&__details {
		ul {
			list-style: none;
			padding: 0;
		}

		li {
			display: flex;
			gap: 12px;
			align-items: center;
			padding: 4px 0;
			border-bottom: 1px solid var(--color-border);
		}
	}

	&__history {
		display: flex;
		gap: 8px;
		flex-wrap: wrap;
		align-items: center;

		h3 {
			width: 100%;
			margin: 0;
		}
	}

	&__hist {
		display: flex;
		flex-direction: column;
		align-items: center;
		min-width: 92px;
		border-top: 4px solid #8a8a8a;

		&.is-submitted { border-top-color: #9b59b6; }
		&.is-approved { border-top-color: #46ba61; }
		&.is-rejected { border-top-color: #e9322d; }
	}

	&__pending {
		display: flex;
		align-items: center;
		gap: 8px;
		flex-wrap: wrap;
	}

	&__people {
		border-collapse: collapse;

		td {
			padding: 6px 14px 6px 0;
			border-bottom: 1px solid var(--color-border);
		}
	}

	h3 {
		margin: 8px 0 0;
	}
}
</style>
