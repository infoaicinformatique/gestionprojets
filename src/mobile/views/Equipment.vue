<template>
	<div class="m-page">
		<div v-if="!equipment" class="m-empty">
			<span v-if="error" class="m-empty__icon">🔍</span>
			{{ error || '…' }}
		</div>
		<template v-else>
			<div class="m-card">
				<div class="m-small m-muted" @click="$router.push('/project/' + equipment.projectId)">
					{{ equipment.projectName }}
				</div>
				<h2 class="m-eq-title">
					🔧 {{ equipment.name }}
				</h2>
				<dl class="m-kv">
					<template v-for="f in fields">
						<dt v-if="equipment[f.key]" :key="f.key + 'k'">
							{{ f.label }}
						</dt>
						<dd v-if="equipment[f.key]" :key="f.key + 'v'">
							{{ f.date ? formatDate(equipment[f.key]) : equipment[f.key] }}
						</dd>
					</template>
				</dl>
				<div v-if="equipment.notes" class="m-desc m-small" style="margin-top: 10px">
					{{ equipment.notes }}
				</div>
			</div>

			<button v-if="equipment.canEdit"
				class="m-btn primary wide"
				style="margin-bottom: 12px"
				@click="$router.push({ path: '/new', query: { equipment: String(equipment.id) } })">
				⚠ {{ t('gestionprojets', 'Signaler une intervention') }}
			</button>

			<template v-if="plans.length">
				<div class="m-section-title">
					{{ t('gestionprojets', 'Maintenance préventive') }}
				</div>
				<ul class="m-list">
					<li v-for="p in plans" :key="p.id" class="m-row">
						<div class="m-row__main">
							<span class="m-row__title">{{ p.title }}</span>
							<span class="m-row__sub">{{ every(p) }}</span>
						</div>
						<span class="m-chip" :class="p.nextDate < today ? 'danger' : 'ok'">{{ formatShort(p.nextDate) }}</span>
					</li>
				</ul>
			</template>

			<template v-if="equipment.reports && equipment.reports.length">
				<div class="m-section-title">
					{{ t('gestionprojets', 'Rapports d\'intervention') }}
				</div>
				<ul class="m-list">
					<li v-for="r in equipment.reports" :key="'r' + r.id" class="m-row" @click="openPdf(r)">
						<span>📄</span>
						<div class="m-row__main">
							<span class="m-row__title">{{ r.number }}</span>
							<span class="m-row__sub">{{ formatDate(new Date(r.signedAt * 1000).toISOString().slice(0, 10)) }} · {{ r.authorName }}</span>
						</div>
					</li>
				</ul>
			</template>

			<div class="m-section-title">
				{{ t('gestionprojets', 'Interventions') }}
			</div>
			<div v-if="!equipment.interventions.length" class="m-empty">
				{{ t('gestionprojets', 'Aucune intervention') }}
			</div>
			<ul v-else class="m-list">
				<TaskRow v-for="tk in equipment.interventions"
					:key="tk.id"
					:task="tk"
					:show-project="false" />
			</ul>
		</template>
	</div>
</template>

<script>
import TaskRow from '../TaskRow.vue'
import { state, get, loadProjects } from '../state.js'
import { formatDate, formatShort, todayISO } from '../../utils/dates.js'
import { errorMessage } from '../../services/api.js'

export default {
	name: 'Equipment',
	components: { TaskRow },
	props: {
		token: { type: String, default: '' },
		equipmentId: { type: Number, default: 0 },
	},
	data() {
		return {
			equipment: null,
			error: '',
			today: todayISO(),
			fields: [
				{ key: 'code', label: this.t('gestionprojets', 'Code') },
				{ key: 'category', label: this.t('gestionprojets', 'Catégorie') },
				{ key: 'location', label: this.t('gestionprojets', 'Emplacement') },
				{ key: 'serial', label: this.t('gestionprojets', 'N° de série') },
				{ key: 'supplier', label: this.t('gestionprojets', 'Fournisseur') },
				{ key: 'contract', label: this.t('gestionprojets', 'Contrat') },
				{ key: 'installDate', label: this.t('gestionprojets', 'Mise en service'), date: true },
			],
		}
	},
	computed: {
		plans() {
			return (this.equipment?.plans || []).filter((p) => p.active !== false)
		},
	},
	async created() {
		loadProjects()
		try {
			this.equipment = this.token
				? await get('/equipments/by-token/' + encodeURIComponent(this.token))
				: await get('/equipments/' + this.equipmentId)
			state.title = this.equipment.name
		} catch (e) {
			this.error = e.response?.status === 404 || e.response?.status === 403
				? this.t('gestionprojets', 'Équipement introuvable, ou vous ne faites pas partie de son projet.')
				: errorMessage(e, this.t('gestionprojets', 'Équipement indisponible hors connexion'))
		}
	},
	methods: {
		every(p) {
			const unit = { day: this.t('gestionprojets', 'jour(s)'), week: this.t('gestionprojets', 'semaine(s)'), month: this.t('gestionprojets', 'mois'), year: this.t('gestionprojets', 'an(s)') }[p.unit]
			return this.t('gestionprojets', 'tous les {n} {unit}', { n: p.every, unit })
		},
		openPdf(r) {
			if (r.pdfUrl) window.open(r.pdfUrl, '_blank', 'noopener')
		},
		formatDate,
		formatShort,
	},
}
</script>

<style scoped>
.m-eq-title {
	margin: 6px 0 12px;
	font-size: 21px;
	overflow-wrap: anywhere;
}
</style>
