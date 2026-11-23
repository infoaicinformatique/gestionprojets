<template>
	<NcModal size="small" :name="heading" @close="$emit('close')">
		<form class="gp-modal" @submit.prevent="create">
			<h2>{{ heading }}</h2>
			<p class="gp-muted">
				{{ isWhiteboard
					? t('gestionprojets', 'Tableau blanc enregistré dans le dossier du projet et dessiné à plusieurs avec Whiteboard.')
					: t('gestionprojets', 'Document Markdown enregistré dans le dossier du projet et édité à plusieurs avec Text.') }}
			</p>
			<NcTextField :value.sync="title" :label="t('gestionprojets', 'Titre')" :required="true" />
			<NcSelect v-model="template"
				:options="templates"
				label="label"
				:reduce="(x) => x.id"
				:clearable="false"
				:input-label="t('gestionprojets', 'Modèle')" />
			<div class="gp-modal__actions">
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" native-type="submit" :disabled="!title.trim() || saving">
					{{ t('gestionprojets', 'Créer et ouvrir') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { api, errorMessage } from '../services/api.js'
import { canOpen, openInViewer } from '../services/viewer.js'

export const WHITEBOARD_TEMPLATES = [
	{ id: 'blank', label: 'Tableau vierge' },
	{ id: 'brainstorm', label: 'Brainstorming' },
	{ id: 'retrospective', label: 'Rétrospective' },
	{ id: 'kanban', label: 'Kanban des tâches du projet' },
	{ id: 'timeline', label: 'Frise du projet (phases et jalons)' },
]

export const DOCUMENT_TEMPLATES = [
	{ id: 'blank', label: 'Document vierge' },
	{ id: 'charter', label: 'Note de cadrage' },
	{ id: 'specification', label: 'Spécification' },
	{ id: 'meeting', label: 'Compte rendu de réunion' },
	{ id: 'retrospective', label: 'Rétrospective' },
]

export default {
	name: 'DocumentModal',
	components: { NcButton, NcModal, NcSelect, NcTextField },
	props: {
		projectId: { type: Number, required: true },
		taskId: { type: Number, default: null },
		/** « document » (Text) ou « whiteboard » (Whiteboard) */
		kind: { type: String, default: 'document' },
	},
	data() {
		const whiteboard = this.kind === 'whiteboard'
		return {
			title: '',
			template: whiteboard ? 'brainstorm' : 'charter',
			templates: whiteboard ? WHITEBOARD_TEMPLATES : DOCUMENT_TEMPLATES,
			saving: false,
		}
	},
	computed: {
		isWhiteboard() {
			return this.kind === 'whiteboard'
		},
		heading() {
			return this.isWhiteboard ? this.t('gestionprojets', 'Nouveau tableau blanc') : this.t('gestionprojets', 'Nouveau document')
		},
	},
	watch: {
		template: {
			immediate: true,
			handler(id) {
				const label = this.templates.find((x) => x.id === id)?.label
				if (!this.title || this.templates.some((x) => x.label === this.title)) {
					this.title = id === 'blank' ? '' : label
				}
			},
		},
	},
	methods: {
		async create() {
			this.saving = true
			try {
				const doc = this.isWhiteboard
					? await api.createWhiteboard(this.projectId, this.title.trim(), this.template, this.taskId)
					: await api.createDocument(this.projectId, this.title.trim(), this.template, this.taskId)
				this.$emit('created', doc)
				this.$emit('close')
				if (canOpen(doc)) {
					openInViewer(doc)
				} else {
					window.open(doc.filesUrl || generateUrl('/f/{id}', { id: doc.fileId }), '_blank')
				}
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création du document impossible')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
