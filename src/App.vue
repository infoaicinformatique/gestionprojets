<template>
	<NcContent app-name="gestionprojets">
		<NcAppNavigation :aria-label="t('gestionprojets', 'Navigation des projets')">
			<template #search>
				<NcAppNavigationSearch v-model="filter" :label="t('gestionprojets', 'Filtrer les projets…')" />
			</template>
			<template #list>
				<TimerWidget />
				<NcAppNavigationNew v-if="store.config.canCreateProjects"
					:text="t('gestionprojets', 'Nouveau projet')"
					@click="showNewProject = true">
					<template #icon>
						<PlusIcon :size="20" />
					</template>
				</NcAppNavigationNew>
				<NcAppNavigationItem :name="t('gestionprojets', 'Portefeuille')" :to="{ name: 'home' }" :exact="true">
					<template #icon>
						<ViewDashboardIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Mes tâches')" :to="{ name: 'my-tasks' }">
					<template #icon>
						<CheckboxMarkedCircleOutlineIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Météo des projets')" :to="{ name: 'weather' }">
					<template #icon>
						<WeatherPartlyCloudyIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Planning global')" :to="{ name: 'timeline' }">
					<template #icon>
						<ChartTimelineIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Ressources')" :to="{ name: 'resources' }">
					<template #icon>
						<AccountGroupIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Plan de charge')" :to="{ name: 'workload' }">
					<template #icon>
						<ChartBarIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Feuilles de temps')" :to="{ name: 'timesheets' }">
					<template #icon>
						<ClipboardClockIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Stock de pièces')" :to="{ name: 'stock' }">
					<template #icon>
						<PackageVariantIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Absences')" :to="{ name: 'absences' }">
					<template #icon>
						<BeachIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('gestionprojets', 'Sur votre téléphone')" href="#" @click.prevent="showMobile = true">
					<template #icon>
						<CellphoneIcon :size="20" />
					</template>
				</NcAppNavigationItem>

				<NcAppNavigationCaption :name="t('gestionprojets', 'Projets')" />
				<NcAppNavigationItem v-if="store.projectsLoaded && activeProjects.length === 0"
					:name="t('gestionprojets', 'Aucun projet')"
					class="gp-muted" />
				<NcAppNavigationItem v-for="project in activeProjects"
					:key="project.id"
					:name="project.name"
					:to="{ name: 'project', params: { id: project.id } }"
					:class="{ active: isCurrent(project) }">
					<template #icon>
						<NcAppNavigationIconBullet :color="project.color.replace('#', '')" />
					</template>
					<template #counter>
						<NcCounterBubble v-if="project.stats && project.stats.overdue" type="highlighted" :count="project.stats.overdue" />
					</template>
				</NcAppNavigationItem>

				<NcAppNavigationItem v-if="archivedProjects.length"
					:name="t('gestionprojets', 'Projets archivés')"
					:allow-collapse="true"
					:open.sync="showArchived">
					<template #icon>
						<ArchiveIcon :size="20" />
					</template>
					<NcAppNavigationItem v-for="project in archivedProjects"
						:key="project.id"
						:name="project.name"
						:to="{ name: 'project', params: { id: project.id } }">
						<template #icon>
							<NcAppNavigationIconBullet :color="project.color.replace('#', '')" />
						</template>
					</NcAppNavigationItem>
				</NcAppNavigationItem>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<router-view />
		</NcAppContent>

		<TaskSidebar v-if="store.sidebarTaskId && store.project" :task-id="store.sidebarTaskId" />

		<NcModal v-if="showMobile" size="normal" @close="showMobile = false">
			<div class="gp-mobile-modal">
				<h2>{{ t('gestionprojets', 'Gestion de projets sur votre téléphone') }}</h2>
				<MobileAppCard />
			</div>
		</NcModal>

		<ProjectFormModal v-if="showNewProject" @close="showNewProject = false" @saved="onProjectCreated" />
	</NcContent>
</template>

<script>
import {
	NcAppContent, NcAppNavigation, NcAppNavigationCaption, NcAppNavigationIconBullet, NcAppNavigationItem,
	NcAppNavigationNew, NcAppNavigationSearch, NcContent, NcCounterBubble, NcModal,
} from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ViewDashboardIcon from 'vue-material-design-icons/ViewDashboard.vue'
import CheckboxMarkedCircleOutlineIcon from 'vue-material-design-icons/CheckboxMarkedCircleOutline.vue'
import ChartTimelineIcon from 'vue-material-design-icons/ChartTimeline.vue'
import AccountGroupIcon from 'vue-material-design-icons/AccountGroup.vue'
import ChartBarIcon from 'vue-material-design-icons/ChartBar.vue'
import BeachIcon from 'vue-material-design-icons/Beach.vue'
import WeatherPartlyCloudyIcon from 'vue-material-design-icons/WeatherPartlyCloudy.vue'
import ArchiveIcon from 'vue-material-design-icons/Archive.vue'
import CellphoneIcon from 'vue-material-design-icons/Cellphone.vue'
import ClipboardClockIcon from 'vue-material-design-icons/ClipboardClock.vue'
import PackageVariantIcon from 'vue-material-design-icons/PackageVariant.vue'
import MobileAppCard from './components/MobileAppCard.vue'

import TaskSidebar from './components/TaskSidebar.vue'
import TimerWidget from './components/TimerWidget.vue'
import ProjectFormModal from './components/ProjectFormModal.vue'
import { store, actions } from './store/index.js'

export default {
	name: 'App',
	components: {
		NcAppContent, NcAppNavigation, NcAppNavigationCaption, NcAppNavigationIconBullet, NcAppNavigationItem,
		NcAppNavigationNew, NcAppNavigationSearch, NcContent, NcCounterBubble, NcModal,
		PlusIcon, ViewDashboardIcon, CheckboxMarkedCircleOutlineIcon, ChartTimelineIcon, AccountGroupIcon, ChartBarIcon, BeachIcon, WeatherPartlyCloudyIcon, ArchiveIcon, CellphoneIcon, ClipboardClockIcon, PackageVariantIcon,
		TaskSidebar, MobileAppCard, ProjectFormModal, TimerWidget,
	},
	data() {
		return {
			store,
			filter: '',
			showNewProject: false,
			showArchived: false,
			showMobile: false,
		}
	},
	computed: {
		filtered() {
			const f = this.filter.trim().toLowerCase()
			return store.projects.filter((p) => !f || p.name.toLowerCase().includes(f) || (p.code || '').toLowerCase().includes(f))
		},
		activeProjects() {
			return this.filtered.filter((p) => !p.archived)
		},
		archivedProjects() {
			return this.filtered.filter((p) => p.archived)
		},
	},
	watch: {
		'$route'(to) {
			if (to.name !== 'project' && to.name !== 'task') {
				actions.closeTask()
			}
		},
		'store.revision'() {
			// Rafraîchit les compteurs de la navigation de temps en temps
			clearTimeout(this.refreshTimer)
			this.refreshTimer = setTimeout(() => actions.loadProjects().catch(() => {}), 1500)
		},
	},
	created() {
		actions.loadProjects().catch(() => {})
	},
	methods: {
		isCurrent(project) {
			return store.project?.id === project.id && ['project', 'task'].includes(this.$route.name)
		},
		onProjectCreated(project) {
			this.showNewProject = false
			this.$router.push({ name: 'project', params: { id: project.id } })
		},
	},
}
</script>

<style scoped>
.gp-mobile-modal {
	padding: 20px 24px 24px;
}

.gp-mobile-modal h2 {
	margin: 0 0 16px;
}
</style>
