<template>
	<NcModal size="large" :name="t('gestionprojets', 'Nouvelle tâche')" @close="$emit('close')">
		<form class="gp-modal gp-newtask gp-filedrop--label"
			:class="{ 'gp-filedrop--over': dropOver }"
			:data-drop-label="t('gestionprojets', 'Déposez les fichiers pour les joindre à la nouvelle tâche')"
			@submit.prevent="save"
			@dragenter="onDragEnter"
			@dragover="onDragOver"
			@dragleave="onDragLeave"
			@drop="onDrop">
			<h2>{{ t('gestionprojets', 'Nouvelle tâche') }}</h2>
			<div class="gp-newtask__body">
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

				<label v-if="equipments.length" class="gp-field">
					<span>{{ t('gestionprojets', 'Équipement concerné') }}</span>
					<select v-model="equipmentId">
						<option :value="null">{{ t('gestionprojets', 'Aucun') }}</option>
						<option v-for="e in equipments" :key="e.id" :value="e.id">{{ [e.code, e.name, e.location].filter(Boolean).join(' · ') }}</option>
					</select>
				</label>

				<div class="gp-form-row">
					<NcSelect v-model="status"
						:options="statuses"
						label="label"
						:clearable="false"
						:input-label="t('gestionprojets', 'Statut')" />
					<NcSelect v-model="priority"
						:options="priorities"
						label="label"
						:clearable="false"
						:input-label="t('gestionprojets', 'Priorité')" />
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Validateur (approuve la tâche avant sa clôture)') }}</span>
						<select v-model="form.approver">
							<option value="">{{ t('gestionprojets', 'Aucun') }}</option>
							<option v-for="m in people" :key="m.id" :value="m.id">{{ m.name }}</option>
						</select>
					</label>
				</div>

				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ isMilestone ? t('gestionprojets', 'Date du jalon') : t('gestionprojets', 'Début') }}</span>
						<input v-model="form.startDate" type="date">
					</label>
					<div v-if="!isMilestone" class="gp-field">
						<span>{{ t('gestionprojets', 'Fin') }}</span>
						<input v-model="form.endDate"
							type="date"
							:min="form.startDate || null"
							:disabled="noEnd"
							:aria-label="t('gestionprojets', 'Fin')">
						<NcCheckboxRadioSwitch :checked.sync="noEnd">
							{{ t('gestionprojets', 'Pas de date de fin (durée inconnue)') }}
						</NcCheckboxRadioSwitch>
					</div>
					<label v-if="!isMilestone" class="gp-field">
						<span>{{ t('gestionprojets', 'Charge estimée (h)') }}</span>
						<input v-model="form.estimatedHours" type="number" min="0" step="0.5">
					</label>
				</div>

				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Répéter') }}</span>
						<select v-model="form.recurrence">
							<option value="">{{ t('gestionprojets', 'Jamais') }}</option>
							<option value="daily">{{ t('gestionprojets', 'Chaque jour') }}</option>
							<option value="weekly">{{ t('gestionprojets', 'Chaque semaine') }}</option>
							<option value="monthly">{{ t('gestionprojets', 'Chaque mois') }}</option>
							<option value="yearly">{{ t('gestionprojets', 'Chaque année') }}</option>
						</select>
					</label>
					<label v-if="form.recurrence" class="gp-field">
						<span>{{ t('gestionprojets', 'Tous les') }}</span>
						<input v-model="form.recurrenceInterval" type="number" min="1" max="365">
					</label>
					<label v-if="form.recurrence" class="gp-field">
						<span>{{ t('gestionprojets', 'Jusqu\'au') }}</span>
						<input v-model="form.recurrenceEnd" type="date" :min="form.startDate || null">
					</label>
				</div>

				<label v-if="!isMilestone" class="gp-field">
					<span>{{ t('gestionprojets', 'Avancement : {p} %', { p: form.progress }) }}</span>
					<input v-model.number="form.progress" type="range" min="0" max="100" step="5">
				</label>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Ressources affectées') }}</span>
					<ResourcePicker v-model="assignees" />
					<AbsenceWarning :user-ids="assignees.map((a) => a.userId).filter(Boolean)"
						:start="form.startDate"
						:end="isMilestone ? form.startDate : form.endDate" />
					<div v-for="a in assignees" :key="a.key" class="gp-alloc">
						<span>{{ a.label }}</span>
						<input v-model.number="allocations[a.key]"
							type="number"
							min="0"
							max="200"
							step="10"
							:aria-label="t('gestionprojets', 'Allocation en %')">
						<span class="gp-muted">%</span>
					</div>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Étiquettes') }}</span>
					<NcSelect v-model="labels"
						:aria-label-combobox="t('gestionprojets', 'Étiquettes')"
						:options="projectLabels"
						:multiple="true"
						label="name"
						:placeholder="projectLabels.length ? t('gestionprojets', 'Choisir…') : t('gestionprojets', 'Créez des étiquettes dans l\'onglet Équipe')">
						<template #option="option">
							<span class="gp-label-chip" :style="{ background: option.color }">{{ option.name }}</span>
						</template>
					</NcSelect>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Couleur dans le Gantt') }}</span>
					<div class="gp-colors">
						<button type="button"
							class="gp-color"
							:class="{ selected: !form.color }"
							:style="{ background: 'repeating-linear-gradient(45deg, #ccc, #ccc 3px, #fff 3px, #fff 6px)' }"
							:title="t('gestionprojets', 'Couleur du projet')"
							@click="form.color = null" />
						<button v-for="c in colors"
							:key="c"
							type="button"
							class="gp-color"
							:class="{ selected: form.color === c }"
							:style="{ background: c }"
							@click="form.color = c" />
					</div>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Description') }}</span>
					<TextEditor v-if="store.config.textEnabled" v-model="form.description" />
					<textarea v-else
						v-model="form.description"
						rows="4"
						:placeholder="t('gestionprojets', 'Ajouter une description (Markdown pris en charge)…')" />
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Dépendances (prédécesseurs)') }}</span>
					<ul v-if="deps.length" class="gp-deps">
						<li v-for="(d, i) in deps" :key="d.task.id">
							<span class="gp-badge gp-badge--outline" style="--gp-badge-color: #777">{{ d.type }}</span>
							<span>{{ d.task.label.trim() }}</span>
							<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Supprimer')" @click="deps.splice(i, 1)">
								<template #icon>
									<CloseIcon :size="16" />
								</template>
							</NcButton>
						</li>
					</ul>
					<div class="gp-form-row">
						<NcSelect v-model="newDep.task"
							:aria-label-combobox="t('gestionprojets', 'Ajouter un prédécesseur…')"
							:options="depOptions"
							label="label"
							:placeholder="t('gestionprojets', 'Ajouter un prédécesseur…')" />
						<select v-model="newDep.type" :aria-label="t('gestionprojets', 'Type de lien')">
							<option v-for="d in depTypes" :key="d.id" :value="d.id">{{ d.label }}</option>
						</select>
						<NcButton :disabled="!newDep.task" @click="addDep">
							{{ t('gestionprojets', 'Lier') }}
						</NcButton>
					</div>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Checklist') }}</span>
					<ul v-if="checklist.length" class="gp-checklist">
						<li v-for="(item, i) in checklist" :key="i">
							<span>☐ {{ item }}</span>
							<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Supprimer')" @click="checklist.splice(i, 1)">
								<template #icon>
									<CloseIcon :size="16" />
								</template>
							</NcButton>
						</li>
					</ul>
					<div class="gp-inline-form">
						<input v-model="newItem"
							type="text"
							:placeholder="t('gestionprojets', 'Nouvel élément…')"
							@keydown.enter.prevent="addItem">
						<NcButton :disabled="!newItem.trim()" @click="addItem">
							{{ t('gestionprojets', 'Ajouter') }}
						</NcButton>
					</div>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Fichiers') }}</span>
					<ul v-if="files.length" class="gp-checklist">
						<li v-for="(f, i) in files" :key="i">
							<span><PaperclipIcon :size="14" class="gp-inline-icon" /> {{ f.name }}</span>
							<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Supprimer')" @click="files.splice(i, 1)">
								<template #icon>
									<CloseIcon :size="16" />
								</template>
							</NcButton>
						</li>
					</ul>
					<div>
						<NcButton @click="$refs.file.click()">
							<template #icon>
								<PaperclipIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Joindre des fichiers…') }}
						</NcButton>
						<span class="gp-muted gp-small">{{ t('gestionprojets', 'ou glissez-les n\'importe où dans cette fenêtre') }}</span>
						<input ref="file"
							type="file"
							multiple
							style="display: none"
							@change="files.push(...$event.target.files); $event.target.value = ''">
					</div>
				</div>

				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Commentaire') }}</span>
					<textarea v-model="form.comment"
						rows="2"
						:placeholder="t('gestionprojets', 'Premier commentaire (facultatif)…')" />
				</label>
			</div>

			<div class="gp-modal__actions">
				<NcCheckboxRadioSwitch :checked.sync="createAnother">
					{{ t('gestionprojets', 'Créer une autre tâche') }}
				</NcCheckboxRadioSwitch>
				<span style="flex: 1" />
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" native-type="submit" :disabled="saving || !form.title.trim()">
					{{ saving ? t('gestionprojets', 'Création…') : t('gestionprojets', 'Créer') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import ResourcePicker from './ResourcePicker.vue'
import TextEditor from './TextEditor.vue'
import AbsenceWarning from './AbsenceWarning.vue'
import { TASK_TYPES, TASK_STATUSES, PRIORITIES, DEPENDENCY_TYPES, COLORS, byId } from '../utils/constants.js'
import { todayISO, addDays } from '../utils/dates.js'
import { store, getters, actions } from '../store/index.js'
import { api, errorMessage } from '../services/api.js'
import { hasFiles } from '../directives/taskDrop.js'

const emptyForm = (start, end) => ({
	title: '',
	description: '',
	startDate: start,
	endDate: end,
	estimatedHours: '',
	approver: '',
	recurrence: '',
	recurrenceInterval: 1,
	recurrenceEnd: '',
	progress: 0,
	color: null,
	comment: '',
})

export default {
	name: 'TaskFormModal',
	components: { NcButton, NcCheckboxRadioSwitch, NcModal, NcSelect, NcTextField, ResourcePicker, TextEditor, AbsenceWarning, CloseIcon, PaperclipIcon },
	props: {
		defaults: { type: Object, default: () => ({}) },
	},
	data() {
		const start = this.defaults.startDate || store.project?.startDate || todayISO()
		return {
			store,
			saving: false,
			createAnother: false,
			types: TASK_TYPES,
			statuses: TASK_STATUSES,
			priorities: PRIORITIES,
			depTypes: DEPENDENCY_TYPES,
			colors: COLORS,
			type: byId(TASK_TYPES, this.defaults.type || 'task'),
			status: byId(TASK_STATUSES, this.defaults.status || 'todo') || TASK_STATUSES[0],
			priority: PRIORITIES[1],
			parent: null,
			assignees: [],
			allocations: {},
			labels: [],
			deps: [],
			newDep: { task: null, type: 'FS' },
			checklist: [],
			newItem: '',
			files: [],
			noEnd: false,
			dropOver: false,
			dropDepth: 0,
			equipments: [],
			equipmentId: this.defaults.equipmentId || null,
			form: emptyForm(start, this.defaults.endDate || addDays(start, 4)),
		}
	},
	computed: {
		isMilestone() {
			return this.type.id === 'milestone'
		},
		parents() {
			return getters.tree()
				.filter(({ task }) => task.type !== 'milestone')
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
		/** Comptes de l'équipe pouvant valider (membres individuels et propriétaire) */
		people() {
			const p = store.project
			const list = (p?.members || []).filter((m) => m.type === 'user').map((m) => ({ id: m.principal, name: m.displayName }))
			if (p?.ownerId && !list.some((m) => m.id === p.ownerId)) list.unshift({ id: p.ownerId, name: p.ownerDisplayName })
			return list
		},
		projectLabels() {
			return store.project?.labels || []
		},
		depOptions() {
			const linked = new Set(this.deps.map((d) => d.task.id))
			return getters.tree()
				.filter(({ task }) => !linked.has(task.id))
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
	},
	watch: {
		assignees(list) {
			for (const a of list) {
				if (this.allocations[a.key] === undefined) this.$set(this.allocations, a.key, 100)
			}
		},
	},
	created() {
		api.listEquipments(store.project.id).then((list) => { this.equipments = list }).catch(() => {})
		if (this.defaults.parentId) {
			this.parent = this.parents.find((p) => p.id === this.defaults.parentId) || null
		}
	},
	methods: {
		addDep() {
			this.deps.push({ task: this.newDep.task, type: this.newDep.type })
			this.newDep = { task: null, type: 'FS' }
		},
		// Fichiers déposés depuis l'ordinateur sur la fenêtre : joints à la tâche à sa création
		onDragEnter(e) {
			if (!hasFiles(e)) return
			e.preventDefault()
			this.dropDepth++
			this.dropOver = true
		},
		onDragOver(e) {
			if (!hasFiles(e)) return
			e.preventDefault()
			e.dataTransfer.dropEffect = 'copy'
		},
		onDragLeave(e) {
			if (!hasFiles(e)) return
			this.dropDepth = Math.max(0, this.dropDepth - 1)
			if (!this.dropDepth) this.dropOver = false
		},
		onDrop(e) {
			this.dropDepth = 0
			this.dropOver = false
			// déjà pris en charge par l'éditeur de description, par exemple
			if (!hasFiles(e) || e.defaultPrevented) return
			e.preventDefault()
			this.files.push(...Array.from(e.dataTransfer.files || []))
		},
		addItem() {
			if (!this.newItem.trim()) return
			this.checklist.push(this.newItem.trim())
			this.newItem = ''
		},
		async save() {
			this.saving = true
			let task
			try {
				const f = this.form
				const data = {
					title: f.title.trim(),
					description: f.description,
					type: this.type.id,
					status: this.status.id,
					priority: this.priority.id,
					parentId: this.parent?.id || null,
					startDate: f.startDate || null,
					endDate: this.isMilestone ? (f.startDate || null) : (this.noEnd ? null : (f.endDate || null)),
					estimatedHours: f.estimatedHours === '' || this.isMilestone ? null : Number(f.estimatedHours),
					approver: f.approver || null,
					color: f.color,
					equipmentId: this.equipmentId,
					labels: this.labels.map((l) => l.id),
					assignees: this.assignees.map((a) => ({ resourceId: a.resourceId, userId: a.userId, allocation: this.allocations[a.key] ?? 100 })),
				}
				if (!this.isMilestone && f.progress && this.status.id !== 'done') data.progress = f.progress
				if (f.recurrence) {
					Object.assign(data, { recurrence: f.recurrence, recurrenceInterval: Number(f.recurrenceInterval) || 1, recurrenceEnd: f.recurrenceEnd || null })
				}
				task = await actions.createTask(data)
			} catch (e) {
				// erreur affichée par le store
				this.saving = false
				return
			}
			// Éléments rattachés à la tâche une fois créée ; un échec n'annule pas la création
			const extras = this.deps.length || this.checklist.length || this.files.length || this.form.comment.trim()
			try {
				for (const d of this.deps) {
					await actions.addDependency(d.task.id, task.id, d.type)
				}
				for (const item of this.checklist) {
					await api.addChecklistItem(task.id, item)
				}
				if (this.files.length) {
					await api.uploadAttachments(store.project.id, task.id, this.files, () => {})
				}
				if (this.form.comment.trim()) {
					await api.addComment(task.id, this.form.comment.trim())
				}
			} catch (e) {
				showError(this.t('gestionprojets', 'Tâche créée, mais un élément n\'a pas pu être ajouté : {error}', { error: errorMessage(e) }))
			}
			if (extras) {
				await actions.loadTasks(store.project.id)
			}
			this.saving = false
			if (this.createAnother) {
				this.form = emptyForm(this.form.startDate, this.form.endDate)
				this.labels = []
				this.deps = []
				this.checklist = []
				this.files = []
			} else {
				this.$emit('close')
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-newtask {
	max-height: min(80vh, calc(100vh - 140px));
	padding-bottom: 12px;

	&__body {
		display: flex;
		flex-direction: column;
		gap: 12px;
		overflow-y: auto;
		min-height: 0;
		flex: 1 1 auto;
		padding-right: 4px;
	}

	.gp-modal__actions {
		align-items: center;
		border-top: 1px solid var(--color-border);
		padding-top: 12px;
	}
}

.gp-alloc {
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 13px;

	span:first-child {
		flex: 1;
	}

	input {
		width: 80px !important;
	}
}

.gp-deps, .gp-checklist {
	list-style: none;
	margin: 0;
	padding: 0;

	li {
		display: flex;
		align-items: center;
		gap: 8px;
		min-height: 34px;
	}
}

.gp-inline-form {
	display: flex;
	gap: 8px;

	input {
		flex: 1;
	}
}

.gp-inline-icon {
	display: inline-flex;
	vertical-align: text-bottom;
}
</style>
