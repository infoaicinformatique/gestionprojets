<template>
	<div class="gp-equip">
		<div class="gp-toolbar">
			<NcButton v-if="canEdit" type="primary" @click="edit(null)">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvel équipement') }}
			</NcButton>
			<NcTextField :value.sync="search"
				:label="t('gestionprojets', 'Rechercher')"
				class="gp-equip__search" />
			<select v-model="category" :aria-label="t('gestionprojets', 'Catégorie')">
				<option value="">
					{{ t('gestionprojets', 'Toutes les catégories') }}
				</option>
				<option v-for="c in categories" :key="c" :value="c">
					{{ c }}
				</option>
			</select>
			<NcCheckboxRadioSwitch :checked.sync="onlyDue">
				{{ t('gestionprojets', 'Maintenance à prévoir (30 j)') }}
			</NcCheckboxRadioSwitch>
			<span class="spacer" />
			<NcButton :disabled="!filtered.length" @click="print">
				<template #icon>
					<PrinterIcon :size="20" />
				</template>
				{{ selected.length ? n('gestionprojets', 'Imprimer {n} étiquette', 'Imprimer {n} étiquettes', selected.length, { n: selected.length }) : t('gestionprojets', 'Imprimer les étiquettes') }}
			</NcButton>
		</div>

		<NcEmptyContent v-if="!loading && !equipments.length"
			:name="t('gestionprojets', 'Aucun équipement')"
			:description="t('gestionprojets', 'Recensez les équipements suivis (CTA, pompes, clapets coupe-feu, caméras…) : fiche, QR code à coller dessus, historique des interventions et maintenance préventive.')">
			<template #icon>
				<WrenchIcon />
			</template>
		</NcEmptyContent>

		<div v-else class="gp-equip__scroll">
			<table class="gp-table">
				<thead>
					<tr>
						<th class="gp-col-check">
							<input type="checkbox"
								:checked="filtered.length && selected.length === filtered.length"
								:aria-label="t('gestionprojets', 'Tout sélectionner')"
								@change="selected = $event.target.checked ? filtered.map((e) => e.id) : []">
						</th>
						<th>{{ t('gestionprojets', 'Code') }}</th>
						<th>{{ t('gestionprojets', 'Équipement') }}</th>
						<th>{{ t('gestionprojets', 'Catégorie') }}</th>
						<th>{{ t('gestionprojets', 'Emplacement') }}</th>
						<th>{{ t('gestionprojets', 'Prestataire') }}</th>
						<th>{{ t('gestionprojets', 'Prochaine maintenance') }}</th>
						<th class="num">
							{{ t('gestionprojets', 'Interventions en cours') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="e in filtered" :key="e.id" @click="open(e)">
						<td class="gp-col-check" @click.stop>
							<input v-model="selected" type="checkbox" :value="e.id" :aria-label="t('gestionprojets', 'Sélectionner')">
						</td>
						<td class="gp-equip__code">
							{{ e.code }}
						</td>
						<td><strong>{{ e.name }}</strong></td>
						<td>{{ e.category }}</td>
						<td>{{ e.location }}</td>
						<td>{{ e.supplier }}</td>
						<td :class="{ 'gp-overdue': e.maintenanceOverdue }">
							<template v-if="e.nextMaintenance">
								<span v-if="e.nextMaintenance.regulatory" :title="t('gestionprojets', 'Contrôle réglementaire')">⚖</span>
								{{ formatDate(e.nextMaintenance.date) }}
								<span class="gp-muted gp-small">{{ e.nextMaintenance.title }}</span>
							</template>
							<span v-else class="gp-muted">—</span>
						</td>
						<td class="num">
							<span v-if="e.openInterventions" class="gp-equip__badge">{{ e.openInterventions }}</span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<EquipmentDetail v-if="current"
			:equipment-id="current"
			:categories="categories"
			@close="current = null"
			@changed="load" />
		<EquipmentForm v-if="editing"
			:equipment="editing.id ? editing : null"
			:categories="categories"
			@close="editing = null"
			@saved="onSaved" />
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcEmptyContent, NcTextField } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import PrinterIcon from 'vue-material-design-icons/Printer.vue'
import WrenchIcon from 'vue-material-design-icons/Wrench.vue'
import EquipmentDetail from './EquipmentDetail.vue'
import EquipmentForm from './EquipmentForm.vue'
import { store, getters } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { formatDate, addDays, todayISO } from '../../utils/dates.js'
import { printLabels } from '../../utils/qr.js'

export default {
	name: 'EquipmentRegistry',
	components: { NcButton, NcCheckboxRadioSwitch, NcEmptyContent, NcTextField, PlusIcon, PrinterIcon, WrenchIcon, EquipmentDetail, EquipmentForm },
	data() {
		return { equipments: [], loading: true, search: '', category: '', onlyDue: false, selected: [], current: null, editing: null }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		categories() {
			return [...new Set(this.equipments.map((e) => e.category).filter(Boolean))].sort((a, b) => a.localeCompare(b))
		},
		filtered() {
			const s = this.search.trim().toLowerCase()
			const limit = addDays(todayISO(), 30)
			return this.equipments.filter((e) => (!this.category || e.category === this.category)
				&& (!s || [e.code, e.name, e.location, e.supplier, e.serial].some((v) => (v || '').toLowerCase().includes(s)))
				&& (!this.onlyDue || (e.nextMaintenance && e.nextMaintenance.date <= limit)))
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		async load() {
			try {
				this.equipments = await api.listEquipments(store.project.id)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		open(e) {
			this.current = e.id
		},
		edit(e) {
			this.editing = e || {}
		},
		onSaved(e) {
			this.editing = null
			this.load()
			this.current = e.id
		},
		print() {
			const list = this.selected.length ? this.equipments.filter((e) => this.selected.includes(e.id)) : this.filtered
			printLabels(list, store.project.name).then((ok) => {
				if (!ok) showError(this.t('gestionprojets', 'Autorisez les fenêtres surgissantes pour imprimer les étiquettes'))
			})
		},
	},
}
</script>

<style scoped lang="scss">
.gp-equip {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;

	&__search {
		max-width: 220px;
	}

	select {
		margin: 0;
	}

	&__scroll {
		flex: 1 1 auto;
		min-height: 0;
		overflow: auto;

		thead th {
			position: sticky;
			top: 0;
			z-index: 1;
			background: var(--color-main-background);
		}

		tbody tr {
			cursor: pointer;
		}
	}

	&__code {
		font-family: monospace;
		white-space: nowrap;
	}

	&__badge {
		background: #c08a00;
		color: #fff;
		border-radius: 10px;
		padding: 0 8px;
		font-size: 12px;
	}
}

.gp-col-check {
	width: 28px;
}
</style>
