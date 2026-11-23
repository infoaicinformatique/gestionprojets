<template>
	<NcModal size="normal" :name="t('gestionprojets', 'Nouvelle dépense')" @close="$emit('close')">
		<form class="gp-modal" @submit.prevent="save">
			<h2>{{ t('gestionprojets', 'Nouvelle dépense') }}</h2>
			<p class="gp-muted">
				{{ task
					? t('gestionprojets', 'Enregistrée dans Cospend et rattachée à la tâche « {title} ».', { title: task.title })
					: t('gestionprojets', 'Enregistrée dans le projet Cospend « {name} ».', { name: cospendName }) }}
			</p>
			<div v-if="loading" class="gp-center">
				<NcLoadingIcon :size="32" />
			</div>
			<template v-else>
				<NcTextField :value.sync="what" :label="t('gestionprojets', 'Objet')" :required="true" />
				<div class="gp-row">
					<NcTextField :value.sync="amount"
						type="number"
						min="0.01"
						step="0.01"
						:label="t('gestionprojets', 'Montant ({c})', { c: currency })"
						:required="true" />
					<NcDateTimePickerNative id="gp-expense-date"
						v-model="date"
						type="date"
						:label="t('gestionprojets', 'Date')" />
				</div>
				<NcSelect v-model="categoryId"
					:options="categories"
					label="name"
					:reduce="(c) => c.id"
					:input-label="t('gestionprojets', 'Catégorie')" />
				<NcSelect v-model="payer"
					:options="members"
					label="name"
					:reduce="(m) => m.id"
					:clearable="false"
					:input-label="t('gestionprojets', 'Payé par')" />
				<NcSelect v-model="payedFor"
					:options="members"
					label="name"
					:reduce="(m) => m.id"
					:multiple="true"
					:close-on-select="false"
					:input-label="t('gestionprojets', 'Pour le compte de')" />
				<div class="gp-modal__actions">
					<NcButton @click="$emit('close')">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="!valid || saving">
						{{ t('gestionprojets', 'Enregistrer la dépense') }}
					</NcButton>
				</div>
			</template>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcDateTimePickerNative, NcLoadingIcon, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'
import { store } from '../store/index.js'
import { errorMessage } from '../services/api.js'
import { getBillOptions, createBill } from '../services/cospend.js'

export default {
	name: 'ExpenseModal',
	components: { NcButton, NcDateTimePickerNative, NcLoadingIcon, NcModal, NcSelect, NcTextField },
	props: {
		/** Tâche à laquelle rattacher la dépense (facultatif) */
		task: { type: Object, default: null },
	},
	data() {
		return {
			loading: true,
			saving: false,
			members: [],
			categories: [],
			currency: store.config.currency || '€',
			what: this.task ? this.task.title : '',
			amount: '',
			date: new Date(),
			categoryId: null,
			payer: null,
			payedFor: [],
		}
	},
	computed: {
		cospendName() {
			return store.project.name
		},
		valid() {
			return this.what.trim() && Number(this.amount) > 0 && this.payer && this.payedFor.length
		},
	},
	watch: {
		payer(id, old) {
			if (this.payedFor.length === 1 && this.payedFor[0] === old) this.payedFor = [id]
		},
	},
	async mounted() {
		try {
			const opts = await getBillOptions(store.project.cospendProjectId)
			this.members = opts.members
			this.categories = opts.categories
			this.currency = opts.currency || this.currency
			const me = getCurrentUser()?.uid
			this.payer = (this.members.find((m) => m.userId === me) || this.members[0])?.id || null
			// Par défaut la dépense est imputée au payeur (pas de dette entre membres) ; répartition possible
			this.payedFor = this.payer ? [this.payer] : []
			if (!this.members.length) {
				showError(this.t('gestionprojets', 'Le projet Cospend n\'a aucun membre : synchronisez l\'équipe depuis le menu du projet.'))
			}
		} catch (e) {
			showError(errorMessage(e, this.t('gestionprojets', 'Projet Cospend inaccessible')))
			this.$emit('close')
		} finally {
			this.loading = false
		}
	},
	methods: {
		async save() {
			this.saving = true
			const d = this.date instanceof Date ? this.date : new Date(this.date)
			const date = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
			// Le lien de la tâche dans le commentaire rattache la dépense à la tâche
			const comment = this.task
				? `Tâche : ${this.task.title} — ${window.location.origin}${generateUrl('/apps/gestionprojets/projects/{p}/tasks/{t}', { p: store.project.id, t: this.task.id })}`
				: `Projet : ${store.project.name} — ${window.location.origin}${generateUrl('/apps/gestionprojets/projects/{p}', { p: store.project.id })}`
			try {
				await createBill(store.project.cospendProjectId, {
					what: this.what.trim(),
					amount: Math.round(Number(this.amount) * 100) / 100,
					payer: this.payer,
					payedFor: this.payedFor,
					date,
					categoryId: this.categoryId,
					comment,
				})
				showSuccess(this.t('gestionprojets', 'Dépense enregistrée dans Cospend'))
				this.$emit('saved')
				this.$emit('close')
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Enregistrement de la dépense impossible')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-row {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 12px;
	align-items: end;
}
</style>
