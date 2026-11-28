<template>
	<!-- Racine non téléportée : le Dialog/Modal est déplacé dans <body> -->
	<div>
		<NcDialog :name="equipment ? t('gestionprojets', 'Modifier l\'équipement') : t('gestionprojets', 'Nouvel équipement')" size="normal" @closing="$emit('close')">
			<form class="gp-modal" @submit.prevent="save">
				<div class="gp-form-row">
					<label class="gp-field gp-field--small">
						<span>{{ t('gestionprojets', 'Code') }}</span>
						<input v-model="form.code" type="text" maxlength="64" placeholder="CTA-03">
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Nom') }} *</span>
						<input v-model="form.name" type="text" required maxlength="255">
					</label>
				</div>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Catégorie') }}</span>
						<input v-model="form.category" type="text" list="gp-equip-categories" :placeholder="t('gestionprojets', 'Ventilation, sécurité incendie, vidéo…')">
						<datalist id="gp-equip-categories">
							<option v-for="c in allCategories" :key="c" :value="c" />
						</datalist>
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Emplacement') }}</span>
						<input v-model="form.location" type="text" :placeholder="t('gestionprojets', 'Bâtiment, étage, local…')">
					</label>
				</div>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Prestataire') }}</span>
						<input v-model="form.supplier" type="text">
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Contrat') }}</span>
						<input v-model="form.contract" type="text" :placeholder="t('gestionprojets', 'Référence, échéance du contrat…')">
					</label>
				</div>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'N° de série') }}</span>
						<input v-model="form.serial" type="text">
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Mise en service') }}</span>
						<input v-model="form.installDate" type="date">
					</label>
				</div>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Notes') }}</span>
					<textarea v-model="form.notes" rows="3" />
				</label>
				<div class="gp-modal__actions">
					<NcButton @click="$emit('close')">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="saving || !form.name.trim()">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcDialog>
	</div>
</template>

<script>
import { NcButton, NcDialog } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import { store } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'

const DEFAULT_CATEGORIES = ['Ventilation / CVC', 'Sécurité incendie', 'Électricité', 'Plomberie', 'Vidéoprotection', 'Contrôle d\'accès', 'Ascenseurs', 'Informatique']

export default {
	name: 'EquipmentForm',
	components: { NcButton, NcDialog },
	props: {
		equipment: { type: Object, default: null },
		categories: { type: Array, default: () => [] },
	},
	data() {
		const e = this.equipment || {}
		return {
			saving: false,
			form: {
				code: e.code || '', name: e.name || '', category: e.category || '', location: e.location || '', supplier: e.supplier || '',
				contract: e.contract || '', serial: e.serial || '', installDate: e.installDate || '', notes: e.notes || '',
			},
		}
	},
	computed: {
		allCategories() {
			return [...new Set([...this.categories, ...DEFAULT_CATEGORIES])]
		},
	},
	methods: {
		async save() {
			this.saving = true
			try {
				const data = { ...this.form, installDate: this.form.installDate || null }
				const saved = this.equipment
					? await api.updateEquipment(this.equipment.id, data)
					: await api.createEquipment(store.project.id, data)
				this.$emit('saved', saved)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.gp-field--small {
	flex: 0 1 140px !important;
}
</style>
