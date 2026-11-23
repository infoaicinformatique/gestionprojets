<template>
	<div class="gp-notes">
		<div class="gp-toolbar">
			<NcButton type="primary" @click="newMeeting">
				<template #icon>
					<AccountGroupIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Compte rendu de réunion') }}
			</NcButton>
			<NcButton @click="newNote">
				<template #icon>
					<NoteEditIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvelle note') }}
			</NcButton>
			<span class="spacer" />
			<span class="gp-muted gp-small">{{ t('gestionprojets', 'Vos notes du projet, dans la catégorie « {c} » de l\'application Notes.', { c: category }) }}</span>
		</div>

		<div v-if="loading" class="gp-center">
			<NcLoadingIcon :size="32" />
		</div>
		<NcEmptyContent v-else-if="!notes.length"
			class="gp-empty"
			:name="t('gestionprojets', 'Aucune note pour ce projet')"
			:description="t('gestionprojets', 'Prenez vos comptes rendus dans Notes : les lignes « - [ ] action @personne jj/mm/aaaa » se transforment en tâches du projet.')">
			<template #icon>
				<NoteMultipleIcon />
			</template>
		</NcEmptyContent>
		<div v-else class="gp-grid">
			<article v-for="note in notes" :key="note.id" class="gp-card gp-note">
				<header class="gp-note__head">
					<h3>{{ note.title }}</h3>
					<span class="gp-muted gp-small">{{ relativeTime(note.modified) }}</span>
				</header>
				<p class="gp-note__excerpt gp-muted">
					{{ excerpt(note.content) }}
				</p>
				<p v-if="actionCount(note)" class="gp-note__actions">
					<CheckboxBlankOutlineIcon :size="16" />
					{{ n('gestionprojets', '{n} action non convertie', '{n} actions non converties', actionCount(note), { n: actionCount(note) }) }}
				</p>
				<footer class="gp-note__foot">
					<NcButton :href="noteUrl(note.id)" target="_blank" type="tertiary">
						<template #icon>
							<OpenInNewIcon :size="18" />
						</template>
						{{ t('gestionprojets', 'Ouvrir dans Notes') }}
					</NcButton>
					<NcButton v-if="canEdit && actionCount(note)" type="secondary" :disabled="converting === note.id" @click="convert(note)">
						<template #icon>
							<PlaylistCheckIcon :size="18" />
						</template>
						{{ t('gestionprojets', 'Créer les tâches') }}
					</NcButton>
				</footer>
			</article>
		</div>
	</div>
</template>

<script>
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import AccountGroupIcon from 'vue-material-design-icons/AccountGroup.vue'
import NoteEditIcon from 'vue-material-design-icons/NoteEdit.vue'
import NoteMultipleIcon from 'vue-material-design-icons/NoteMultiple.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import PlaylistCheckIcon from 'vue-material-design-icons/PlaylistCheck.vue'
import CheckboxBlankOutlineIcon from 'vue-material-design-icons/CheckboxBlankOutline.vue'
import { api, errorMessage } from '../../services/api.js'
import { listNotes, createNote, updateNote, noteUrl, projectCategory, meetingTemplate, parseActions, linkActions } from '../../services/notes.js'
import { store, getters, actions } from '../../store/index.js'
import { relativeTime, todayISO } from '../../utils/dates.js'

export default {
	name: 'ProjectNotes',
	components: { NcButton, NcEmptyContent, NcLoadingIcon, AccountGroupIcon, NoteEditIcon, NoteMultipleIcon, OpenInNewIcon, PlaylistCheckIcon, CheckboxBlankOutlineIcon },
	data() {
		return { notes: [], loading: true, converting: null }
	},
	computed: {
		category() {
			return projectCategory(store.project)
		},
		canEdit() {
			return getters.canEdit()
		},
	},
	created() {
		this.load()
	},
	methods: {
		noteUrl,
		relativeTime,
		async load() {
			this.loading = true
			try {
				this.notes = await listNotes(store.project)
			} catch (e) {
				showError(this.t('gestionprojets', 'Impossible de lire les notes (l\'application Notes est-elle installée ?)'))
			} finally {
				this.loading = false
			}
		},
		excerpt(content) {
			const text = (content || '')
				.replace(/^#.*$/m, '')
				.replace(/\[([^\]]*)\]\([^)]*\)/g, '$1') // liens Markdown → texte
				.replace(/https?:\/\/\S+/g, '')
				.replace(/[#*_>`[\]]/g, '')
				.replace(/\s+/g, ' ')
				.trim()
			return text.length > 180 ? text.slice(0, 180) + '…' : text
		},
		actionCount(note) {
			return parseActions(note.content || '').length
		},
		async open(note) {
			window.open(noteUrl(note.id), '_blank')
		},
		async newMeeting() {
			const people = store.project.members.map((m) => m.displayName)
			const title = 'Réunion du ' + new Date().toLocaleDateString('fr-FR').replace(/\//g, '-')
			try {
				const note = await createNote(store.project, title, meetingTemplate(store.project, people))
				this.notes.unshift(note)
				this.open(note)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création de la note impossible')))
			}
		},
		async newNote() {
			const title = window.prompt(this.t('gestionprojets', 'Titre de la note'), store.project.name)
			if (!title) return
			try {
				const note = await createNote(store.project, title, '# ' + title + '\n\n')
				this.notes.unshift(note)
				this.open(note)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		/**
		 * Convertit les cases à cocher non cochées de la note en tâches du projet,
		 * puis ajoute dans la note le lien de chaque tâche créée.
		 */
		async convert(note) {
			this.converting = note.id
			try {
				const found = parseActions(note.content)
				const today = todayISO()
				const items = found.map((a) => ({
					key: 'line-' + a.line,
					title: a.title,
					startDate: a.endDate ? (a.endDate < today ? a.endDate : today) : null,
					endDate: a.endDate,
					assignees: a.assignees,
					description: 'Action issue de la note « ' + note.title + ' ».',
				}))
				const result = await api.importTasks(store.project.id, items, 'notes')
				const links = found
					.map((a) => ({ line: a.line, id: result.ids['line-' + a.line] }))
					.filter((l) => l.id)
					.map((l) => ({ ...l, url: window.location.origin + generateUrl('/apps/gestionprojets/projects/{p}/tasks/{t}', { p: store.project.id, t: l.id }) }))
				const updated = await updateNote(note.id, linkActions(note.content, links))
				Object.assign(note, updated)
				await actions.loadTasks(store.project.id)
				actions.touch()
				showSuccess(this.n('gestionprojets', '{n} tâche créée', '{n} tâches créées', result.created, { n: result.created }))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Conversion impossible')))
			} finally {
				this.converting = null
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-small {
	font-size: 12px;
}

.gp-center {
	display: flex;
	justify-content: center;
	padding: 40px;
}

.gp-note {
	display: flex;
	flex-direction: column;
	gap: 8px;

	&__head {
		display: flex;
		justify-content: space-between;
		gap: 8px;
		align-items: baseline;

		h3 {
			margin: 0;
		}
	}

	&__excerpt {
		margin: 0;
		overflow-wrap: anywhere;
		font-size: 13px;
		flex: 1;
	}

	&__actions {
		display: flex;
		align-items: center;
		gap: 4px;
		font-size: 13px;
		color: var(--color-warning-text, #a37200);
		margin: 0;
	}

	&__foot {
		display: flex;
		justify-content: space-between;
		gap: 8px;
		flex-wrap: wrap;
	}
}
</style>
