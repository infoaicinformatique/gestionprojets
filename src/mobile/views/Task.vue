<template>
	<div class="m-page">
		<div v-if="!task" class="m-empty">
			{{ error || '…' }}
		</div>
		<template v-else>
			<div class="m-card">
				<div class="m-small m-muted" @click="$router.push('/project/' + task.projectId)">
					<span class="m-dot" :style="{ background: projectColor }" /> {{ projectName }}
				</div>
				<h2 class="m-task-title" :class="{ done: task.status === 'done' }">
					{{ task.title }}
				</h2>
				<div class="m-actions" style="margin-top: 4px">
					<span class="m-chip" :style="{ background: status.color, color: '#fff' }">{{ status.label }}</span>
					<span v-if="task.priority >= 2" class="m-chip" :class="task.priority === 3 ? 'danger' : 'warn'">{{ priority.label }}</span>
					<span v-if="overdue" class="m-chip danger">{{ t('gestionprojets', 'En retard') }}</span>
					<span v-if="task.type === 'milestone'" class="m-chip">◆ {{ t('gestionprojets', 'Jalon') }}</span>
					<SlaChip v-if="task.slaContractId" :task="task" />
				</div>
				<div v-if="task.requesterEmail" class="m-muted" style="margin-top: 4px; font-size: 13px">
					{{ t('gestionprojets', 'Demandeur : {n}', { n: task.requesterName || task.requesterEmail }) }}
				</div>
			</div>

			<!-- Validation demandée -->
			<div v-if="canDecide" class="m-card m-approval">
				<h3>👍 {{ t('gestionprojets', 'Votre validation est demandée') }}</h3>
				<textarea v-model="decisionComment" :placeholder="t('gestionprojets', 'Commentaire (obligatoire pour un refus)')" />
				<div class="m-actions">
					<button class="m-btn primary" @click="decide('approve')">
						{{ t('gestionprojets', 'Valider') }}
					</button>
					<button class="m-btn danger" :disabled="!decisionComment.trim()" @click="decide('reject')">
						{{ t('gestionprojets', 'Refuser') }}
					</button>
				</div>
			</div>
			<div v-else-if="task.approvalStatus === 'pending'" class="m-card m-small">
				⏳ {{ t('gestionprojets', 'En attente de validation par {name}', { name: approverName }) }}
			</div>
			<div v-else-if="task.approvalStatus === 'rejected' && task.approvalComment" class="m-card m-small">
				↩ {{ t('gestionprojets', 'Refusée : {comment}', { comment: task.approvalComment }) }}
			</div>

			<!-- Statut et avancement -->
			<div v-if="editable" class="m-card">
				<h3>{{ t('gestionprojets', 'Statut') }}</h3>
				<div class="m-segment m-wrap">
					<button v-for="s in statuses"
						:key="s.id"
						:class="{ on: task.status === s.id }"
						@click="update({ status: s.id })">
						{{ s.label }}
					</button>
				</div>
				<template v-if="task.type !== 'milestone'">
					<h3 style="margin-top: 14px">
						{{ t('gestionprojets', 'Avancement : {p} %', { p: progress }) }}
					</h3>
					<input v-model.number="progress"
						type="range"
						min="0"
						max="100"
						step="10"
						class="m-range"
						@change="update({ progress })">
				</template>
			</div>

			<!-- Chronomètre et temps -->
			<div v-if="editable && task.type !== 'milestone'" class="m-card">
				<h3>⏱ {{ t('gestionprojets', 'Temps passé : {h}', { h: formatHours(spent) }) }}<template v-if="task.estimatedHours"> / {{ formatHours(task.estimatedHours) }}</template></h3>
				<div class="m-actions">
					<button v-if="timerHere" class="m-btn danger" @click="stopTimer">
						{{ t('gestionprojets', 'Arrêter le chronomètre') }}
					</button>
					<button v-else class="m-btn primary" :disabled="!state.online" @click="startTimer">
						▶ {{ t('gestionprojets', 'Démarrer le chronomètre') }}
					</button>
				</div>
				<div class="m-inline" style="margin-top: 10px">
					<input v-model="hours"
						type="text"
						inputmode="decimal"
						:placeholder="t('gestionprojets', 'Heures (ex. 1,5)')">
					<button class="m-btn" :disabled="!validHours" @click="addTime">
						{{ t('gestionprojets', 'Ajouter') }}
					</button>
				</div>
			</div>

			<!-- Commentaires -->
			<div class="m-card">
				<h3>💬 {{ t('gestionprojets', 'Commentaires') }}</h3>
				<div v-if="!comments.length" class="m-small m-muted">
					{{ t('gestionprojets', 'Aucun commentaire') }}
				</div>
				<div v-for="c in comments" :key="c.id" class="m-comment">
					<img class="m-avatar" :src="avatar(c.actorId)" alt="">
					<div class="m-comment__body">
						<strong>{{ c.actorDisplayName }}</strong> <span class="m-small m-muted">{{ when(c) }}</span>
						<div>{{ c.message }}</div>
					</div>
				</div>
				<div class="m-inline" style="margin-top: 10px">
					<textarea v-model="newComment" rows="2" :placeholder="t('gestionprojets', 'Écrire un commentaire…')" />
					<button class="m-btn primary" :disabled="!newComment.trim()" @click="addComment">
						<SendIcon :size="18" />
					</button>
				</div>
			</div>

			<!-- Détails -->
			<div class="m-card">
				<dl class="m-kv">
					<template v-if="task.startDate">
						<dt>{{ t('gestionprojets', 'Début') }}</dt>
						<dd>{{ formatDate(task.startDate) }}</dd>
					</template>
					<template v-if="task.endDate || (task.type !== 'milestone' && task.type !== 'phase')">
						<dt>{{ t('gestionprojets', 'Échéance') }}</dt>
						<dd :class="{ 'm-overdue': overdue }">
							<input v-if="editable"
								type="date"
								class="m-date"
								:value="task.endDate"
								:min="task.startDate"
								@change="update({ endDate: $event.target.value || null })">
							<template v-else-if="task.endDate">
								{{ formatDate(task.endDate) }}
							</template>
							<span v-if="!task.endDate" class="m-muted m-small">{{ t('gestionprojets', 'à définir') }}</span>
						</dd>
					</template>
					<dt>{{ t('gestionprojets', 'Affectée à') }}</dt>
					<dd>
						{{ assigneeNames || t('gestionprojets', 'Personne') }}
						<button v-if="editable && !isMine" class="m-link" @click="assignMe">
							{{ t('gestionprojets', 'Me l\'affecter') }}
						</button>
					</dd>
					<template v-if="task.labels && task.labels.length">
						<dt>{{ t('gestionprojets', 'Étiquettes') }}</dt>
						<dd>
							<span v-for="l in task.labels"
								:key="l.id"
								class="m-chip"
								:style="{ background: l.color, color: '#fff', marginRight: '4px' }">{{ l.name }}</span>
						</dd>
					</template>
					<template v-if="equipment">
						<dt>{{ t('gestionprojets', 'Équipement') }}</dt>
						<dd>
							<a href="#" @click.prevent="$router.push('/equipment/' + equipment.id)">🔧 {{ equipment.name }}</a>
						</dd>
					</template>
				</dl>
				<div v-if="task.description" class="m-desc" style="margin-top: 12px">
					{{ plainDescription }}
				</div>
			</div>

			<!-- Checklist -->
			<div v-if="task.checklistItems && (task.checklistItems.length || editable)" class="m-card">
				<h3>☑ {{ t('gestionprojets', 'Checklist') }} <span v-if="task.checklistItems.length" class="m-muted">{{ checkDone }}/{{ task.checklistItems.length }}</span></h3>
				<ul class="m-checklist">
					<li v-for="c in task.checklistItems" :key="c.id" @click="editable && toggleItem(c)">
						<span class="m-check" :class="{ on: c.done }"><CheckIcon v-if="c.done" :size="18" /></span>
						<span :class="{ 'm-done': c.done }">{{ c.title }}</span>
					</li>
				</ul>
				<div v-if="editable" class="m-inline">
					<input v-model="newItem"
						type="text"
						:placeholder="t('gestionprojets', 'Nouvel élément')"
						@keyup.enter="addItem">
					<button class="m-btn" :disabled="!newItem.trim()" @click="addItem">
						+
					</button>
				</div>
			</div>

			<!-- Rapports d'intervention -->
			<div v-if="editable || reports.length" class="m-card">
				<h3>✍️ {{ t('gestionprojets', 'Rapports d\'intervention') }}</h3>
				<ul v-if="reports.length" class="m-reports">
					<li v-for="r in reports" :key="r.id">
						<a :href="r.pdfUrl || '#'" target="_blank" rel="noopener">📄 {{ r.number }}</a>
						<span class="m-small m-muted">
							{{ formatDate(new Date(r.signedAt * 1000).toISOString().slice(0, 10)) }} ·
							{{ r.clientAbsent ? t('gestionprojets', 'client absent') : t('gestionprojets', 'signé par {name}', { name: r.clientName }) }}
							<template v-if="r.sentTo"> · {{ t('gestionprojets', 'envoyé') }}</template>
						</span>
					</li>
				</ul>
				<button v-if="editable" class="m-btn primary wide" @click="$router.push('/task/' + id + '/report')">
					{{ t('gestionprojets', 'Rédiger le rapport et faire signer') }}
				</button>
			</div>

			<!-- Photos et fichiers -->
			<div class="m-card">
				<h3>📷 {{ t('gestionprojets', 'Photos et fichiers') }}</h3>
				<div class="m-photos">
					<label v-if="editable" class="m-photo-add">
						<span>{{ uploading ? t('gestionprojets', 'Envoi… {p} %', { p: uploadProgress }) : '＋ ' + t('gestionprojets', 'Photo') }}</span>
						<input type="file"
							accept="image/*,video/*,application/pdf"
							multiple
							:disabled="uploading || !state.online"
							@change="upload">
					</label>
					<a v-for="a in attachments"
						:key="a.id"
						:href="a.downloadUrl"
						target="_blank"
						rel="noopener">
						<img v-if="isImage(a)" :src="a.previewUrl" :alt="a.fileName" loading="lazy">
						<span v-else>📄<br>{{ a.fileName }}</span>
					</a>
				</div>
				<p v-if="editable && !state.online" class="m-small m-muted">
					{{ t('gestionprojets', 'L\'envoi de photos nécessite une connexion.') }}
				</p>
			</div>

			<a class="m-btn wide" :href="desktopLink">{{ t('gestionprojets', 'Ouvrir dans la version complète') }}</a>
		</template>
	</div>
</template>

<script>
import { showError, showSuccess, showInfo } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import SlaChip from '../../components/SlaChip.vue'
import SendIcon from 'vue-material-design-icons/Send.vue'
import { state, get, send, loadProjects, projectById, canEdit, loadTimer } from '../state.js'
import { TASK_STATUSES, statusOf, priorityOf } from '../../utils/constants.js'
import { formatDate, formatHours, isOverdue, relativeTime } from '../../utils/dates.js'
import { errorMessage } from '../../services/api.js'

export default {
	name: 'Task',
	components: { CheckIcon, SendIcon, SlaChip },
	props: {
		id: { type: Number, required: true },
	},
	data() {
		return {
			state,
			task: null,
			error: '',
			progress: 0,
			comments: [],
			attachments: [],
			entries: [],
			reports: [],
			equipment: null,
			newItem: '',
			newComment: '',
			hours: '',
			decisionComment: '',
			uploading: false,
			uploadProgress: 0,
			statuses: TASK_STATUSES.filter((s) => s.id !== 'cancelled'),
		}
	},
	computed: {
		project() {
			return this.task ? projectById(this.task.projectId) : null
		},
		projectName() {
			return this.project?.name || this.task?.projectName || ''
		},
		projectColor() {
			return this.project?.color || 'var(--color-primary-element)'
		},
		editable() {
			return this.task && this.task.type !== 'phase' && canEdit(this.task.projectId)
		},
		status() {
			return statusOf(this.task.status)
		},
		priority() {
			return priorityOf(this.task.priority)
		},
		overdue() {
			return isOverdue(this.task)
		},
		isMine() {
			return (this.task.assignees || []).some((a) => a.resource?.userId === state.config.uid)
		},
		assigneeNames() {
			return (this.task.assignees || []).map((a) => a.resource?.name).filter(Boolean).join(', ')
		},
		approverName() {
			const m = (this.project?.members || []).find((x) => x.principal === this.task.approver)
			return m?.displayName || this.task.approver
		},
		canDecide() {
			return this.task.approvalStatus === 'pending' && this.task.status === 'review'
				&& (this.task.approver === state.config.uid || (!this.task.approver && this.project?.role === 'manager'))
		},
		checkDone() {
			return this.task.checklistItems.filter((c) => c.done).length
		},
		spent() {
			return this.task.spentHours || 0
		},
		timerHere() {
			return state.timer?.taskId === this.id
		},
		validHours() {
			const h = Number(String(this.hours).replace(',', '.'))
			return h > 0 && h <= 24
		},
		plainDescription() {
			const div = document.createElement('div')
			div.innerHTML = (this.task.description || '').replace(/<br\s*\/?>/gi, '\n').replace(/<\/(p|li|h\d)>/gi, '\n')
			return div.textContent.trim()
		},
		desktopLink() {
			return generateUrl('/apps/gestionprojets/projects/{id}/tasks/{taskId}', { id: this.task.projectId, taskId: this.id })
		},
	},
	created() {
		this.load()
	},
	methods: {
		async load() {
			try {
				loadProjects()
				const task = await get('/tasks/' + this.id)
				this.task = task
				this.progress = task.progress || 0
				state.title = task.title
				this.loadSide()
			} catch (e) {
				this.error = errorMessage(e, this.t('gestionprojets', 'Tâche introuvable ou hors connexion'))
			}
		},
		async loadSide() {
			const t = this.task
			const [comments, attachments, equipment, reports] = await Promise.all([
				get('/tasks/' + t.id + '/comments').catch(() => []),
				get('/projects/' + t.projectId + '/attachments', { taskId: t.id }).catch(() => []),
				t.equipmentId ? get('/equipments/' + t.equipmentId).catch(() => null) : null,
				get('/tasks/' + t.id + '/reports').catch(() => []),
			])
			this.reports = reports
			this.comments = comments
			this.attachments = attachments
			this.equipment = equipment
		},
		async update(patch, label = '') {
			const before = { ...this.task }
			Object.assign(this.task, patch)
			if (patch.status === 'done') this.task.progress = this.progress = 100
			try {
				const res = await send('PUT', '/tasks/' + this.id, patch, label || this.task.title)
				if (!res.queued && res.data?.task) {
					this.task = { ...this.task, ...res.data.task, checklistItems: this.task.checklistItems }
					this.progress = this.task.progress
					if (res.data.task.approvalStatus === 'pending' && patch.status === 'done') {
						showInfo(this.t('gestionprojets', 'La tâche passe en revue : elle doit être validée.'))
					}
				}
			} catch (e) {
				this.task = before
				this.progress = before.progress
				showError(errorMessage(e))
			}
		},
		async assignMe() {
			const assignees = (this.task.assignees || []).map((a) => ({ resourceId: a.resourceId, allocation: a.allocation }))
			assignees.push({ userId: state.config.uid, allocation: 100 })
			try {
				const res = await send('PUT', '/tasks/' + this.id, { assignees }, this.task.title)
				if (res.queued) {
					this.task.assignees = [...(this.task.assignees || []), { resource: { userId: state.config.uid, name: state.config.displayName } }]
				} else {
					this.task = { ...this.task, ...res.data.task, checklistItems: this.task.checklistItems }
				}
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async decide(decision) {
			try {
				const res = await send('POST', '/tasks/' + this.id + '/approval', { decision, comment: this.decisionComment }, this.task.title)
				this.task.approvalStatus = decision === 'approve' ? 'approved' : 'rejected'
				this.task.status = decision === 'approve' ? 'done' : 'in_progress'
				if (!res.queued) {
					showSuccess(decision === 'approve' ? this.t('gestionprojets', 'Tâche validée') : this.t('gestionprojets', 'Tâche renvoyée'))
					this.load()
				}
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async toggleItem(c) {
			c.done = !c.done
			try {
				await send('PUT', '/checklist/' + c.id, { done: c.done }, c.title)
			} catch (e) {
				c.done = !c.done
				showError(errorMessage(e))
			}
		},
		async addItem() {
			const title = this.newItem.trim()
			if (!title) return
			this.newItem = ''
			try {
				const res = await send('POST', '/tasks/' + this.id + '/checklist', { title }, title)
				this.task.checklistItems.push(res.queued ? { id: 'q' + Date.now(), title, done: false } : res.data)
			} catch (e) {
				this.newItem = title
				showError(errorMessage(e))
			}
		},
		async addComment() {
			const message = this.newComment.trim()
			if (!message) return
			this.newComment = ''
			try {
				const res = await send('POST', '/tasks/' + this.id + '/comments', { message }, this.t('gestionprojets', 'Commentaire'))
				this.comments.push(res.queued
					? { id: 'q' + Date.now(), message, actorId: state.config.uid, actorDisplayName: state.config.displayName, creationDateTime: null }
					: res.data)
			} catch (e) {
				this.newComment = message
				showError(errorMessage(e))
			}
		},
		async addTime() {
			const hours = Number(String(this.hours).replace(',', '.'))
			try {
				const res = await send('POST', '/tasks/' + this.id + '/time-entries', { hours, date: new Date().toISOString().slice(0, 10) }, this.task.title)
				this.task.spentHours = Math.round(((this.task.spentHours || 0) + hours) * 100) / 100
				this.hours = ''
				if (!res.queued) showSuccess(this.t('gestionprojets', '{h} enregistrées sur la tâche', { h: formatHours(hours) }))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async startTimer() {
			try {
				await send('POST', '/tasks/' + this.id + '/timer', {})
				await loadTimer()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async stopTimer() {
			try {
				const res = await send('POST', '/timer/stop', {})
				if (res.data?.status === 'confirm') {
					const h = window.prompt(this.t('gestionprojets', 'Le chronomètre tourne depuis plus de 12 heures. Durée à enregistrer (h) :'), String(res.data.hours))
					if (h === null) return
					await send('POST', '/timer/stop', { hours: Number(String(h).replace(',', '.')) })
				}
				state.timer = null
				const task = await get('/tasks/' + this.id)
				this.task.spentHours = task.spentHours
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async upload(event) {
			const files = Array.from(event.target.files || [])
			event.target.value = ''
			if (!files.length) return
			const form = new FormData()
			for (const f of files) form.append('file[]', f)
			this.uploading = true
			this.uploadProgress = 0
			try {
				const { default: axios } = await import('@nextcloud/axios')
				await axios.post(generateUrl('/apps/gestionprojets/api/v1/projects/{p}/attachments/upload', { p: this.task.projectId }) + '?taskId=' + this.id, form, {
					headers: { 'Content-Type': 'multipart/form-data' },
					onUploadProgress: (e) => { this.uploadProgress = e.total ? Math.round(e.loaded * 100 / e.total) : 0 },
				})
				this.attachments = await get('/projects/' + this.task.projectId + '/attachments', { taskId: this.id })
				showSuccess(this.n('gestionprojets', '{n} fichier ajouté', '{n} fichiers ajoutés', files.length, { n: files.length }))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.uploading = false
			}
		},
		isImage(a) {
			return (a.mimetype || '').startsWith('image/') && a.previewUrl
		},
		avatar(uid) {
			return generateUrl('/avatar/{uid}/64', { uid })
		},
		when(c) {
			if (!c.creationDateTime) return this.t('gestionprojets', 'en attente d\'envoi')
			return relativeTime(c.creationDateTime)
		},
		formatDate,
		formatHours,
	},
}
</script>

<style scoped>
.m-task-title {
	margin: 6px 0;
	font-size: 21px;
	line-height: 1.25;
	overflow-wrap: anywhere;
}

.m-task-title.done {
	text-decoration: line-through;
	color: var(--color-text-maxcontrast);
}

.m-dot {
	display: inline-block;
	width: 9px;
	height: 9px;
	border-radius: 50%;
}

.m-wrap {
	flex-wrap: wrap;
}

.m-range {
	min-height: 32px !important;
	accent-color: var(--color-primary-element);
}

.m-date {
	min-height: 36px !important;
	padding: 2px 6px !important;
	width: auto !important;
}

.m-link {
	border: none;
	background: transparent;
	color: var(--color-primary-element);
	padding: 0 0 0 6px;
	min-height: 0;
	font-weight: 600;
}

.m-checklist {
	list-style: none;
	margin: 0 0 8px;
	padding: 0;
}

.m-checklist li {
	display: flex;
	align-items: center;
	gap: 10px;
	min-height: 44px;
	border-bottom: 1px solid var(--color-border);
}

.m-done {
	text-decoration: line-through;
	color: var(--color-text-maxcontrast);
}

.m-avatar {
	width: 32px;
	height: 32px;
	border-radius: 50%;
	flex: 0 0 32px;
}

.m-reports {
	list-style: none;
	margin: 0 0 10px;
	padding: 0;
}

.m-reports li {
	display: flex;
	flex-direction: column;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
}

.m-approval {
	border-color: #9b59b6;
}

.m-approval textarea {
	min-height: 60px;
}
</style>
