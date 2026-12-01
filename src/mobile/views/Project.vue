<template>
	<div class="m-page">
		<div v-if="!project" class="m-empty">
			{{ error || '…' }}
		</div>
		<template v-else>
			<div class="m-card">
				<div class="m-proj-head">
					<span class="m-proj-head__dot" :style="{ background: project.color || 'var(--color-primary-element)' }" />
					<div class="m-row__main">
						<strong>{{ project.name }}</strong>
						<span v-if="project.code" class="m-small m-muted"> · {{ project.code }}</span>
						<div class="m-small m-muted">
							{{ dates }}
						</div>
					</div>
					<span class="m-small"><strong>{{ progress }} %</strong></span>
				</div>
				<span class="m-progress"><span :style="{ width: progress + '%', background: project.color || 'var(--color-primary-element)' }" /></span>

				<div class="m-weather" @click="weatherOpen = canWeather && !weatherOpen">
					<span class="m-weather__icon">{{ currentWeather ? currentWeather.icon : '❔' }}</span>
					<div class="m-row__main">
						<strong>{{ currentWeather ? currentWeather.label : t('gestionprojets', 'Météo de la semaine non renseignée') }}</strong>
						<div v-if="weather && weather.current && weather.current.comment" class="m-small m-muted">
							{{ weather.current.comment }}
						</div>
					</div>
					<span v-if="canWeather" class="m-small" style="color: var(--color-primary-element)">{{ t('gestionprojets', 'Modifier') }}</span>
				</div>
				<div v-if="weatherOpen" class="m-weather-edit">
					<div class="m-segment">
						<button v-for="w in weathers"
							:key="w.id"
							:class="{ on: newWeather === w.id }"
							@click="newWeather = w.id">
							{{ w.icon }} {{ w.label }}
						</button>
					</div>
					<textarea v-model="weatherComment" :placeholder="t('gestionprojets', 'Commentaire (facultatif)')" />
					<button class="m-btn primary wide" :disabled="!newWeather" @click="saveWeather">
						{{ t('gestionprojets', 'Enregistrer la météo') }}
					</button>
				</div>
			</div>

			<div class="m-segment">
				<button :class="{ on: tab === 'tasks' }" @click="tab = 'tasks'">
					{{ t('gestionprojets', 'Tâches') }}
				</button>
				<button v-if="!(project.hiddenModules || []).includes('equipment')" :class="{ on: tab === 'equipments' }" @click="openEquipments">
					{{ t('gestionprojets', 'Équipements') }}
				</button>
				<button v-if="!(project.hiddenModules || []).includes('activity')" :class="{ on: tab === 'activity' }" @click="openActivity">
					{{ t('gestionprojets', 'Activité') }}
				</button>
			</div>

			<template v-if="tab === 'tasks'">
				<div class="m-segment m-filter">
					<button v-for="f in filters"
						:key="f.id"
						:class="{ on: filter === f.id }"
						@click="filter = f.id">
						{{ f.label }} ({{ count(f.id) }})
					</button>
				</div>
				<div v-if="!visibleTasks.length" class="m-empty">
					{{ t('gestionprojets', 'Aucune tâche') }}
				</div>
				<ul v-else class="m-list">
					<TaskRow v-for="tk in visibleTasks"
						:key="tk.id"
						:task="tk"
						:show-project="false"
						@error="onError" />
				</ul>
			</template>

			<template v-else-if="tab === 'equipments'">
				<div v-if="equipments === null" class="m-empty">
					…
				</div>
				<div v-else-if="!equipments.length" class="m-empty">
					{{ t('gestionprojets', 'Aucun équipement') }}
				</div>
				<ul v-else class="m-list">
					<li v-for="e in equipments" :key="e.id" class="m-row" @click="$router.push('/equipment/' + e.id)">
						<div class="m-row__main">
							<span class="m-row__title">{{ e.name }}</span>
							<span class="m-row__sub">{{ [e.code, e.location].filter(Boolean).join(' · ') }}</span>
							<span v-if="e.nextMaintenance" class="m-row__sub" :class="{ 'm-overdue': e.maintenanceOverdue }">
								🔧 {{ e.nextMaintenance.title }} · {{ formatShort(e.nextMaintenance.date) }}
							</span>
						</div>
						<span v-if="e.openInterventions" class="m-chip warn">{{ e.openInterventions }}</span>
					</li>
				</ul>
			</template>

			<template v-else>
				<div v-if="events === null" class="m-empty">
					…
				</div>
				<div v-else-if="!events.length" class="m-empty">
					{{ t('gestionprojets', 'Aucune activité') }}
				</div>
				<ul v-else class="m-list">
					<li v-for="e in events"
						:key="e.id"
						class="m-row"
						@click="e.taskId && $router.push('/task/' + e.taskId)">
						<span class="m-event__icon">{{ icons[e.action] || '•' }}</span>
						<div class="m-row__main">
							<span class="m-event__text"><strong>{{ e.userDisplayName }}</strong> {{ eventText(e) }}</span>
							<span class="m-row__sub">{{ relativeTime(e.createdAt) }}</span>
						</div>
					</li>
				</ul>
			</template>

			<button v-if="editable"
				class="m-fab"
				:aria-label="t('gestionprojets', 'Nouvelle tâche')"
				@click="$router.push({ path: '/new', query: { project: String(id) } })">
				<PlusIcon :size="30" />
			</button>
		</template>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import TaskRow from '../TaskRow.vue'
import { state, get, send, loadProjects, canEdit } from '../state.js'
import { WEATHERS, weatherOf } from '../../utils/weather.js'
import { formatShort, formatDate, relativeTime } from '../../utils/dates.js'
import { eventText, EVENT_ICONS } from '../../components/eventText.js'
import { errorMessage } from '../../services/api.js'

export default {
	name: 'Project',
	components: { TaskRow, PlusIcon },
	props: {
		id: { type: Number, required: true },
	},
	data() {
		return {
			project: null,
			tasks: [],
			weather: null,
			equipments: null,
			events: null,
			error: '',
			tab: 'tasks',
			filter: 'open',
			weatherOpen: false,
			newWeather: null,
			weatherComment: '',
			weathers: WEATHERS,
			icons: EVENT_ICONS,
		}
	},
	computed: {
		progress() {
			return this.project?.stats?.progress ?? state.projects.find((p) => p.id === this.id)?.progress ?? 0
		},
		dates() {
			const p = this.project
			if (!p.startDate && !p.endDate) return ''
			return [p.startDate && formatDate(p.startDate), p.endDate && formatDate(p.endDate)].filter(Boolean).join(' → ')
		},
		editable() {
			return canEdit(this.id)
		},
		canWeather() {
			return !!this.weather?.canEdit
		},
		currentWeather() {
			return this.weather?.current ? weatherOf(this.weather.current.weather) : null
		},
		workTasks() {
			return this.tasks.filter((t) => t.type !== 'phase')
		},
		filters() {
			return [
				{ id: 'open', label: this.t('gestionprojets', 'À faire') },
				{ id: 'mine', label: this.t('gestionprojets', 'Les miennes') },
				{ id: 'late', label: this.t('gestionprojets', 'En retard') },
				{ id: 'done', label: this.t('gestionprojets', 'Terminées') },
			]
		},
		visibleTasks() {
			return this.filtered(this.filter)
		},
	},
	created() {
		this.load()
	},
	methods: {
		async load() {
			try {
				await loadProjects()
				const [project, tasks, weather] = await Promise.all([
					get('/projects/' + this.id),
					get('/projects/' + this.id + '/tasks'),
					get('/projects/' + this.id + '/weather').catch(() => null),
				])
				const listed = state.projects.find((p) => p.id === this.id)
				this.project = { ...project, stats: listed?.stats }
				state.title = project.name
				this.tasks = tasks.tasks || []
				this.weather = weather
				this.newWeather = weather?.current?.weather || null
				this.weatherComment = weather?.current?.comment || ''
			} catch (e) {
				this.error = errorMessage(e, this.t('gestionprojets', 'Projet introuvable ou hors connexion'))
			}
		},
		isMine(t) {
			return (t.assignees || []).some((a) => a.resource?.userId === state.config.uid)
		},
		filtered(id) {
			const today = new Date().toISOString().slice(0, 10)
			const open = (t) => t.status !== 'done' && t.status !== 'cancelled'
			const list = this.workTasks.filter((t) => {
				if (id === 'open') return open(t)
				if (id === 'mine') return open(t) && this.isMine(t)
				if (id === 'late') return open(t) && t.endDate && t.endDate < today
				return t.status === 'done'
			})
			return list.sort((a, b) => (a.endDate || '9999').localeCompare(b.endDate || '9999'))
		},
		count(id) {
			return this.filtered(id).length
		},
		async openEquipments() {
			this.tab = 'equipments'
			if (this.equipments === null) {
				try {
					this.equipments = await get('/projects/' + this.id + '/equipments')
				} catch (e) {
					this.equipments = []
				}
			}
		},
		async openActivity() {
			this.tab = 'activity'
			if (this.events === null) {
				try {
					this.events = await get('/projects/' + this.id + '/events', { limit: 40 })
				} catch (e) {
					this.events = []
				}
			}
		},
		async saveWeather() {
			try {
				const res = await send('PUT', '/projects/' + this.id + '/weather', { weather: this.newWeather, comment: this.weatherComment }, this.t('gestionprojets', 'Météo du projet'))
				if (res.queued) {
					this.weather = { ...this.weather, current: { weather: this.newWeather, comment: this.weatherComment } }
				} else {
					this.weather = res.data
					showSuccess(this.t('gestionprojets', 'Météo enregistrée'))
				}
				this.weatherOpen = false
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		onError(e) {
			showError(errorMessage(e))
		},
		eventText,
		formatShort,
		relativeTime,
	},
}
</script>

<style scoped>
.m-proj-head {
	display: flex;
	align-items: center;
	gap: 10px;
}

.m-proj-head__dot {
	width: 14px;
	height: 14px;
	border-radius: 50%;
	flex: 0 0 14px;
}

.m-weather {
	display: flex;
	align-items: center;
	gap: 12px;
	margin-top: 14px;
	cursor: pointer;
}

.m-weather__icon {
	font-size: 30px;
}

.m-weather-edit {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin-top: 10px;
}

.m-weather-edit .m-segment {
	flex-wrap: wrap;
}

.m-filter {
	margin: 10px 0;
}

.m-event__icon {
	font-size: 18px;
	width: 24px;
	text-align: center;
}

.m-event__text {
	display: block;
	font-size: 14px;
	overflow-wrap: anywhere;
}
</style>
