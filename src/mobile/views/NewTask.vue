<template>
	<div class="m-page">
		<div v-if="equipment" class="m-card m-small">
			🔧 {{ t('gestionprojets', 'Intervention sur {name}', { name: equipment.name }) }}
		</div>
		<label v-else class="m-field">
			<span>{{ t('gestionprojets', 'Projet') }}</span>
			<select v-model.number="projectId">
				<option v-for="p in projects" :key="p.id" :value="p.id">{{ p.name }}</option>
			</select>
		</label>
		<label class="m-field">
			<span>{{ equipment ? t('gestionprojets', 'Problème constaté ou intervention') : t('gestionprojets', 'Titre') }}</span>
			<input ref="title"
				v-model="title"
				type="text"
				maxlength="250"
				enterkeyhint="done">
		</label>
		<label class="m-field">
			<span>{{ t('gestionprojets', 'Échéance') }}</span>
			<input v-model="endDate" type="date" :disabled="noEnd">
		</label>
		<label v-if="!equipment" class="m-switch">
			<input v-model="noEnd" type="checkbox">
			<span>{{ t('gestionprojets', 'Pas de date de fin (durée inconnue)') }}</span>
		</label>
		<div class="m-field">
			<span>{{ t('gestionprojets', 'Priorité') }}</span>
			<div class="m-segment">
				<button v-for="p in priorities"
					:key="p.id"
					type="button"
					:class="{ on: priority === p.id }"
					@click="priority = p.id">
					{{ p.label }}
				</button>
			</div>
		</div>
		<label class="m-switch">
			<input v-model="assignMe" type="checkbox">
			<span>{{ t('gestionprojets', 'Me l\'affecter') }}</span>
		</label>
		<label class="m-field">
			<span>{{ t('gestionprojets', 'Description') }}</span>
			<textarea v-model="description" rows="4" />
		</label>
		<div class="m-field">
			<span>{{ t('gestionprojets', 'Photos') }}</span>
			<div class="m-photos">
				<label class="m-photo-add">
					<span>＋ {{ t('gestionprojets', 'Photo') }}</span>
					<input type="file" accept="image/*" multiple @change="addPhotos">
				</label>
				<a v-for="(p, i) in previews" :key="i" href="#" @click.prevent="removePhoto(i)">
					<img :src="p" alt="">
				</a>
			</div>
			<span v-if="files.length && !state.online" class="m-small m-muted">{{ t('gestionprojets', 'Les photos nécessitent une connexion : la tâche sera créée sans elles.') }}</span>
		</div>
		<button class="m-btn primary wide" :disabled="!canSave || saving" @click="save">
			{{ saving ? t('gestionprojets', 'Création…') : t('gestionprojets', 'Créer la tâche') }}
		</button>
	</div>
</template>

<script>
import { showError, showSuccess, showInfo } from '@nextcloud/dialogs'
import axios from '@nextcloud/axios'
import { state, get, send, loadProjects, canEdit, api } from '../state.js'
import { PRIORITIES } from '../../utils/constants.js'
import { todayISO } from '../../utils/dates.js'
import { errorMessage } from '../../services/api.js'

export default {
	name: 'NewTask',
	data() {
		return {
			state,
			projectId: Number(this.$route.query.project) || null,
			equipment: null,
			title: '',
			endDate: todayISO(),
			noEnd: false,
			priority: 1,
			assignMe: true,
			description: '',
			files: [],
			previews: [],
			saving: false,
			priorities: PRIORITIES,
		}
	},
	computed: {
		projects() {
			return state.projects.filter((p) => canEdit(p.id))
		},
		canSave() {
			return this.title.trim() && (this.equipment || this.projectId)
		},
	},
	async created() {
		const eid = Number(this.$route.query.equipment)
		state.title = this.t('gestionprojets', 'Nouvelle tâche')
		if (eid) {
			try {
				this.equipment = await get('/equipments/' + eid)
				state.title = this.t('gestionprojets', 'Signaler une intervention')
			} catch (e) {
				showError(errorMessage(e))
			}
		}
		await loadProjects()
		if (!this.projectId && this.projects.length) this.projectId = this.projects[0].id
		this.$nextTick(() => this.$refs.title?.focus())
	},
	beforeDestroy() {
		this.previews.forEach((u) => URL.revokeObjectURL(u))
	},
	methods: {
		addPhotos(event) {
			for (const f of Array.from(event.target.files || [])) {
				this.files.push(f)
				this.previews.push(URL.createObjectURL(f))
			}
			event.target.value = ''
		},
		removePhoto(i) {
			URL.revokeObjectURL(this.previews[i])
			this.files.splice(i, 1)
			this.previews.splice(i, 1)
		},
		async save() {
			this.saving = true
			const title = this.title.trim()
			try {
				let res
				if (this.equipment) {
					res = await send('POST', '/equipments/' + this.equipment.id + '/interventions', {
						title,
						description: this.description,
						priority: this.priority,
						endDate: this.endDate || null,
						assignee: this.assignMe ? state.config.uid : null,
					}, title)
				} else {
					res = await send('POST', '/projects/' + this.projectId + '/tasks', {
						title,
						description: this.description ? this.description.replace(/\n/g, '<br>') : '',
						priority: this.priority,
						startDate: this.noEnd || !this.endDate ? todayISO() : (this.endDate < todayISO() ? this.endDate : todayISO()),
						endDate: this.noEnd ? null : (this.endDate || null),
						assignees: this.assignMe ? [{ userId: state.config.uid, allocation: 100 }] : [],
					}, title)
				}
				if (res.queued) {
					showInfo(this.t('gestionprojets', 'Hors connexion : la tâche sera créée au retour du réseau'))
					this.$router.replace('/')
					return
				}
				const task = res.data
				if (this.files.length) {
					const form = new FormData()
					for (const f of this.files) form.append('file[]', f)
					try {
						await axios.post(api('/projects/' + task.projectId + '/attachments/upload') + '?taskId=' + task.id, form, { headers: { 'Content-Type': 'multipart/form-data' } })
					} catch (e) {
						showError(this.t('gestionprojets', 'Tâche créée, mais les photos n\'ont pas pu être envoyées'))
					}
				}
				showSuccess(this.t('gestionprojets', 'Tâche créée'))
				this.$router.replace('/task/' + task.id)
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
.m-switch {
	display: flex;
	align-items: center;
	gap: 10px;
	margin-bottom: 12px;
	min-height: 44px;
}

.m-switch input {
	width: 24px !important;
	min-height: 24px !important;
	flex: 0 0 24px;
}
</style>
