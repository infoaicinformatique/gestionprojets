<template>
	<NcModal size="normal" :name="heading" @close="close">
		<form class="gp-int" @submit.prevent="submit">
			<h2>{{ heading }}</h2>
			<p v-if="intro" class="gp-int__intro">
				{{ intro }}
			</p>
			<div v-if="loading" class="gp-int__center">
				<NcLoadingIcon :size="32" />
			</div>
			<p v-else-if="!projects.length" class="gp-int__intro">
				{{ t('gestionprojets', 'Vous ne participez à aucun projet en cours (rôle membre ou gestionnaire).') }}
			</p>
			<template v-else>
				<NcSelect v-model="project"
					:options="projects"
					label="label"
					:clearable="false"
					:input-label="t('gestionprojets', 'Projet')" />
				<template v-if="mode === 'task'">
					<NcTextField :value.sync="title" :label="t('gestionprojets', 'Titre de la tâche')" :required="true" />
					<label class="gp-int__field">
						<span>{{ t('gestionprojets', 'Échéance (facultatif)') }}</span>
						<input v-model="due" type="date">
					</label>
					<label class="gp-int__field">
						<span>{{ t('gestionprojets', 'Description') }}</span>
						<textarea v-model="description" rows="6" />
					</label>
				</template>
				<NcSelect v-else
					v-model="task"
					:options="tasks"
					label="label"
					:loading="tasksLoading"
					:placeholder="t('gestionprojets', 'Le projet lui-même')"
					:input-label="t('gestionprojets', 'Tâche (facultatif)')" />
			</template>
			<div class="gp-int__actions">
				<NcButton @click="close">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton v-if="projects.length"
					type="primary"
					native-type="submit"
					:disabled="!project || (mode === 'task' && !title.trim()) || saving">
					{{ mode === 'task' ? t('gestionprojets', 'Créer la tâche') : t('gestionprojets', 'Joindre') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { NcButton, NcLoadingIcon, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'

const api = (path) => generateUrl('/apps/gestionprojets/api/v1' + path)
const message = (e, fallback) => e?.response?.data?.message || fallback

/**
 * Fenêtre commune aux intégrations (Talk, Files) :
 * - mode « task » : créer une tâche dans un projet (titre, échéance, description) ;
 * - mode « attach » : joindre un fichier à un projet ou à une de ses tâches.
 */
export default {
	name: 'ProjectTaskDialog',
	components: { NcButton, NcLoadingIcon, NcModal, NcSelect, NcTextField },
	props: {
		mode: { type: String, default: 'task' },
		heading: { type: String, required: true },
		intro: { type: String, default: '' },
		defaultTitle: { type: String, default: '' },
		defaultDescription: { type: String, default: '' },
		/** Conversation Talk : le projet qui lui est relié est proposé d'abord */
		talkToken: { type: String, default: null },
		fileId: { type: Number, default: null },
	},
	emits: ['close', 'done'],
	data() {
		return {
			loading: true,
			saving: false,
			projects: [],
			project: null,
			tasks: [],
			task: null,
			tasksLoading: false,
			title: this.defaultTitle,
			description: this.defaultDescription,
			due: '',
		}
	},
	watch: {
		project(p) {
			if (this.mode === 'attach' && p) this.loadTasks(p.id)
		},
	},
	async mounted() {
		try {
			const { data } = await axios.get(api('/projects'))
			this.projects = data
				.filter((p) => !p.archived && ['manager', 'member'].includes(p.role))
				.map((p) => ({ ...p, label: (p.code ? p.code + ' · ' : '') + p.name }))
				.sort((a, b) => a.label.localeCompare(b.label))
			let last = null
			try { last = Number(localStorage.getItem('gestionprojets.lastProject')) || null } catch (e) { /* ignore */ }
			this.project = this.projects.find((p) => this.talkToken && p.talkToken === this.talkToken)
				|| this.projects.find((p) => p.id === last) || this.projects[0] || null
		} catch (e) {
			showError(message(e, this.t('gestionprojets', 'Gestion de projets ne répond pas')))
			this.close()
		} finally {
			this.loading = false
		}
	},
	methods: {
		close() {
			this.$emit('close')
		},
		async loadTasks(projectId) {
			this.tasksLoading = true
			this.task = null
			try {
				const { data } = await axios.get(api(`/projects/${projectId}/tasks`))
				const list = Array.isArray(data) ? data : (data.tasks || [])
				this.tasks = list.filter((t) => t.status !== 'cancelled').map((t) => ({ id: t.id, label: (t.wbs ? t.wbs + ' ' : '') + t.title }))
			} catch (e) {
				this.tasks = []
			} finally {
				this.tasksLoading = false
			}
		},
		async submit() {
			this.saving = true
			const pid = this.project.id
			try { localStorage.setItem('gestionprojets.lastProject', String(pid)) } catch (e) { /* ignore */ }
			try {
				let url
				if (this.mode === 'task') {
					const { data } = await axios.post(api(`/projects/${pid}/tasks`), {
						title: this.title.trim().slice(0, 250), description: this.description, endDate: this.due || null, type: 'task', status: 'todo',
					})
					url = generateUrl('/apps/gestionprojets/projects/{p}/tasks/{t}', { p: pid, t: data.id })
					showSuccess(this.t('gestionprojets', 'Tâche créée dans {project}', { project: this.project.label }))
				} else {
					await axios.post(api(`/projects/${pid}/attachments/link`), { fileId: this.fileId, taskId: this.task?.id || null })
					url = this.task
						? generateUrl('/apps/gestionprojets/projects/{p}/tasks/{t}', { p: pid, t: this.task.id })
						: generateUrl('/apps/gestionprojets/projects/{p}/files', { p: pid })
					showSuccess(this.task
						? this.t('gestionprojets', 'Fichier joint à la tâche « {task} »', { task: this.task.label })
						: this.t('gestionprojets', 'Fichier joint au projet {project}', { project: this.project.label }))
				}
				this.$emit('done', { url, projectId: pid })
				this.close()
			} catch (e) {
				showError(message(e, this.t('gestionprojets', 'Opération impossible')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-int {
	display: flex;
	flex-direction: column;
	gap: 10px;
	padding: 20px;

	h2 {
		margin: 0;
	}

	&__intro {
		color: var(--color-text-maxcontrast);
		margin: 0;
	}

	&__center {
		display: flex;
		justify-content: center;
		padding: 20px;
	}

	&__field {
		display: flex;
		flex-direction: column;
		gap: 4px;

		textarea, input {
			width: 100%;
			margin: 0;
		}
	}

	&__actions {
		display: flex;
		justify-content: flex-end;
		gap: 8px;
		margin-top: 6px;
	}
}
</style>
