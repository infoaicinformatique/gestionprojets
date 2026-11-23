<template>
	<div class="gp-page">
		<div class="gp-page__header">
			<h2>{{ t('gestionprojets', 'Ressources') }}</h2>
			<NcButton v-if="canManage" type="primary" @click="edit(null)">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvelle ressource') }}
			</NcButton>
		</div>
		<p class="gp-muted">
			{{ t('gestionprojets', 'Les ressources regroupent les personnes (comptes Nextcloud, y compris LDAP), le matériel et les prestataires externes. Leur capacité journalière sert au calcul du plan de charge, leur taux horaire au calcul des coûts.') }}
		</p>
		<NcTextField :value.sync="search" :label="t('gestionprojets', 'Rechercher')" class="gp-res-search" />
		<table class="gp-table">
			<thead>
				<tr>
					<th>{{ t('gestionprojets', 'Nom') }}</th>
					<th>{{ t('gestionprojets', 'Type') }}</th>
					<th class="num">
						{{ t('gestionprojets', 'Capacité / jour') }}
					</th>
					<th class="num">
						{{ t('gestionprojets', 'Taux horaire') }}
					</th>
					<th>{{ t('gestionprojets', 'État') }}</th>
					<th />
				</tr>
			</thead>
			<tbody>
				<tr v-for="r in filtered" :key="r.id" :class="{ 'gp-muted': r.active === false }">
					<td>
						<div class="gp-res-name">
							<NcAvatar v-if="r.userId" :user="r.userId" :size="28" :show-user-status="false" />
							<span v-else class="gp-res-icon" :style="{ background: r.color || '#777' }">
								<ToolboxIcon v-if="r.type === 'material'" :size="16" />
								<BriefcaseIcon v-else :size="16" />
							</span>
							<div>
								<strong>{{ r.displayName }}</strong>
								<div v-if="r.description" class="gp-muted gp-small">
									{{ r.description }}
								</div>
							</div>
						</div>
					</td>
					<td>{{ typeLabel(r.type) }}</td>
					<td class="num">
						{{ formatHours(r.capacity) }}
					</td>
					<td class="num">
						{{ r.costRate ? formatMoney(r.costRate, store.config.currency) + ' / h' : '–' }}
					</td>
					<td>{{ r.active === false ? t('gestionprojets', 'Inactive') : t('gestionprojets', 'Active') }}</td>
					<td>
						<NcActions v-if="canManage">
							<NcActionButton :close-after-click="true" @click="edit(r)">
								<template #icon>
									<PencilIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Modifier') }}
							</NcActionButton>
							<NcActionButton :close-after-click="true" @click="remove(r)">
								<template #icon>
									<DeleteIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Supprimer') }}
							</NcActionButton>
						</NcActions>
					</td>
				</tr>
				<tr v-if="!filtered.length">
					<td colspan="6" class="gp-muted">
						{{ t('gestionprojets', 'Aucune ressource. Les personnes sont ajoutées automatiquement lorsqu\'elles sont affectées à une tâche.') }}
					</td>
				</tr>
			</tbody>
		</table>

		<NcModal v-if="form" :name="t('gestionprojets', 'Ressource')" @close="form = null">
			<form class="gp-modal" @submit.prevent="save">
				<h2>{{ form.id ? t('gestionprojets', 'Modifier la ressource') : t('gestionprojets', 'Nouvelle ressource') }}</h2>
				<NcSelect v-if="!form.id"
					v-model="form.type"
					:options="types"
					label="label"
					:reduce="(x) => x.id"
					:clearable="false"
					:input-label="t('gestionprojets', 'Type')" />
				<PrincipalPicker v-if="form.type === 'user' && !form.id"
					:groups="false"
					:label="t('gestionprojets', 'Utilisateur Nextcloud')"
					@select="form.userId = $event ? $event.id : null; form.name = $event ? $event.displayName : form.name" />
				<NcTextField v-if="form.type !== 'user'" :value.sync="form.name" :label="t('gestionprojets', 'Nom')" :required="true" />
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Description') }}</span>
					<input v-model="form.description" type="text">
				</label>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Capacité (heures / jour)') }}</span>
						<input v-model.number="form.capacity"
							type="number"
							min="0"
							max="24"
							step="0.5">
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Taux horaire ({c})', { c: store.config.currency }) }}</span>
						<input v-model="form.costRate" type="number" min="0" step="1">
					</label>
				</div>
				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Couleur') }}</span>
					<div class="gp-colors">
						<button v-for="c in colors"
							:key="c"
							type="button"
							class="gp-color"
							:class="{ selected: form.color === c }"
							:style="{ background: c }"
							@click="form.color = c" />
					</div>
				</div>
				<NcCheckboxRadioSwitch :checked.sync="form.active">
					{{ t('gestionprojets', 'Ressource active') }}
				</NcCheckboxRadioSwitch>
				<div class="gp-modal__actions">
					<NcButton @click="form = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="form.type === 'user' ? !form.userId : !form.name">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcModal>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcAvatar, NcButton, NcCheckboxRadioSwitch, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import ToolboxIcon from 'vue-material-design-icons/Toolbox.vue'
import BriefcaseIcon from 'vue-material-design-icons/Briefcase.vue'
import PrincipalPicker from '../components/PrincipalPicker.vue'
import { api, errorMessage } from '../services/api.js'
import { store, actions } from '../store/index.js'
import { RESOURCE_TYPES, COLORS } from '../utils/constants.js'
import { formatHours, formatMoney } from '../utils/dates.js'

export default {
	name: 'Resources',
	components: {
		NcActionButton, NcActions, NcAvatar, NcButton, NcCheckboxRadioSwitch, NcModal, NcSelect, NcTextField,
		PlusIcon, PencilIcon, DeleteIcon, ToolboxIcon, BriefcaseIcon, PrincipalPicker,
	},
	data() {
		return { store, search: '', form: null, types: RESOURCE_TYPES, colors: COLORS }
	},
	computed: {
		canManage() {
			return store.config.canManageResources
		},
		filtered() {
			const s = this.search.toLowerCase()
			return store.resources.filter((r) => !s || r.displayName.toLowerCase().includes(s) || (r.description || '').toLowerCase().includes(s))
		},
	},
	created() {
		actions.loadResources().catch(() => {})
	},
	methods: {
		formatHours,
		formatMoney,
		typeLabel(type) {
			return RESOURCE_TYPES.find((r) => r.id === type)?.label || type
		},
		edit(r) {
			this.form = r
				? { ...r, costRate: r.costRate ?? '' }
				: { type: 'material', name: '', userId: null, description: '', capacity: store.config.hoursPerDay, costRate: '', color: COLORS[0], active: true }
		},
		async save() {
			const data = { ...this.form, costRate: this.form.costRate === '' ? null : Number(this.form.costRate) }
			try {
				if (this.form.id) await api.updateResource(this.form.id, data)
				else await api.createResource(data)
				this.form = null
				await actions.loadResources()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(r) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer la ressource « {name} » ? Ses affectations seront retirées.', { name: r.displayName }))) return
			try {
				await api.deleteResource(r.id)
				await actions.loadResources()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-res-search {
	max-width: 300px;
	margin-bottom: 12px;
}

.gp-res-name {
	display: flex;
	align-items: center;
	gap: 8px;
}

.gp-res-icon {
	width: 28px;
	height: 28px;
	border-radius: 6px;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	color: #fff;
}

.gp-small {
	font-size: 12px;
}
</style>
