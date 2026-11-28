<template>
	<div>
		<NcDialog :name="rule.id ? t('gestionprojets', 'Modifier la règle') : t('gestionprojets', 'Nouvelle règle')" size="normal" @closing="$emit('close')">
			<form class="gp-modal gp-rule" @submit.prevent="save">
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Nom de la règle') }}</span>
					<input v-model="form.name" type="text" required maxlength="255">
				</label>

				<fieldset>
					<legend>{{ t('gestionprojets', 'Quand') }}</legend>
					<div class="gp-form-row">
						<select v-model="form.trigger" :aria-label="t('gestionprojets', 'Déclencheur')" @change="form.triggerValue = ''">
							<option v-for="tr in triggers" :key="tr.id" :value="tr.id">
								{{ tr.label }}
							</option>
						</select>
						<select v-if="form.trigger === 'status_changed'" v-model="form.triggerValue" :aria-label="t('gestionprojets', 'Statut')">
							<option value="">
								{{ t('gestionprojets', 'Vers n\'importe quel statut') }}
							</option>
							<option v-for="s in statuses" :key="s.id" :value="s.id">
								{{ t('gestionprojets', 'Vers « {s} »', { s: s.label }) }}
							</option>
						</select>
						<select v-if="form.trigger === 'label_added'" v-model="form.triggerValue" :aria-label="t('gestionprojets', 'Étiquette')">
							<option value="">
								{{ t('gestionprojets', 'N\'importe quelle étiquette') }}
							</option>
							<option v-for="l in labels" :key="l.id" :value="String(l.id)">
								{{ l.name }}
							</option>
						</select>
						<label v-if="['overdue', 'due_soon'].includes(form.trigger)" class="gp-rule__days">
							<input v-model="form.triggerValue" type="number" min="0" max="365" required>
							{{ t('gestionprojets', 'jour(s)') }}
						</label>
					</div>
				</fieldset>

				<fieldset>
					<legend>{{ t('gestionprojets', 'Si (facultatif)') }}</legend>
					<div class="gp-form-row">
						<div class="gp-field">
							<span>{{ t('gestionprojets', 'Étiquettes (l\'une d\'elles)') }}</span>
							<NcSelect v-model="condLabels"
								:options="labels"
								:multiple="true"
								label="name"
								:aria-label-combobox="t('gestionprojets', 'Étiquettes')"
								:placeholder="t('gestionprojets', 'Toutes')" />
						</div>
						<label class="gp-field">
							<span>{{ t('gestionprojets', 'Priorité au moins') }}</span>
							<select v-model="cond.minPriority">
								<option :value="null">{{ t('gestionprojets', 'Toutes') }}</option>
								<option v-for="p in priorities" :key="p.id" :value="p.id">{{ p.label }}</option>
							</select>
						</label>
					</div>
					<div class="gp-form-row">
						<label class="gp-field">
							<span>{{ t('gestionprojets', 'Titre contenant') }}</span>
							<input v-model="cond.titleContains" type="text">
						</label>
						<NcCheckboxRadioSwitch :checked.sync="cond.hasEquipment">
							{{ t('gestionprojets', 'Liée à un équipement') }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>

				<fieldset>
					<legend>{{ t('gestionprojets', 'Alors') }}</legend>
					<div v-for="(a, i) in form.actions" :key="i" class="gp-rule__action">
						<select v-model="a.type" :aria-label="t('gestionprojets', 'Action')" @change="resetAction(a)">
							<option v-for="ac in actionTypes" :key="ac.id" :value="ac.id">
								{{ ac.label }}
							</option>
						</select>
						<select v-if="a.type === 'set_priority'" v-model.number="a.value">
							<option v-for="p in priorities" :key="p.id" :value="p.id">{{ p.label }}</option>
						</select>
						<select v-else-if="a.type === 'set_status'" v-model="a.value">
							<option v-for="s in statuses" :key="s.id" :value="s.id">{{ s.label }}</option>
						</select>
						<select v-else-if="a.type === 'assign'" v-model="a.value" required>
							<option value="" disabled>{{ t('gestionprojets', 'Choisir…') }}</option>
							<option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
						</select>
						<select v-else-if="a.type === 'add_label'" v-model.number="a.value" required>
							<option v-for="l in labels" :key="l.id" :value="l.id">{{ l.name }}</option>
						</select>
						<label v-else-if="a.type === 'set_due'" class="gp-rule__days">
							J+<input v-model.number="a.value" type="number" min="0" max="365">
						</label>
						<textarea v-else-if="a.type === 'add_checklist'"
							v-model="a.text"
							rows="3"
							:placeholder="t('gestionprojets', 'Un point par ligne')" />
						<template v-else-if="a.type === 'notify'">
							<select v-model="a.to">
								<option v-for="r in recipients" :key="r.id" :value="r.id">{{ r.label }}</option>
								<option v-for="p in people" :key="'u' + p.id" :value="p.id">{{ p.name }}</option>
							</select>
							<input v-model="a.message" type="text" :placeholder="t('gestionprojets', 'Message (facultatif)')">
						</template>
						<input v-else-if="a.type === 'chat'" v-model="a.message" type="text" :placeholder="t('gestionprojets', 'Message : {task}, {project}, {due}, {status}, {url}')">
						<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Retirer')" @click="form.actions.splice(i, 1)">
							<template #icon>
								<CloseIcon :size="18" />
							</template>
						</NcButton>
					</div>
					<NcButton @click="addAction">
						<template #icon>
							<PlusIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Ajouter une action') }}
					</NcButton>
					<p class="gp-muted gp-small">
						{{ t('gestionprojets', 'Dans les messages : {task} (titre), {project}, {due} (échéance), {status} et {url} (lien de la tâche).') }}
					</p>
				</fieldset>

				<div class="gp-modal__actions">
					<NcButton @click="$emit('close')">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="saving || !form.name.trim() || !form.actions.length">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcDialog>
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcDialog, NcSelect } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import { TASK_STATUSES, PRIORITIES } from '../../utils/constants.js'
import { TRIGGERS, ACTIONS, RECIPIENTS } from '../../utils/rules.js'
import { store } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'

export default {
	name: 'RuleEditor',
	components: { NcButton, NcCheckboxRadioSwitch, NcDialog, NcSelect, PlusIcon, CloseIcon },
	props: {
		rule: { type: Object, required: true },
		people: { type: Array, default: () => [] },
	},
	data() {
		const c = this.rule.conditions || {}
		return {
			saving: false,
			triggers: TRIGGERS,
			actionTypes: ACTIONS,
			recipients: RECIPIENTS,
			statuses: TASK_STATUSES,
			priorities: PRIORITIES,
			form: {
				name: this.rule.name || '',
				trigger: this.rule.trigger || 'task_created',
				triggerValue: this.rule.triggerValue ?? '',
				actions: (this.rule.actions || []).map((a) => ({ ...a, text: Array.isArray(a.value) ? a.value.join('\n') : '' })),
			},
			cond: {
				labels: c.labels || [],
				minPriority: c.minPriority ?? null,
				titleContains: c.titleContains || '',
				hasEquipment: !!c.hasEquipment,
			},
		}
	},
	computed: {
		labels() {
			return store.project?.labels || []
		},
		condLabels: {
			get() {
				return this.labels.filter((l) => this.cond.labels.includes(l.id))
			},
			set(list) {
				this.cond.labels = list.map((l) => l.id)
			},
		},
	},
	methods: {
		addAction() {
			this.form.actions.push({ type: 'set_priority', value: 2 })
		},
		resetAction(a) {
			const defaults = { set_priority: 2, set_status: 'in_progress', assign: '', add_label: this.labels[0]?.id, set_due: 1 }
			this.$set(a, 'value', defaults[a.type] ?? null)
			if (a.type === 'notify') this.$set(a, 'to', 'managers')
			if (a.type === 'add_checklist') this.$set(a, 'text', '')
		},
		async save() {
			this.saving = true
			try {
				const data = {
					name: this.form.name.trim(),
					enabled: this.rule.enabled ?? true,
					trigger: this.form.trigger,
					triggerValue: this.form.triggerValue === null ? '' : String(this.form.triggerValue),
					conditions: { ...this.cond },
					actions: this.form.actions.map((a) => a.type === 'add_checklist'
						? { type: a.type, value: (a.text || '').split('\n').map((x) => x.trim()).filter(Boolean) }
						: { type: a.type, value: a.value, to: a.to, message: a.message }),
				}
				if (this.rule.id) await api.updateRule(store.project.id, this.rule.id, data)
				else await api.createRule(store.project.id, data)
				this.$emit('saved')
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-rule {
	fieldset {
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		padding: 8px 12px 12px;
		display: flex;
		flex-direction: column;
		gap: 8px;
	}

	legend {
		font-weight: bold;
		padding: 0 6px;
	}

	select, input, textarea {
		margin: 0;
	}

	&__days {
		display: inline-flex;
		align-items: center;
		gap: 6px;

		input {
			width: 80px;
		}
	}

	&__action {
		display: flex;
		gap: 8px;
		align-items: center;
		flex-wrap: wrap;

		> select:first-child {
			flex: 0 0 230px;
		}

		> input, > textarea {
			flex: 1 1 200px;
		}
	}
}
</style>
