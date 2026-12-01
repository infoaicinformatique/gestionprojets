<template>
	<NcModal size="normal" :name="title" @close="$emit('close')">
		<form class="gp-modal" @submit.prevent="save">
			<h2>{{ title }}</h2>
			<div v-if="!project && templates.length" class="gp-field gp-project-template">
				<span>{{ t('gestionprojets', 'Partir d\'un modèle') }}</span>
				<select v-model="templateId">
					<option :value="null">
						{{ t('gestionprojets', 'Projet vide') }}
					</option>
					<option v-for="tp in templates" :key="tp.id" :value="tp.id">
						{{ tp.name }} — {{ n('gestionprojets', '%n tâche', '%n tâches', tp.taskCount) }}<template v-if="tp.durationDays">, {{ n('gestionprojets', '%n jour', '%n jours', tp.durationDays) }}</template>
					</option>
				</select>
				<span v-if="template && template.description" class="gp-muted gp-small" v-text="plain(template.description)" />
			</div>
			<NcTextField :value.sync="form.name"
				:label="t('gestionprojets', 'Nom du projet')"
				:required="true"
				:autofocus="true" />
			<div class="gp-form-row">
				<NcTextField :value.sync="form.code" :label="t('gestionprojets', 'Code / référence')" />
				<NcSelect v-if="!templateId"
					v-model="status"
					:options="statuses"
					label="label"
					:clearable="false"
					:input-label="t('gestionprojets', 'Statut')" />
			</div>
			<template v-if="templateId">
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Date de démarrage') }}</span>
						<input v-model="form.startDate" type="date" required>
					</label>
				</div>
				<p class="gp-muted gp-small">
					{{ t('gestionprojets', 'Phases, tâches, checklists, durées, dépendances, étiquettes, modules, automatisations et contrats sont repris du modèle ; toutes les dates sont recalées sur la date de démarrage.') }}
				</p>
				<label v-if="template && template.members > 0" class="gp-check">
					<input v-model="withTeam" type="checkbox">
					{{ n('gestionprojets', 'Reprendre l\'équipe du modèle (%n membre)', 'Reprendre l\'équipe du modèle (%n membres)', template.members) }}
				</label>
			</template>
			<div v-else class="gp-form-row">
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Début') }}</span>
					<input v-model="form.startDate" type="date">
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Fin') }}</span>
					<input v-model="form.endDate" type="date" :min="form.startDate || null">
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Budget') }} ({{ store.config.currency }})</span>
					<input v-model="form.budget" type="number" min="0" step="100">
				</label>
			</div>
			<div v-if="!templateId" class="gp-field">
				<span>{{ t('gestionprojets', 'Description') }}</span>
				<TextEditor v-if="store.config.textEnabled" v-model="form.description" />
				<textarea v-else v-model="form.description" rows="4" />
			</div>
			<div v-if="!templateId" class="gp-field">
				<span>{{ t('gestionprojets', 'Couleur') }}</span>
				<div class="gp-colors">
					<button v-for="c in colors"
						:key="c"
						type="button"
						class="gp-color"
						:class="{ selected: form.color === c }"
						:style="{ background: c }"
						:aria-label="c"
						@click="form.color = c" />
					<NcColorPicker v-model="form.color">
						<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Autre couleur')">
							<template #icon>
								<PaletteIcon :size="20" />
							</template>
						</NcButton>
					</NcColorPicker>
				</div>
			</div>
			<details v-if="!templateId" class="gp-field gp-project-modules" :open="!project">
				<summary>
					{{ t('gestionprojets', 'Modules affichés dans le menu du projet') }}
					<span class="gp-muted gp-small">({{ t('gestionprojets', '{n} sur {total}', { n: totalModules - form.hiddenModules.length, total: totalModules }) }})</span>
				</summary>
				<p class="gp-muted gp-small">
					{{ t('gestionprojets', 'Masquez les modules inutiles pour garder un menu simple. Vous pourrez les réafficher à tout moment ; leurs données sont conservées.') }}
				</p>
				<ModulePicker v-model="form.hiddenModules" />
			</details>
			<div class="gp-modal__actions">
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" native-type="submit" :disabled="saving || !form.name.trim()">
					{{ project ? t('gestionprojets', 'Enregistrer') : t('gestionprojets', 'Créer le projet') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcColorPicker, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'
import PaletteIcon from 'vue-material-design-icons/Palette.vue'
import TextEditor from './TextEditor.vue'
import ModulePicker from './ModulePicker.vue'
import { MODULES } from '../utils/modules.js'
import { PROJECT_STATUSES, COLORS, projectStatusOf } from '../utils/constants.js'
import { store, actions } from '../store/index.js'
import { api } from '../services/api.js'

export default {
	name: 'ProjectFormModal',
	components: { NcButton, NcColorPicker, NcModal, NcSelect, NcTextField, PaletteIcon, TextEditor, ModulePicker },
	props: {
		project: { type: Object, default: null },
	},
	data() {
		const p = this.project || {}
		return {
			store,
			saving: false,
			colors: COLORS,
			statuses: PROJECT_STATUSES,
			status: projectStatusOf(p.status || 'planned'),
			form: {
				name: p.name || '',
				code: p.code || '',
				description: p.description || '',
				color: p.color || COLORS[Math.floor(Math.random() * COLORS.length)],
				startDate: p.startDate || '',
				endDate: p.endDate || '',
				budget: p.budget ?? '',
				hiddenModules: [...(p.hiddenModules || [])],
			},
			totalModules: MODULES.length,
			templates: [],
			templateId: null,
			withTeam: true,
		}
	},
	computed: {
		template() {
			return this.templates.find((tp) => tp.id === this.templateId) || null
		},
		title() {
			return this.project ? this.t('gestionprojets', 'Modifier le projet') : this.t('gestionprojets', 'Nouveau projet')
		},
	},
	created() {
		if (!this.project) {
			api.templates().then((list) => { this.templates = list }).catch(() => {})
		}
	},
	methods: {
		plain(html) {
			const d = document.createElement('div')
			d.innerHTML = html || ''
			return (d.textContent || '').slice(0, 200)
		},
		async save() {
			this.saving = true
			try {
				if (this.templateId) {
					const project = await actions.createFromTemplate(this.templateId, {
						name: this.form.name, code: this.form.code || null, startDate: this.form.startDate || null, team: this.withTeam,
					})
					this.$emit('saved', project)
					return
				}
				const data = {
					...this.form,
					status: this.status.id,
					startDate: this.form.startDate || null,
					endDate: this.form.endDate || null,
					budget: this.form.budget === '' ? null : Number(this.form.budget),
				}
				const result = this.project ? await actions.updateProject(data) : await actions.createProject(data)
				this.$emit('saved', result)
			} catch (e) {
				// message déjà affiché
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.gp-check { display: flex; gap: 6px; align-items: flex-start; }
.gp-project-modules summary {
	cursor: pointer;
	font-weight: bold;
	padding: 4px 0;
}
</style>
