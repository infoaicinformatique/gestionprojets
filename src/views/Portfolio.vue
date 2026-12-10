<template>
	<div class="gp-page">
		<div class="gp-page__header">
			<h2>{{ t('gestionprojets', 'Portefeuille de projets') }}</h2>
			<NcSelect :aria-label-combobox="t('gestionprojets', 'Filtrer les projets')" v-model="statusFilter"
				:options="statusOptions"
				label="label"
				:reduce="(s) => s.id"
				:clearable="false" />
			<NcButton v-if="store.config.analyticsEnabled" :href="analyticsUrl" target="_blank" :title="t('gestionprojets', 'Créez des rapports avec la source de données « Gestion de projets »')">
				<template #icon>
					<ChartBoxIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Analytics') }}
			</NcButton>
			<NcButton v-if="store.config.canCreateProjects && store.config.deckEnabled" @click="showDeckImport = true">
				<template #icon>
					<CardsIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Depuis Deck') }}
			</NcButton>
			<NcButton v-if="store.config.canCreateProjects" type="primary" @click="showNew = true">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouveau projet') }}
			</NcButton>
		</div>

		<div v-if="store.projectsLoaded && store.projects.length" class="gp-kpis">
			<div class="gp-kpi">
				<div class="gp-kpi__value">
					{{ active.length }}
				</div>
				<div class="gp-kpi__label">
					{{ t('gestionprojets', 'Projets en cours') }}
				</div>
			</div>
			<div class="gp-kpi">
				<div class="gp-kpi__value">
					{{ totals.tasks }}
				</div>
				<div class="gp-kpi__label">
					{{ t('gestionprojets', 'Tâches au total') }}
				</div>
			</div>
			<div class="gp-kpi gp-kpi--success">
				<div class="gp-kpi__value">
					{{ totals.done }}
				</div>
				<div class="gp-kpi__label">
					{{ t('gestionprojets', 'Tâches terminées') }}
				</div>
			</div>
			<div class="gp-kpi" :class="{ 'gp-kpi--error': totals.overdue }">
				<div class="gp-kpi__value">
					{{ totals.overdue }}
				</div>
				<div class="gp-kpi__label">
					{{ t('gestionprojets', 'Tâches en retard') }}
				</div>
			</div>
		</div>

		<div v-if="!store.projectsLoaded" class="gp-center">
			<NcLoadingIcon :size="48" />
		</div>
		<NcEmptyContent v-else-if="!store.projects.length"
			class="gp-empty"
			:name="t('gestionprojets', 'Bienvenue dans la gestion de projets')"
			:description="t('gestionprojets', 'Créez votre premier projet : planning Gantt, Kanban, ressources, pièces jointes et suivi du temps, le tout intégré à Nextcloud.')">
			<template #icon>
				<ChartGanttIcon />
			</template>
			<template v-if="store.config.canCreateProjects" #action>
				<NcButton type="primary" @click="showNew = true">
					{{ t('gestionprojets', 'Créer un projet') }}
				</NcButton>
			</template>
		</NcEmptyContent>
		<div v-else class="gp-sections">
			<section v-for="sec in sections" :key="sec.key">
				<h3 v-if="sec.name" class="gp-section-title">
					<FolderAccountIcon v-if="sec.shared" :size="20" />
					<FolderIcon v-else-if="!sec.loose" :size="20" />
					{{ sec.name }}
					<span class="gp-muted">({{ sec.projects.length }})</span>
				</h3>
				<div class="gp-grid">
					<router-link v-for="p in sec.projects"
						:key="p.id"
						:to="{ name: 'project', params: { id: p.id } }"
						class="gp-card gp-pcard"
						:style="{ '--pc': p.color }">
						<div class="gp-pcard__top">
							<span class="gp-pcard__code">{{ p.code }}</span>
							<span v-if="p.weather"
								class="gp-pcard__weather"
								:class="{ stale: !p.weather.current }"
								:title="weatherTitle(p.weather)">
								{{ weatherIcon(p.weather.weather) }}<span v-if="p.weather.trend > 0" class="up">↗</span><span v-else-if="p.weather.trend < 0" class="down">↘</span>
							</span>
							<StatusBadge :status="p.status" kind="project" />
						</div>
						<h3>{{ p.name }}</h3>
						<p class="gp-pcard__desc gp-muted">
							{{ excerpt(p.description) }}
						</p>
						<ProgressBar :value="p.progress || 0" :color="p.color" />
						<div class="gp-pcard__meta">
							<span>{{ t('gestionprojets', '{done}/{total} tâches', { done: p.stats.done, total: p.stats.total }) }}</span>
							<span v-if="p.stats.overdue" class="gp-overdue">{{ n('gestionprojets', '{n} en retard', '{n} en retard', p.stats.overdue, { n: p.stats.overdue }) }}</span>
							<span v-if="p.baselineSlip"
								:class="{ 'gp-overdue': p.baselineSlip > 0 }"
								:title="t('gestionprojets', 'Écart de fin par rapport au planning de référence')">
								📌 {{ (p.baselineSlip > 0 ? '+' : '−') + Math.abs(p.baselineSlip) }} j
							</span>
							<span v-if="p.endDate" :class="{ 'gp-overdue': p.endDate < today && p.status !== 'completed' }">
								{{ t('gestionprojets', 'Fin : {d}', { d: formatDate(p.endDate) }) }}
							</span>
						</div>
						<div class="gp-pcard__foot">
							<NcAvatar :user="p.ownerId" :display-name="p.ownerDisplayName" :size="22" :show-user-status="false" />
							<span class="gp-muted">{{ p.ownerDisplayName }}</span>
							<span class="spacer" />
							<span class="gp-muted">{{ roleLabel(p.role) }}</span>
						</div>
					</router-link>
				</div>
			</section>
		</div>

		<section v-if="templates.length" class="gp-templates">
			<h3>{{ t('gestionprojets', 'Modèles de projets') }}</h3>
			<p class="gp-muted gp-small">
				{{ t('gestionprojets', 'Proposés dans « Nouveau projet ». Pour en créer un : menu d\'un projet › Enregistrer comme modèle.') }}
			</p>
			<div class="gp-templates__list">
				<component :is="tp.canEdit ? 'router-link' : 'div'"
					v-for="tp in templates"
					:key="tp.id"
					:to="tp.canEdit ? { name: 'project', params: { id: tp.id } } : null"
					class="gp-card gp-templates__item"
					:style="{ '--pc': tp.color }">
					<strong>{{ tp.name }}</strong>
					<span class="gp-muted gp-small">
						{{ n('gestionprojets', '%n tâche', '%n tâches', tp.taskCount) }}<template v-if="tp.durationDays"> · {{ n('gestionprojets', '%n jour', '%n jours', tp.durationDays) }}</template> · {{ tp.ownerDisplayName }}
					</span>
				</component>
			</div>
		</section>

		<DeckImportModal v-if="showDeckImport" @close="showDeckImport = false" @done="(id) => { showDeckImport = false; $router.push({ name: 'project', params: { id } }) }" />
		<ProjectFormModal v-if="showNew" @close="showNew = false" @saved="created" />
	</div>
</template>

<script>
import { NcAvatar, NcButton, NcEmptyContent, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ChartGanttIcon from 'vue-material-design-icons/ChartGantt.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { weatherOf } from '../utils/weather.js'
import ProgressBar from '../components/ProgressBar.vue'
import ProjectFormModal from '../components/ProjectFormModal.vue'
import DeckImportModal from '../components/DeckImportModal.vue'
import CardsIcon from 'vue-material-design-icons/Cards.vue'
import ChartBoxIcon from 'vue-material-design-icons/ChartBox.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import FolderAccountIcon from 'vue-material-design-icons/FolderAccount.vue'
import { normalize } from '../utils/projectLayout.js'
import { generateUrl } from '@nextcloud/router'
import { store } from '../store/index.js'
import { api } from '../services/api.js'
import { PROJECT_STATUSES, ROLES } from '../utils/constants.js'
import { formatDate, todayISO } from '../utils/dates.js'

export default {
	name: 'Portfolio',
	components: { NcAvatar, NcButton, NcEmptyContent, NcLoadingIcon, NcSelect, PlusIcon, ChartGanttIcon, StatusBadge, ProgressBar, ProjectFormModal, DeckImportModal, CardsIcon, ChartBoxIcon, FolderIcon, FolderAccountIcon },
	data() {
		return {
			store,
			showNew: false,
			showDeckImport: false,
			templates: [],
			today: todayISO(),
			statusFilter: 'open',
			statusOptions: [
				{ id: 'open', label: this.t('gestionprojets', 'Projets ouverts') },
				{ id: 'all', label: this.t('gestionprojets', 'Tous les projets') },
				...PROJECT_STATUSES,
			],
		}
	},
	computed: {
		analyticsUrl() {
			return generateUrl('/apps/analytics/')
		},
		active() {
			return store.projects.filter((p) => !p.archived && ['planned', 'active', 'on_hold'].includes(p.status))
		},
		filtered() {
			const list = store.projects.filter((p) => !p.archived)
			if (this.statusFilter === 'all') return list
			if (this.statusFilter === 'open') return this.active
			return list.filter((p) => p.status === this.statusFilter)
		},
		/** Cartes dans l'ordre de la barre latérale, regroupées par dossier */
		sections() {
			const shown = new Map(this.filtered.map((p) => [p.id, p]))
			const out = []
			let loose = null
			const shared = new Map(store.sharedFolders.folders.map((f) => [f.id, f]))
			for (const i of normalize(store.layout, store.projects.filter((p) => !p.archived), store.sharedFolders.folders)) {
				if (i.type === 'folder' || i.type === 'shared') {
					loose = null
					const folder = i.type === 'shared' ? shared.get(i.id) : i
					const projects = (folder?.projects || []).filter((id) => shown.has(id)).map((id) => shown.get(id))
					if (projects.length) out.push({ key: i.type + '-' + i.id, name: folder.name, shared: i.type === 'shared', projects })
				} else if (shown.has(i.id)) {
					if (!loose) {
						loose = { key: 'p-' + i.id, name: null, projects: [] }
						out.push(loose)
					}
					loose.projects.push(shown.get(i.id))
				}
			}
			// Projets hors dossier : intitulé seulement s'il y a des dossiers (sinon la page reste comme avant)
			if (out.some((x) => x.name)) {
				for (const x of out) {
					if (!x.name) {
						x.name = this.t('gestionprojets', 'Autres projets')
						x.loose = true
					}
				}
			}
			return out
		},
		totals() {
			return this.active.reduce((acc, p) => ({
				tasks: acc.tasks + (p.stats?.total || 0),
				done: acc.done + (p.stats?.done || 0),
				overdue: acc.overdue + (p.stats?.overdue || 0),
			}), { tasks: 0, done: 0, overdue: 0 })
		},
	},
	created() {
		api.templates().then((list) => { this.templates = list }).catch(() => {})
	},
	methods: {
		weatherIcon(id) {
			return weatherOf(id)?.icon || ''
		},
		weatherTitle(w) {
			return weatherOf(w.weather)?.label + (w.comment ? ' — « ' + w.comment + ' »' : '') + (w.current ? '' : ' (' + this.t('gestionprojets', 'météo de la semaine {w}', { w: w.week.slice(6) }) + ')')
		},
		formatDate,
		excerpt(text) {
			const s = (text || '').replace(/[#*_>`[\]]/g, '').trim()
			return s.length > 140 ? s.slice(0, 140) + '…' : s
		},
		roleLabel(role) {
			return ROLES.find((r) => r.id === role)?.label || ''
		},
		created(project) {
			this.showNew = false
			this.$router.push({ name: 'project', params: { id: project.id } })
		},
	},
}
</script>

<style scoped lang="scss">
.gp-section-title {
	display: flex;
	align-items: center;
	gap: 6px;
	margin: 18px 0 8px;
	font-size: 1.1em;
}
.gp-templates {
	margin-top: 24px;
	h3 { margin-bottom: 2px; }
}
.gp-templates__list {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	margin-top: 8px;
}
.gp-templates__item {
	display: flex;
	flex-direction: column;
	min-width: 220px;
	border-left: 4px solid var(--pc);
	color: inherit;
}
.gp-center {
	display: flex;
	justify-content: center;
	padding: 60px;
}

.gp-pcard {
	display: flex;
	flex-direction: column;
	gap: 8px;
	border-top: 4px solid var(--pc);
	color: inherit;
	transition: box-shadow .15s, transform .15s;

	&:hover {
		box-shadow: 0 4px 14px var(--color-box-shadow);
		transform: translateY(-1px);
	}

	h3 {
		margin: 0;
	}

	&__top {
		display: flex;
		justify-content: space-between;
		align-items: center;
		min-height: 20px;
	}

	&__code {
		font-size: 12px;
		color: var(--color-text-maxcontrast);
		font-weight: bold;
	}

	&__desc {
		margin: 0;
		font-size: 13px;
		min-height: 36px;
	}

	&__meta {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 12px;
		font-size: 12px;
	}

	&__foot {
		display: flex;
		align-items: center;
		gap: 6px;
		font-size: 12px;
		margin-top: auto;

		.spacer {
			flex: 1;
		}
	}
}
.gp-pcard__weather {
	margin-left: auto;
	margin-right: 6px;
	font-size: 18px;

	&.stale {
		opacity: .45;
	}

	.up {
		color: #46ba61;
		font-size: 13px;
	}

	.down {
		color: #e9322d;
		font-size: 13px;
	}
}
</style>
