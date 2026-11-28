<template>
	<div class="gp-overview">
		<div v-if="!stats" class="gp-center">
			<NcLoadingIcon :size="32" />
		</div>
		<template v-else>
			<div class="gp-kpis">
				<div class="gp-kpi" :class="healthClass">
					<div class="gp-kpi__value">
						{{ healthLabel }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Santé du projet') }}
					</div>
				</div>
				<div class="gp-kpi">
					<div class="gp-kpi__value">
						{{ stats.tasks.progress }} %
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Avancement réel') }}
						<template v-if="stats.plannedProgress !== null">
							· {{ t('gestionprojets', 'prévu : {p} %', { p: stats.plannedProgress }) }}
						</template>
					</div>
					<ProgressBar :value="stats.tasks.progress" :show-label="false" :color="project.color" />
				</div>
				<div class="gp-kpi">
					<div class="gp-kpi__value">
						{{ stats.tasks.done }} / {{ stats.tasks.total }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Tâches terminées') }}
					</div>
				</div>
				<div class="gp-kpi" :class="{ 'gp-kpi--error': stats.tasks.overdue > 0 }">
					<div class="gp-kpi__value">
						{{ stats.tasks.overdue }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Tâches en retard') }}
					</div>
				</div>
				<div class="gp-kpi" :class="{ 'gp-kpi--warning': stats.tasks.blocked > 0 }">
					<div class="gp-kpi__value">
						{{ stats.tasks.blocked }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Tâches bloquées') }}
					</div>
				</div>
				<div class="gp-kpi" :class="{ 'gp-kpi--warning': stats.estimatedHours && stats.spentHours > stats.estimatedHours }">
					<div class="gp-kpi__value">
						{{ formatHours(stats.spentHours) }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Temps passé / {e} estimé', { e: formatHours(stats.estimatedHours) }) }}
					</div>
				</div>
				<div v-if="stats.budget" class="gp-kpi" :class="{ 'gp-kpi--error': stats.cost > stats.budget }">
					<div class="gp-kpi__value">
						{{ formatMoney(stats.cost, stats.currency) }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Coût / budget {b}', { b: formatMoney(stats.budget, stats.currency) }) }}
					</div>
					<div v-if="stats.expenses" class="gp-kpi__label" :title="t('gestionprojets', 'Temps : {l} · Dépenses : {e}', { l: formatMoney(stats.laborCost, stats.currency), e: formatMoney(stats.expenses, stats.currency) })">
						{{ t('gestionprojets', 'dont dépenses {e}', { e: formatMoney(stats.expenses, stats.currency) }) }}
					</div>
					<ProgressBar :value="Math.round(stats.cost / stats.budget * 100)" :show-label="false" :color="stats.cost > stats.budget ? '#e9322d' : '#46ba61'" />
				</div>
				<div v-if="!stats.budget && stats.expenses !== null" class="gp-kpi">
					<div class="gp-kpi__value">
						{{ formatMoney(stats.cost, stats.currency) }}
					</div>
					<div class="gp-kpi__label">
						{{ t('gestionprojets', 'Coût (dont dépenses {e})', { e: formatMoney(stats.expenses, stats.currency) }) }}
					</div>
				</div>
			</div>

			<div class="gp-overview__grid">
				<WeatherCard :project-id="project.id" />
				<BaselineCard :project-id="project.id" />
				<RiskCard :project-id="project.id" />
				<ExpensesCard v-if="project.cospendUrl && store.config.cospendEnabled" :project="project" @changed="load" />
				<MeetingsCard v-if="store.config.meetingsEnabled" :project="project" />
				<RequestsCard v-if="project.formId && store.config.formsEnabled" :project-id="project.id" :form-url="project.formUrl || null" />
				<PollsCard v-if="store.config.pollsEnabled" :project="project" />
				<NewsCard v-if="store.config.newsEnabled" :project="project" />
				<PlacesCard v-if="project.mapUrl && store.config.mapsEnabled" :project="project" />
				<section class="gp-card">
					<h3>{{ t('gestionprojets', 'Répartition par statut') }}</h3>
					<div class="gp-stack">
						<div v-for="s in statusSegments"
							:key="s.id"
							class="gp-stack__seg"
							:style="{ flex: s.count, background: s.color }"
							:title="s.label + ' : ' + s.count" />
					</div>
					<ul class="gp-legend">
						<li v-for="s in statusSegments" :key="s.id">
							<span class="gp-legend__dot" :style="{ background: s.color }" />
							{{ s.label }} <strong>{{ s.count }}</strong>
						</li>
					</ul>
				</section>

				<section class="gp-card">
					<h3>{{ t('gestionprojets', 'Échéances des 14 prochains jours') }}</h3>
					<p v-if="!stats.upcoming.length" class="gp-muted">
						{{ t('gestionprojets', 'Aucune échéance proche 🎉') }}
					</p>
					<ul class="gp-list">
						<li v-for="task in stats.upcoming" :key="task.id" @click="open(task.id)">
							<span class="gp-list__title">{{ task.type === 'milestone' ? '◆ ' : '' }}{{ task.title }}</span>
							<span :class="{ 'gp-overdue': task.endDate < today }">{{ formatDate(task.endDate) }}</span>
						</li>
					</ul>
				</section>

				<section class="gp-card">
					<h3>{{ t('gestionprojets', 'Jalons') }}</h3>
					<p v-if="!milestones.length" class="gp-muted">
						{{ t('gestionprojets', 'Aucun jalon défini') }}
					</p>
					<ul class="gp-list">
						<li v-for="m in milestones" :key="m.id" @click="open(m.id)">
							<span class="gp-list__title">
								<span :style="{ color: m.status === 'done' ? '#46ba61' : (m.endDate < today ? '#e9322d' : 'inherit') }">◆</span>
								{{ m.title }}
							</span>
							<span>{{ formatDate(m.endDate) }}</span>
						</li>
					</ul>
				</section>

				<section class="gp-card">
					<h3>{{ t('gestionprojets', 'Temps passé par personne') }}</h3>
					<p v-if="!stats.timeByUser.length" class="gp-muted">
						{{ t('gestionprojets', 'Aucune saisie de temps') }}
					</p>
					<div v-for="u in stats.timeByUser" :key="u.userId" class="gp-bar-row">
						<NcAvatar :user="u.userId" :size="24" :show-user-status="false" />
						<span class="gp-bar-row__name">{{ u.displayName }}</span>
						<div class="gp-bar-row__bar">
							<div :style="{ width: (u.hours / maxHours * 100) + '%', background: project.color }" />
						</div>
						<span class="gp-bar-row__val">{{ formatHours(u.hours) }}</span>
					</div>
				</section>

				<section v-if="project.description" class="gp-card gp-overview__desc">
					<h3>{{ t('gestionprojets', 'Description') }}</h3>
					<NcRichText :text="project.description" :use-markdown="true" />
				</section>

				<section class="gp-card">
					<h3>{{ t('gestionprojets', 'Activité récente') }}</h3>
					<ActivityList :events="events" :compact="true" />
					<router-link :to="{ name: 'project', params: { id: project.id, view: 'activity' } }">
						{{ t('gestionprojets', 'Voir tout l\'historique →') }}
					</router-link>
				</section>
			</div>
		</template>
	</div>
</template>

<script>
import { NcAvatar, NcLoadingIcon, NcRichText } from '@nextcloud/vue'
import ProgressBar from '../ProgressBar.vue'
import ActivityList from '../ActivityList.vue'
import ExpensesCard from './ExpensesCard.vue'
import PollsCard from './PollsCard.vue'
import MeetingsCard from './MeetingsCard.vue'
import RequestsCard from './RequestsCard.vue'
import BaselineCard from './BaselineCard.vue'
import WeatherCard from './WeatherCard.vue'
import RiskCard from './RiskCard.vue'
import PlacesCard from './PlacesCard.vue'
import NewsCard from './NewsCard.vue'
import { api } from '../../services/api.js'
import { store, actions } from '../../store/index.js'
import { TASK_STATUSES } from '../../utils/constants.js'
import { formatDate, formatHours, formatMoney, todayISO } from '../../utils/dates.js'

export default {
	name: 'ProjectOverview',
	components: { NcAvatar, NcLoadingIcon, NcRichText, ProgressBar, ActivityList, ExpensesCard, MeetingsCard, RequestsCard, BaselineCard, WeatherCard, RiskCard, PollsCard, PlacesCard, NewsCard },
	data() {
		return { store, stats: null, events: [], today: todayISO() }
	},
	computed: {
		project() {
			return store.project
		},
		statusSegments() {
			return TASK_STATUSES.map((s) => ({ ...s, count: this.stats.byStatus[s.id] || 0 })).filter((s) => s.count > 0)
		},
		milestones() {
			return store.tasks.filter((t) => t.type === 'milestone').sort((a, b) => (a.endDate || '').localeCompare(b.endDate || ''))
		},
		maxHours() {
			return Math.max(1, ...this.stats.timeByUser.map((u) => u.hours))
		},
		healthLabel() {
			return { good: '✅ ' + this.t('gestionprojets', 'Bonne'), warning: '⚠️ ' + this.t('gestionprojets', 'À surveiller'), critical: '🔴 ' + this.t('gestionprojets', 'Critique') }[this.stats.health]
		},
		healthClass() {
			return { good: 'gp-kpi--success', warning: 'gp-kpi--warning', critical: 'gp-kpi--error' }[this.stats.health]
		},
	},
	watch: {
		'store.revision'() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		formatHours,
		formatMoney,
		async load() {
			const id = store.project.id
			const [stats, events] = await Promise.all([api.projectStats(id), api.projectEvents(id, { limit: 8 })])
			this.stats = stats
			this.events = events
		},
		open(id) {
			actions.openTask(id)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-overview__grid {
	display: grid;
	gap: 16px;
	grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
}

.gp-center {
	display: flex;
	justify-content: center;
	padding: 40px;
}

.gp-stack {
	display: flex;
	height: 14px;
	border-radius: 7px;
	overflow: hidden;
	gap: 2px;
	margin-bottom: 12px;
	background: var(--color-background-darker);
}

.gp-legend {
	display: flex;
	flex-wrap: wrap;
	gap: 6px 16px;
	font-size: 13px;

	&__dot {
		display: inline-block;
		width: 10px;
		height: 10px;
		border-radius: 50%;
		margin-right: 4px;
	}
}

.gp-list li {
	display: flex;
	justify-content: space-between;
	gap: 8px;
	padding: 6px 4px;
	border-bottom: 1px solid var(--color-border);
	cursor: pointer;

	&:hover {
		background: var(--color-background-hover);
	}
}

.gp-list__title {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.gp-bar-row {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 8px;

	&__name {
		width: 120px;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__bar {
		flex: 1;
		height: 10px;
		border-radius: 5px;
		background: var(--color-background-darker);
		overflow: hidden;

		div {
			height: 100%;
			border-radius: 5px;
		}
	}

	&__val {
		width: 60px;
		text-align: right;
		font-variant-numeric: tabular-nums;
	}
}
</style>
