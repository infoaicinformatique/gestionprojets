<template>
	<NcModal size="normal" :name="t('gestionprojets', 'Importer un tableau Deck')" @close="$emit('close')">
		<div class="gp-modal">
			<h2>{{ t('gestionprojets', 'Importer un tableau Deck') }}</h2>
			<p class="gp-muted">
				{{ projectId
					? t('gestionprojets', 'Les cartes du tableau sont ajoutées comme tâches à ce projet. Les colonnes donnent le statut, les échéances, étiquettes et personnes assignées sont reprises.')
					: t('gestionprojets', 'Un nouveau projet est créé à partir du tableau : chaque carte devient une tâche, les colonnes donnent le statut, les échéances, étiquettes et personnes assignées sont reprises.') }}
			</p>
			<div v-if="loading" class="gp-center">
				<NcLoadingIcon />
			</div>
			<p v-else-if="!boards.length" class="gp-muted">
				{{ t('gestionprojets', 'Aucun tableau Deck accessible.') }}
			</p>
			<ul v-else class="gp-boards">
				<li v-for="b in boards" :key="b.id">
					<label>
						<input v-model="selected" type="radio" :value="b.id">
						<span class="gp-boards__dot" :style="{ background: '#' + b.color }" />
						<span>{{ b.title }}</span>
						<span class="gp-muted">{{ b.owner && b.owner.displayname }}</span>
					</label>
				</li>
			</ul>
			<p v-if="progress" class="gp-muted">
				{{ progress }}
			</p>
			<div class="gp-modal__actions">
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" :disabled="!selected || running" @click="run">
					{{ t('gestionprojets', 'Importer') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { NcButton, NcLoadingIcon, NcModal } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { listBoards, importBoard } from '../services/deck.js'
import { api, errorMessage } from '../services/api.js'
import { actions } from '../store/index.js'

export default {
	name: 'DeckImportModal',
	components: { NcButton, NcLoadingIcon, NcModal },
	props: {
		/** Projet cible ; si absent, un nouveau projet est créé */
		projectId: { type: Number, default: null },
	},
	data() {
		return { boards: [], loading: true, selected: null, running: false, progress: '' }
	},
	async created() {
		try {
			this.boards = await listBoards()
		} catch (e) {
			showError(this.t('gestionprojets', 'Impossible de lire les tableaux Deck'))
		} finally {
			this.loading = false
		}
	},
	methods: {
		async run() {
			this.running = true
			try {
				let projectId = this.projectId
				const board = this.boards.find((b) => b.id === this.selected)
				if (!projectId) {
					this.progress = this.t('gestionprojets', 'Création du projet…')
					const project = await api.createProject({ name: board.title, color: '#' + board.color })
					projectId = project.id
				}
				this.progress = this.t('gestionprojets', 'Import des cartes…')
				const result = await importBoard(projectId, board.id)
				showSuccess(this.n('gestionprojets', '{n} tâche importée depuis Deck', '{n} tâches importées depuis Deck', result.created, { n: result.created }))
				await actions.loadProjects()
				this.$emit('done', projectId)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Import impossible')))
			} finally {
				this.running = false
				this.progress = ''
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-boards {
	max-height: 320px;
	overflow-y: auto;

	label {
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 6px 4px;
		border-bottom: 1px solid var(--color-border);
		cursor: pointer;
	}

	&__dot {
		width: 12px;
		height: 12px;
		border-radius: 50%;
	}
}

.gp-center {
	display: flex;
	justify-content: center;
}
</style>
