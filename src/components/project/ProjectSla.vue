<template>
	<div class="gp-sla-view">
		<!-- Contrats -->
		<section class="gp-card">
			<div class="gp-sla-view__head">
				<h3>{{ t('gestionprojets', 'Contrats de maintenance') }}</h3>
				<NcButton v-if="canEdit" type="primary" @click="edit(null)">
					{{ t('gestionprojets', 'Nouveau contrat') }}
				</NcButton>
			</div>
			<p v-if="contracts && !contracts.length" class="gp-muted">
				{{ t('gestionprojets', 'Aucun contrat. Un contrat fixe les délais garantis de prise en charge et de résolution des demandes, en heures ouvrées, selon leur priorité.') }}
			</p>
			<div v-for="c in contracts || []" :key="c.id" class="gp-sla-view__contract" :class="{ 'is-off': !c.active }">
				<div>
					<strong>{{ c.name }}</strong>
					<span v-if="c.clientName" class="gp-muted"> — {{ c.clientName }}</span>
					<span v-if="!c.active" class="gp-muted"> ({{ t('gestionprojets', 'inactif') }})</span>
					<div class="gp-small gp-muted">
						{{ t('gestionprojets', 'Heures ouvrées : {a} h – {b} h', { a: c.hoursStart, b: c.hoursEnd }) }}
						· {{ c.allTasks ? t('gestionprojets', 'toutes les tâches du projet') : t('gestionprojets', 'interventions et demandes reçues (e-mail, portail)') }}
						<template v-if="c.startsOn || c.endsOn"> · {{ period(c) }}</template>
					</div>
					<table class="gp-sla-view__delays">
						<tr>
							<th />
							<th v-for="p in levels" :key="p.id">
								{{ p.label }}
							</th>
						</tr>
						<tr>
							<td>{{ t('gestionprojets', 'Prise en charge') }}</td>
							<td v-for="p in levels" :key="p.id">
								{{ hours(c.delays[p.id].response) }}
							</td>
						</tr>
						<tr>
							<td>{{ t('gestionprojets', 'Résolution') }}</td>
							<td v-for="p in levels" :key="p.id">
								{{ hours(c.delays[p.id].resolution) }}
							</td>
						</tr>
					</table>
				</div>
				<div v-if="canEdit" class="gp-sla-view__actions">
					<NcButton @click="edit(c)">
						{{ t('gestionprojets', 'Modifier') }}
					</NcButton>
					<NcButton type="error" @click="remove(c)">
						{{ t('gestionprojets', 'Supprimer') }}
					</NcButton>
				</div>
			</div>
		</section>

		<!-- Respect des délais -->
		<section class="gp-card">
			<div class="gp-sla-view__head">
				<h3>{{ t('gestionprojets', 'Respect des délais') }}</h3>
				<div class="gp-sla-view__tools">
					<input v-model="month" type="month" @change="loadCompliance">
					<a class="button" :href="exportUrl">{{ t('gestionprojets', 'Export CSV') }}</a>
				</div>
			</div>
			<div v-if="!report" class="gp-loading">
				<NcLoadingIcon :size="28" />
			</div>
			<template v-else>
				<div class="gp-sla-view__kpis">
					<div class="gp-card">
						<span class="gp-muted">{{ t('gestionprojets', 'Demandes du mois') }}</span>
						<strong>{{ report.summary.total }}</strong>
					</div>
					<div class="gp-card">
						<span class="gp-muted">{{ t('gestionprojets', 'Prise en charge dans les délais') }}</span>
						<strong :class="rateClass(report.summary.responseRate)">{{ rate(report.summary.responseRate) }}</strong>
						<span class="gp-small gp-muted">{{ t('gestionprojets', '{a} tenus, {b} dépassés', { a: report.summary.responseMet, b: report.summary.responseMissed }) }}</span>
					</div>
					<div class="gp-card">
						<span class="gp-muted">{{ t('gestionprojets', 'Résolution dans les délais') }}</span>
						<strong :class="rateClass(report.summary.resolutionRate)">{{ rate(report.summary.resolutionRate) }}</strong>
						<span class="gp-small gp-muted">{{ t('gestionprojets', '{a} tenus, {b} dépassés', { a: report.summary.resolutionMet, b: report.summary.resolutionMissed }) }}</span>
					</div>
				</div>
				<table v-if="report.tasks.length" class="gp-table gp-sla-view__tasks">
					<thead>
						<tr>
							<th>{{ t('gestionprojets', 'Demande') }}</th>
							<th>{{ t('gestionprojets', 'Priorité') }}</th>
							<th>{{ t('gestionprojets', 'Créée le') }}</th>
							<th>{{ t('gestionprojets', 'Prise en charge') }}</th>
							<th>{{ t('gestionprojets', 'Résolution') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="r in report.tasks" :key="r.id" class="gp-clickable" @click="open(r.id)">
							<td>
								{{ r.title }}
								<div v-if="r.requester" class="gp-small gp-muted">
									{{ r.requester }}
								</div>
							</td>
							<td><StatusBadge :status="r.priority" kind="priority" :outline="true" /></td>
							<td class="gp-date">
								{{ stamp(r.createdAt) }}
							</td>
							<td :class="'gp-sla-state--' + r.response.state">
								{{ stateLabel(r.response) }}
							</td>
							<td :class="'gp-sla-state--' + r.resolution.state">
								{{ stateLabel(r.resolution) }}
							</td>
						</tr>
					</tbody>
				</table>
				<p v-else class="gp-muted">
					{{ t('gestionprojets', 'Aucune demande sous contrat ce mois-ci.') }}
				</p>
				<template v-if="report.months.length > 1">
					<h4>{{ t('gestionprojets', 'Mois précédents') }}</h4>
					<table class="gp-table">
						<thead>
							<tr>
								<th>{{ t('gestionprojets', 'Mois') }}</th>
								<th>{{ t('gestionprojets', 'Demandes') }}</th>
								<th>{{ t('gestionprojets', 'Prise en charge') }}</th>
								<th>{{ t('gestionprojets', 'Résolution') }}</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="m in report.months" :key="m.month" class="gp-clickable" @click="month = m.month; loadCompliance()">
								<td>{{ monthLabel(m.month) }}</td>
								<td>{{ m.total }}</td>
								<td :class="rateClass(m.responseRate)">
									{{ rate(m.responseRate) }}
								</td>
								<td :class="rateClass(m.resolutionRate)">
									{{ rate(m.resolutionRate) }}
								</td>
							</tr>
						</tbody>
					</table>
				</template>
			</template>
		</section>

		<!-- Formulaire du contrat -->
		<NcModal v-if="form" size="normal" @close="form = null">
			<form class="gp-modal gp-sla-view__form" @submit.prevent="submit">
				<h2>{{ form.id ? t('gestionprojets', 'Modifier le contrat') : t('gestionprojets', 'Nouveau contrat') }}</h2>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Nom du contrat') }}</span>
					<input v-model="form.name" required :placeholder="t('gestionprojets', 'Ex. : Contrat de maintenance Premium')">
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Client') }}</span>
					<input v-model="form.clientName">
				</label>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Ouverture (heure)') }}</span>
						<input v-model.number="form.hoursStart" type="number" min="0" max="23">
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Fermeture (heure)') }}</span>
						<input v-model.number="form.hoursEnd" type="number" min="1" max="24">
					</label>
				</div>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Début du contrat') }}</span>
						<input v-model="form.startsOn" type="date">
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Fin du contrat') }}</span>
						<input v-model="form.endsOn" type="date">
					</label>
				</div>
				<p class="gp-small gp-muted">
					{{ t('gestionprojets', 'Délais garantis en heures ouvrées (jours travaillés des réglages, entre l\'ouverture et la fermeture). Laissez vide pour aucun engagement.') }}
				</p>
				<table class="gp-sla-view__delays gp-sla-view__delays--edit">
					<tr>
						<th />
						<th>{{ t('gestionprojets', 'Prise en charge (h)') }}</th>
						<th>{{ t('gestionprojets', 'Résolution (h)') }}</th>
					</tr>
					<tr v-for="p in levels" :key="p.id">
						<td>{{ p.label }}</td>
						<td><input v-model="form.delays[p.id].response" type="number" min="0" step="0.5"></td>
						<td><input v-model="form.delays[p.id].resolution" type="number" min="0" step="0.5"></td>
					</tr>
				</table>
				<label class="gp-check">
					<input v-model="form.allTasks" type="checkbox">
					{{ t('gestionprojets', 'Appliquer à toutes les nouvelles tâches du projet (sinon : interventions sur équipements et demandes reçues par e-mail ou par le portail client)') }}
				</label>
				<label class="gp-check">
					<input v-model="form.active" type="checkbox">
					{{ t('gestionprojets', 'Contrat actif') }}
				</label>
				<div class="gp-modal__actions">
					<NcButton @click="form = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="saving">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcModal>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcModal } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import StatusBadge from '../StatusBadge.vue'
import { api, errorMessage } from '../../services/api.js'
import { store } from '../../store/index.js'
import { PRIORITIES } from '../../utils/constants.js'
import { formatDate } from '../../utils/dates.js'
import { duration } from '../SlaChip.vue'

export default {
	name: 'ProjectSla',
	components: { NcButton, NcLoadingIcon, NcModal, StatusBadge },
	data() {
		const d = new Date()
		return {
			contracts: null, canEdit: false, defaults: {}, report: null, form: null, saving: false,
			month: d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'),
		}
	},
	computed: {
		projectId() {
			return store.project.id
		},
		levels() {
			return [...PRIORITIES].reverse()
		},
		exportUrl() {
			return generateUrl('/apps/gestionprojets/api/v1/projects/{id}/contracts/export?month={m}', { id: this.projectId, m: this.month })
		},
	},
	created() {
		this.load()
		this.loadCompliance()
	},
	methods: {
		async load() {
			try {
				const res = await api.contracts(this.projectId)
				this.contracts = res.contracts
				this.canEdit = res.canEdit
				this.defaults = res.defaults
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async loadCompliance() {
			try {
				this.report = await api.slaCompliance(this.projectId, this.month)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		edit(c) {
			const delays = {}
			for (const p of PRIORITIES) {
				const src = c ? c.delays[p.id] : this.defaults[p.id]
				delays[p.id] = { response: src?.response ?? '', resolution: src?.resolution ?? '' }
			}
			this.form = c
				? { ...c, delays, startsOn: c.startsOn || '', endsOn: c.endsOn || '' }
				: { id: null, name: '', clientName: '', hoursStart: 8, hoursEnd: 18, startsOn: '', endsOn: '', allTasks: false, active: true, delays }
		},
		async submit() {
			this.saving = true
			try {
				const data = { ...this.form }
				delete data.id
				if (this.form.id) await api.updateContract(this.projectId, this.form.id, data)
				else await api.createContract(this.projectId, data)
				showSuccess(this.t('gestionprojets', 'Contrat enregistré'))
				this.form = null
				this.load()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
		async remove(c) {
			if (!confirm(this.t('gestionprojets', 'Supprimer le contrat « {n} » ? Les demandes en cours ne seront plus suivies.', { n: c.name }))) return
			try {
				await api.deleteContract(this.projectId, c.id)
				this.load()
				this.loadCompliance()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		open(taskId) {
			this.$router.push({ name: 'task', params: { id: this.projectId, taskId } }).catch(() => {})
		},
		hours(h) {
			return h ? this.t('gestionprojets', '{h} h', { h: String(h).replace('.', ',') }) : '—'
		},
		period(c) {
			return [c.startsOn && this.t('gestionprojets', 'du {d}', { d: formatDate(c.startsOn) }), c.endsOn && this.t('gestionprojets', 'au {d}', { d: formatDate(c.endsOn) })].filter(Boolean).join(' ')
		},
		rate(r) {
			return r === null ? '—' : String(r).replace('.', ',') + ' %'
		},
		rateClass(r) {
			return r === null ? '' : r >= 95 ? 'gp-sla-ok' : r >= 80 ? 'gp-sla-warn' : 'gp-overdue'
		},
		stamp(ts) {
			return ts ? new Date(ts * 1000).toLocaleString(undefined, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : ''
		},
		stateLabel(s) {
			switch (s.state) {
			case 'met': return this.t('gestionprojets', 'Tenu ({d})', { d: this.stamp(s.at) })
			case 'missed': return this.t('gestionprojets', 'Dépassé de {d}', { d: duration((s.at - s.due) * 1000) })
			case 'breached': return this.t('gestionprojets', 'En retard ({d})', { d: duration(Date.now() - s.due * 1000) })
			case 'running': return this.t('gestionprojets', 'Avant le {d}', { d: this.stamp(s.due) })
			default: return '—'
			}
		},
		monthLabel(m) {
			const [y, mo] = m.split('-')
			return new Date(+y, +mo - 1, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' })
		},
	},
}
</script>

<style scoped>
.gp-sla-view { display: flex; flex-direction: column; gap: 16px; padding: 8px 0; }
.gp-sla-view__head { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
.gp-sla-view__tools { display: flex; gap: 8px; align-items: center; }
.gp-sla-view__contract { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--color-border); flex-wrap: wrap; }
.gp-sla-view__contract.is-off { opacity: .6; }
.gp-sla-view__actions { display: flex; gap: 6px; align-items: flex-start; }
.gp-sla-view__delays { margin-top: 6px; border-collapse: collapse; font-size: .92em; }
.gp-sla-view__delays th, .gp-sla-view__delays td { padding: 2px 10px 2px 0; text-align: left; }
.gp-sla-view__delays--edit input { width: 90px; }
.gp-sla-view__kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin-bottom: 12px; }
.gp-sla-view__kpis .gp-card { display: flex; flex-direction: column; gap: 2px; }
.gp-sla-view__kpis strong { font-size: 1.6em; }
.gp-sla-view__form { display: flex; flex-direction: column; gap: 10px; }
.gp-sla-ok, .gp-sla-state--met { color: #1f8a3a; }
.gp-sla-warn { color: #b07c00; }
.gp-sla-state--missed, .gp-sla-state--breached { color: var(--color-error); font-weight: bold; }
.gp-clickable { cursor: pointer; }
.gp-check { display: flex; gap: 6px; align-items: flex-start; }
</style>
