<template>
	<NcModal size="normal" :name="t('gestionprojets', 'Nouvelle tâche')" @close="$emit('close')">
		<form class="gp-modal" @submit.prevent="save">
			<h2>{{ t('gestionprojets', 'Nouvelle tâche') }}</h2>
			<NcTextField :value.sync="form.title"
				:label="t('gestionprojets', 'Titre')"
				:required="true"
				:autofocus="true" />
			<div class="gp-form-row">
				<NcSelect v-model="type"
					:options="types"
					label="label"
					:clearable="false"
					:input-label="t('gestionprojets', 'Type')" />
				<NcSelect v-model="parent"
					:options="parents"
					label="label"
					:input-label="t('gestionprojets', 'Tâche parente / phase')"
					:placeholder="t('gestionprojets', 'Aucune (niveau racine)')" />
			</div>
			<div class="gp-form-row">
				<label class="gp-field">
					<span>{{ type.id === 'milestone' ? t('gestionprojets', 'Date du jalon') : t('gestionprojets', 'Début') }}</span>
					<input v-model="form.startDate" type="date">
				</label>
				<label v-if="type.id !== 'milestone'" class="gp-field">
					<span>{{ t('gestionprojets', 'Fin') }}</span>
					<input v-model="form.endDate" type="date" :min="form.startDate || null">
				</label>
				<label v-if="type.id !== 'milestone'" class="gp-field">
					<span>{{ t('gestionprojets', 'Charge estimée (h)') }}</span>
					<input v-model="form.estimatedHours" type="number" min="0" step="0.5">
				</label>
			</div>
			<div class="gp-form-row">
				<NcSelect v-model="priority"
					:options="priorities"
					label="label"
					:clearable="false"
					:input-label="t('gestionprojets', 'Priorité')" />
				<ResourcePicker v-model="assignees" :label="t('gestionprojets', 'Affecter à')" />
			</div>
			<label class="gp-field">
				<span>{{ t('gestionprojets', 'Description') }}</span>
				<textarea v-model="form.description" rows="3" />
			</label>
			<div class="gp-modal__actions">
				<NcCheckboxRadioSwitch :checked.sync="createAnother">
					{{ t('gestionprojets', 'Créer une autre tâche') }}
				</NcCheckboxRadioSwitch>
				<span style="flex: 1" />
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" native-type="submit" :disabled="saving || !form.title.trim()">
					{{ t('gestionprojets', 'Créer') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'
import ResourcePicker from './ResourcePicker.vue'
import { TASK_TYPES, PRIORITIES, byId } from '../utils/constants.js'
import { todayISO, addDays } from '../utils/dates.js'
import { store, getters, actions } from '../store/index.js'

export default {
	name: 'TaskFormModal',
	components: { NcButton, NcCheckboxRadioSwitch, NcModal, NcSelect, NcTextField, ResourcePicker },
	props: {
		defaults: { type: Object, default: () => ({}) },
	},
	data() {
		const start = this.defaults.startDate || store.project?.startDate || todayISO()
		return {
			saving: false,
			createAnother: false,
			types: TASK_TYPES,
			priorities: PRIORITIES,
			type: byId(TASK_TYPES, this.defaults.type || 'task'),
			priority: PRIORITIES[1],
			parent: null,
			assignees: [],
			form: {
				title: '',
				description: '',
				startDate: start,
				endDate: this.defaults.endDate || addDays(start, 4),
				estimatedHours: '',
			},
		}
	},
	computed: {
		parents() {
			return getters.tree()
				.filter(({ task }) => task.type !== 'milestone')
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
	},
	created() {
		if (this.defaults.parentId) {
			this.parent = this.parents.find((p) => p.id === this.defaults.parentId) || null
		}
	},
	methods: {
		async save() {
			this.saving = true
			try {
				const isMilestone = this.type.id === 'milestone'
				await actions.createTask({
					title: this.form.title.trim(),
					description: this.form.description,
					type: this.type.id,
					priority: this.priority.id,
					parentId: this.parent?.id || null,
					startDate: this.form.startDate || null,
					endDate: isMilestone ? (this.form.startDate || null) : (this.form.endDate || null),
					estimatedHours: this.form.estimatedHours === '' ? null : Number(this.form.estimatedHours),
					status: this.defaults.status || 'todo',
					assignees: this.assignees.map((a) => ({ resourceId: a.resourceId, userId: a.userId, allocation: 100 })),
				})
				if (this.createAnother) {
					this.form.title = ''
					this.form.description = ''
				} else {
					this.$emit('close')
				}
			} catch (e) {
				// erreur affichée par le store
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
