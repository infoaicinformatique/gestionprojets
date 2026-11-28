<template>
	<div class="gp-meeting">
		<div v-if="loading" class="gp-loading">
			<NcLoadingIcon :size="32" />
		</div>

		<!-- Préparation -->
		<template v-else-if="!review">
			<div class="gp-card gp-meeting__prepare">
				<h3>
					<AccountVoiceIcon :size="22" />
					{{ t('gestionprojets', 'Réunion d\'équipe') }}
				</h3>
				<p class="gp-muted">
					{{ t('gestionprojets', 'Revue guidée des tâches : terminées depuis la dernière réunion ({date}), en retard, bloquées, à venir et modifiées. Notez les points, décisions et actions ; le compte rendu est rédigé à la fin.', { date: formatDateTime(state.since) }) }}
				</p>
				<div class="gp-meeting__element" :class="{ 'gp-meeting__element--off': !elementReady }">
					<MatrixIcon :size="20" />
					<span v-if="elementReady">
						{{ t('gestionprojets', 'La réunion se tient aussi dans le salon Element du projet : l\'ordre du jour y est publié, chaque note, décision et action s\'ajoute au fil, et l\'équipe peut y répondre (« décision : … », « action : Titre @personne 05/12 »).') }}
						<a v-if="state.matrix.url" :href="state.matrix.url" target="_blank">{{ t('gestionprojets', 'Ouvrir le salon') }}</a>
					</span>
					<span v-else-if="state.matrix.configured">
						{{ t('gestionprojets', 'Ce projet n\'a pas encore de salon Element : créez-le (menu ⋯ du projet) pour que la réunion s\'y tienne aussi.') }}
					</span>
					<span v-else>
						{{ t('gestionprojets', 'Element / Matrix n\'est pas configuré : la réunion se tient uniquement dans Gestion de projets.') }}
					</span>
				</div>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Prochaine réunion (tâches à échéance jusqu\'à cette date)') }}</span>
						<input v-model="nextDate" type="date" :min="today">
					</label>
				</div>
				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Participants') }}</span>
					<div class="gp-meeting__people">
						<NcCheckboxRadioSwitch v-for="p in state.team"
							:key="p.id"
							:checked="attendees.includes(p.id)"
							@update:checked="toggleAttendee(p.id, $event)">
							{{ p.name }}
						</NcCheckboxRadioSwitch>
					</div>
				</div>
				<div class="gp-meeting__counts">
					<span v-for="s in sections" :key="s.id" class="gp-meeting__count" :style="{ '--c': s.color }">
						<strong>{{ (agenda[s.id] || []).length }}</strong> {{ s.label }}
					</span>
				</div>
				<div>
					<NcButton v-if="canEdit" type="primary" :disabled="busy" @click="start">
						<template #icon>
							<PlayIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Démarrer la réunion') }}
					</NcButton>
				</div>
			</div>

			<div v-if="state.history.length" class="gp-card gp-meeting__history">
				<h3>{{ t('gestionprojets', 'Réunions précédentes') }}</h3>
				<ul>
					<li v-for="h in state.history" :key="h.id">
						<strong>{{ formatDateTime(h.startedAt) }}</strong>
						<span class="gp-muted">— {{ h.startedBy }} · {{ n('gestionprojets', '{n} décision', '{n} décisions', h.decisions, { n: h.decisions }) }} · {{ n('gestionprojets', '{n} action', '{n} actions', h.actions, { n: h.actions }) }}</span>
						<a v-if="h.reportPath" :href="fileUrl(h.reportPath)" target="_blank">{{ t('gestionprojets', 'Compte rendu') }}</a>
					</li>
				</ul>
			</div>
		</template>

		<!-- Réunion en cours -->
		<template v-else>
			<div class="gp-meeting__bar">
				<span class="gp-meeting__live" />
				<strong>{{ t('gestionprojets', 'Réunion en cours') }}</strong>
				<span class="gp-muted">{{ t('gestionprojets', 'depuis {time} · animée par {name}', { time: formatTime(review.startedAt), name: review.startedByName }) }}</span>
				<span v-if="review.matrixThread" class="gp-meeting__badge">
					<MatrixIcon :size="16" />
					{{ t('gestionprojets', 'Fil Element actif') }}
				</span>
				<span class="spacer" />
				<NcButton v-if="review.matrixThread" :disabled="syncing" @click="sync(true)">
					<template #icon>
						<RefreshIcon :size="20" />
					</template>
					{{ t('gestionprojets', 'Reprendre les réponses Element') }}
				</NcButton>
				<a v-if="state.matrix.url" :href="state.matrix.url" target="_blank" class="button-vue gp-meeting__link">
					{{ t('gestionprojets', 'Ouvrir le salon') }}
				</a>
				<NcButton type="primary" :disabled="busy" @click="showEnd = true">
					<template #icon>
						<StopIcon :size="20" />
					</template>
					{{ t('gestionprojets', 'Terminer…') }}
				</NcButton>
				<NcActions>
					<NcActionButton :close-after-click="true" @click="cancel">
						<template #icon>
							<CloseIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Annuler la réunion') }}
					</NcActionButton>
				</NcActions>
			</div>

			<div class="gp-meeting__body">
				<div class="gp-meeting__agenda">
					<section v-for="s in sections" :key="s.id" class="gp-meeting__section">
						<h3 @click="toggleSection(s.id)">
							<ChevronRightIcon v-if="closed.includes(s.id)" :size="20" />
							<ChevronDownIcon v-else :size="20" />
							<span class="gp-meeting__dot" :style="{ background: s.color }" />
							{{ s.label }}
							<span class="gp-meeting__n">{{ sectionTasks(s.id).length }}</span>
						</h3>
						<template v-if="!closed.includes(s.id)">
							<p v-if="!sectionTasks(s.id).length" class="gp-muted gp-small">
								{{ t('gestionprojets', 'Rien à signaler.') }}
							</p>
							<div v-for="task in sectionTasks(s.id)" :key="task.id" class="gp-meeting__task">
								<div class="gp-meeting__task-head">
									<a href="#" class="gp-meeting__title" @click.prevent="open(task)">{{ task.title }}</a>
									<AssigneeAvatars :assignees="task.assignees" />
									<span class="gp-small" :class="{ 'gp-overdue': isOverdue(task) }">{{ formatDate(task.endDate) }}</span>
								</div>
								<div class="gp-meeting__task-edit">
									<select :value="task.status" :aria-label="t('gestionprojets', 'Statut')" @change="setStatus(task, $event.target.value)">
										<option v-for="st in statuses" :key="st.id" :value="st.id">
											{{ st.label }}
										</option>
									</select>
									<input type="range"
										min="0"
										max="100"
										step="10"
										:value="task.progress"
										:aria-label="t('gestionprojets', 'Avancement')"
										@change="setProgress(task, Number($event.target.value))">
									<span class="gp-small gp-meeting__pct">{{ task.progress }} %</span>
								</div>
								<textarea class="gp-meeting__note"
									rows="1"
									:value="noteOf(task.id)"
									:placeholder="t('gestionprojets', 'Note de séance (publiée dans le fil Element)…')"
									@change="saveNote(task, $event.target.value)" />
								<p v-if="review.notes[task.id]" class="gp-muted gp-small">
									📝 {{ review.notes[task.id].byName }}
								</p>
							</div>
						</template>
					</section>
				</div>

				<aside class="gp-meeting__side">
					<form class="gp-card gp-meeting__add" @submit.prevent="addItem">
						<div class="gp-meeting__types">
							<NcCheckboxRadioSwitch v-for="ty in itemTypes"
								:key="ty.id"
								:checked.sync="form.type"
								:value="ty.id"
								name="gp-review-type"
								type="radio">
								{{ ty.label }}
							</NcCheckboxRadioSwitch>
						</div>
						<textarea v-model="form.text" rows="2" :placeholder="placeholder" />
						<div v-if="form.type === 'action'" class="gp-form-row">
							<select v-model="form.assignee" :aria-label="t('gestionprojets', 'Responsable')">
								<option value="">
									{{ t('gestionprojets', 'Responsable…') }}
								</option>
								<option v-for="p in state.team" :key="p.id" :value="p.id">
									{{ p.name }}
								</option>
							</select>
							<input v-model="form.due" type="date" :aria-label="t('gestionprojets', 'Échéance')">
						</div>
						<NcButton type="primary" native-type="submit" :disabled="!form.text.trim() || busy">
							{{ t('gestionprojets', 'Ajouter') }}
						</NcButton>
					</form>

					<div v-for="ty in itemTypes" :key="ty.id" class="gp-meeting__items">
						<h4>{{ ty.plural }} <span class="gp-meeting__n">{{ itemsOf(ty.id).length }}</span></h4>
						<p v-if="!itemsOf(ty.id).length" class="gp-muted gp-small">
							{{ ty.empty }}
						</p>
						<ul>
							<li v-for="item in itemsOf(ty.id)" :key="item.index">
								<div>
									<span>{{ item.text }}</span>
									<span v-if="item.type === 'action' && (item.assignees || []).length" class="gp-muted"> — {{ item.assignees.join(', ') }}</span>
									<span v-if="item.due" class="gp-muted"> — {{ formatDate(item.due) }}</span>
									<router-link v-if="item.taskId" :to="{ name: 'task', params: { id: review.projectId, taskId: item.taskId } }">
										#{{ item.taskId }}
									</router-link>
								</div>
								<div class="gp-muted gp-small">
									<span v-if="item.source === 'element'" class="gp-meeting__src">Element</span>
									{{ item.byName }}
								</div>
								<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Retirer')" @click="removeItem(item.index)">
									<template #icon>
										<CloseIcon :size="16" />
									</template>
								</NcButton>
							</li>
						</ul>
					</div>
				</aside>
			</div>

			<NcDialog v-if="showEnd" :name="t('gestionprojets', 'Terminer la réunion')" @closing="showEnd = false">
				<div class="gp-modal">
					<p>{{ t('gestionprojets', 'Le compte rendu (points, notes, décisions, actions et remarques du fil Element) est enregistré dans le dossier « Comptes rendus » du projet et publié dans le salon Element.') }}</p>
					<NcCheckboxRadioSwitch :checked.sync="sendEmail">
						{{ t('gestionprojets', 'Envoyer aussi le compte rendu par e-mail aux participants') }}
					</NcCheckboxRadioSwitch>
					<div class="gp-modal__actions">
						<NcButton @click="showEnd = false">
							{{ t('gestionprojets', 'Continuer la réunion') }}
						</NcButton>
						<NcButton type="primary" :disabled="busy" @click="end">
							{{ t('gestionprojets', 'Terminer et rédiger le compte rendu') }}
						</NcButton>
					</div>
				</div>
			</NcDialog>
		</template>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, NcDialog, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess, showInfo } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import AccountVoiceIcon from 'vue-material-design-icons/AccountVoice.vue'
import MatrixIcon from 'vue-material-design-icons/Matrix.vue'
import PlayIcon from 'vue-material-design-icons/Play.vue'
import StopIcon from 'vue-material-design-icons/Stop.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import AssigneeAvatars from '../AssigneeAvatars.vue'
import { TASK_STATUSES } from '../../utils/constants.js'
import { store, getters, actions } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { formatDate, formatDateTime, isOverdue, todayISO } from '../../utils/dates.js'

export default {
	name: 'MeetingView',
	components: {
		NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, NcDialog, NcLoadingIcon, AssigneeAvatars,
		AccountVoiceIcon, MatrixIcon, PlayIcon, StopIcon, RefreshIcon, CloseIcon, ChevronRightIcon, ChevronDownIcon,
	},
	data() {
		return {
			store,
			loading: true,
			busy: false,
			syncing: false,
			state: null,
			review: null,
			agenda: {},
			nextDate: '',
			attendees: [],
			closed: [],
			showEnd: false,
			sendEmail: true,
			today: todayISO(),
			statuses: TASK_STATUSES,
			form: { type: 'decision', text: '', assignee: '', due: '' },
			timer: null,
			sections: [
				{ id: 'done', label: this.t('gestionprojets', 'Terminées depuis la dernière réunion'), color: '#46ba61' },
				{ id: 'overdue', label: this.t('gestionprojets', 'En retard'), color: '#c9302c' },
				{ id: 'blocked', label: this.t('gestionprojets', 'Bloquées'), color: '#e9322d' },
				{ id: 'upcoming', label: this.t('gestionprojets', 'À venir d\'ici la prochaine réunion'), color: '#c08a00' },
				{ id: 'changed', label: this.t('gestionprojets', 'Autres tâches modifiées'), color: '#0082c9' },
			],
			itemTypes: [
				{ id: 'decision', label: this.t('gestionprojets', 'Décision'), plural: this.t('gestionprojets', 'Décisions'), empty: this.t('gestionprojets', 'Aucune décision pour le moment.') },
				{ id: 'action', label: this.t('gestionprojets', 'Action'), plural: this.t('gestionprojets', 'Actions'), empty: this.t('gestionprojets', 'Chaque action crée une tâche du projet.') },
				{ id: 'remark', label: this.t('gestionprojets', 'Remarque'), plural: this.t('gestionprojets', 'Remarques'), empty: this.t('gestionprojets', 'Les messages du fil Element arrivent ici.') },
			],
		}
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		elementReady() {
			return this.state?.matrix.configured && this.state?.matrix.room
		},
		placeholder() {
			return {
				decision: this.t('gestionprojets', 'Décision prise…'),
				action: this.t('gestionprojets', 'Action à mener (devient une tâche)…'),
				remark: this.t('gestionprojets', 'Remarque…'),
			}[this.form.type]
		},
	},
	created() {
		this.load()
	},
	beforeDestroy() {
		clearInterval(this.timer)
	},
	methods: {
		formatDate,
		formatDateTime,
		isOverdue,
		formatTime(ts) {
			return new Date(ts * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
		},
		async load() {
			try {
				this.state = await api.reviewState(store.project.id)
				this.review = this.state.review
				this.agenda = this.state.agenda
				this.nextDate = this.state.nextDate
				this.attendees = this.review ? this.review.attendees : this.state.team.map((p) => p.id)
				this.autoSync()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		autoSync() {
			clearInterval(this.timer)
			if (this.review?.matrixThread) {
				this.timer = setInterval(() => this.sync(false), 20000)
			}
		},
		toggleAttendee(id, on) {
			this.attendees = on ? [...this.attendees, id] : this.attendees.filter((x) => x !== id)
		},
		toggleSection(id) {
			this.closed = this.closed.includes(id) ? this.closed.filter((x) => x !== id) : [...this.closed, id]
		},
		sectionTasks(id) {
			return (this.agenda[id] || []).map((tid) => getters.taskById(tid)).filter(Boolean)
		},
		noteOf(taskId) {
			return this.review.notes[taskId]?.text || ''
		},
		itemsOf(type) {
			return this.review.items.map((it, index) => ({ ...it, index })).filter((it) => it.type === type)
		},
		open(task) {
			actions.openTask(task.id)
		},
		fileUrl(path) {
			const dir = path.split('/').slice(0, -1).join('/') || '/'
			return generateUrl('/apps/files/?dir={dir}', { dir })
		},
		async start() {
			this.busy = true
			try {
				this.review = await api.startReview(store.project.id, { nextDate: this.nextDate, attendees: this.attendees })
				await this.load()
				showSuccess(this.review.matrixThread
					? this.t('gestionprojets', 'Réunion démarrée : l\'ordre du jour est publié dans le salon Element')
					: this.t('gestionprojets', 'Réunion démarrée'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async setStatus(task, status) {
			await actions.updateTask(task.id, { status }).catch(() => {})
		},
		async setProgress(task, progress) {
			await actions.updateTask(task.id, { progress }).catch(() => {})
		},
		async saveNote(task, text) {
			try {
				this.review = await api.reviewNote(this.review.id, task.id, text)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async addItem() {
			this.busy = true
			try {
				const data = { type: this.form.type, text: this.form.text.trim() }
				if (this.form.type === 'action') {
					data.assignee = this.form.assignee || null
					data.due = this.form.due || null
				}
				this.review = await api.reviewAddItem(this.review.id, data)
				if (this.form.type === 'action') await actions.loadTasks(store.project.id)
				this.form = { ...this.form, text: '', assignee: '', due: '' }
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async removeItem(index) {
			try {
				this.review = await api.reviewRemoveItem(this.review.id, index)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async sync(manual) {
			if (this.syncing || !this.review) return
			this.syncing = true
			try {
				const { review, added } = await api.reviewSync(this.review.id)
				this.review = review
				if (added) {
					await actions.loadTasks(store.project.id)
					showInfo(this.n('gestionprojets', '{n} réponse reprise du fil Element', '{n} réponses reprises du fil Element', added, { n: added }))
				} else if (manual) {
					showInfo(this.t('gestionprojets', 'Aucune nouvelle réponse dans le fil Element'))
				}
			} catch (e) {
				if (manual) showError(errorMessage(e))
			} finally {
				this.syncing = false
			}
		},
		async end() {
			this.busy = true
			try {
				const result = await api.endReview(this.review.id, this.sendEmail)
				this.showEnd = false
				clearInterval(this.timer)
				await actions.loadTasks(store.project.id)
				showSuccess(result.reportPath
					? this.t('gestionprojets', 'Réunion terminée : compte rendu enregistré dans {path}', { path: result.reportPath })
					: this.t('gestionprojets', 'Réunion terminée'))
				this.review = null
				this.loading = true
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async cancel() {
			if (!window.confirm(this.t('gestionprojets', 'Annuler la réunion ? Les notes et décisions saisies seront perdues (les tâches créées sont conservées).'))) return
			try {
				await api.cancelReview(this.review.id)
				this.review = null
				clearInterval(this.timer)
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-meeting {
	display: flex;
	flex-direction: column;
	gap: 16px;
	min-height: 0;

	h3 {
		display: flex;
		align-items: center;
		gap: 8px;
		margin: 0 0 8px;
	}

	&__prepare, &__history {
		max-width: 900px;
		display: flex;
		flex-direction: column;
		gap: 12px;
	}

	&__history ul {
		margin: 0;
		padding: 0;
		list-style: none;

		li {
			display: flex;
			gap: 8px;
			flex-wrap: wrap;
			padding: 4px 0;
		}
	}

	&__element {
		display: flex;
		gap: 8px;
		align-items: flex-start;
		padding: 10px 12px;
		border-radius: var(--border-radius-large);
		background: #e8f5ee;
		color: #1d5c37;

		&--off {
			background: var(--color-background-dark);
			color: var(--color-text-maxcontrast);
		}
	}

	&__people {
		display: flex;
		flex-wrap: wrap;
		gap: 0 16px;
	}

	&__counts {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}

	&__count {
		border-left: 4px solid var(--c);
		padding: 4px 10px;
		background: var(--color-background-hover);
		border-radius: var(--border-radius);
	}

	&__bar {
		display: flex;
		align-items: center;
		flex-wrap: wrap;
		gap: 10px;
		padding: 8px 12px;
		border-radius: var(--border-radius-large);
		background: var(--color-primary-element-light);

		.spacer {
			flex: 1 1 auto;
		}
	}

	&__live {
		width: 10px;
		height: 10px;
		border-radius: 50%;
		background: #c9302c;
		animation: gp-pulse 1.6s ease-in-out infinite;
	}

	&__badge {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		font-size: 12px;
		padding: 2px 8px;
		border-radius: 10px;
		background: #e8f5ee;
		color: #1d5c37;
	}

	&__link {
		padding: 6px 12px;
	}

	&__body {
		display: grid;
		grid-template-columns: minmax(0, 1fr) minmax(280px, 380px);
		gap: 16px;
		align-items: start;

		@media (max-width: 1100px) {
			grid-template-columns: minmax(0, 1fr);
		}
	}

	&__section h3 {
		cursor: pointer;
		font-size: 16px;
	}

	&__dot {
		width: 10px;
		height: 10px;
		border-radius: 50%;
	}

	&__n {
		font-size: 12px;
		font-weight: normal;
		padding: 0 8px;
		border-radius: 10px;
		background: var(--color-background-dark);
	}

	&__task {
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		padding: 8px 12px;
		margin-bottom: 8px;
		display: flex;
		flex-direction: column;
		gap: 6px;
	}

	&__task-head, &__task-edit {
		display: flex;
		align-items: center;
		gap: 10px;
		flex-wrap: wrap;
	}

	&__title {
		font-weight: bold;
		flex: 1 1 auto;
	}

	&__task-edit {
		select {
			margin: 0;
			min-width: 140px;
		}

		input[type=range] {
			flex: 0 1 200px;
		}
	}

	&__pct {
		min-width: 40px;
	}

	&__note {
		width: 100%;
		margin: 0;
		min-height: 34px;
		resize: vertical;
	}

	&__side {
		display: flex;
		flex-direction: column;
		gap: 12px;
		position: sticky;
		top: 0;
	}

	&__add {
		display: flex;
		flex-direction: column;
		gap: 8px;

		textarea {
			width: 100%;
			margin: 0;
		}

		select, input {
			margin: 0;
		}
	}

	&__types {
		display: flex;
		gap: 12px;
		flex-wrap: wrap;
	}

	&__items {
		h4 {
			margin: 0 0 4px;
			display: flex;
			align-items: center;
			gap: 6px;
		}

		ul {
			margin: 0;
			padding: 0;
			list-style: none;
		}

		li {
			display: grid;
			grid-template-columns: 1fr auto;
			grid-template-rows: auto auto;
			column-gap: 4px;
			padding: 6px 0;
			border-bottom: 1px solid var(--color-border);

			> :last-child {
				grid-row: 1 / span 2;
				grid-column: 2;
			}
		}
	}

	&__src {
		font-size: 11px;
		padding: 0 6px;
		border-radius: 8px;
		background: #e8f5ee;
		color: #1d5c37;
	}
}

@keyframes gp-pulse {
	50% { opacity: .3; }
}
</style>
