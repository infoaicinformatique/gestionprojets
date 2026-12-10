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

				<NcAppNavigationCaption :name="t('gestionprojets', 'Projets')">
					<template #actions>
						<NcActionButton :close-after-click="true" @click="newFolder">
							<template #icon>
								<FolderPlusIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Nouveau dossier') }}
						</NcActionButton>
					</template>
				</NcAppNavigationCaption>
				<NcAppNavigationItem v-if="store.projectsLoaded && activeProjects.length === 0 && !folders.length"
					:name="t('gestionprojets', 'Aucun projet')"
					class="gp-muted" />
				<template v-for="entry in navEntries">
					<NcAppNavigationItem v-if="entry.type === 'folder'"
						:key="'f-' + entry.id"
						class="gp-nav-folder"
						:name="entry.name"
						:allow-collapse="true"
						:open="entry.open || !!filter.trim()"
						:editable="true"
						:edit-label="t('gestionprojets', 'Renommer le dossier')"
						@update:open="setOpen(entry.id, $event)"
						@update:name="rename(entry.id, $event)">
						<template #icon>
							<FolderOpenIcon v-if="entry.open || filter.trim()" :size="20" />
							<FolderIcon v-else :size="20" />
						</template>
						<template #counter>
							<NcCounterBubble v-if="!entry.open && entry.projects.length" :count="entry.projects.length" />
						</template>
						<template #actions>
							<NcActionButton :disabled="!canMoveKey({ type: 'folder', id: entry.id }, -1)" :close-after-click="true" @click="moveKey({ type: 'folder', id: entry.id }, -1)">
								<template #icon>
									<ArrowUpIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Monter') }}
							</NcActionButton>
							<NcActionButton :disabled="!canMoveKey({ type: 'folder', id: entry.id }, 1)" :close-after-click="true" @click="moveKey({ type: 'folder', id: entry.id }, 1)">
								<template #icon>
									<ArrowDownIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Descendre') }}
							</NcActionButton>
							<NcActionButton :close-after-click="true" @click="deleteFolder(entry)">
								<template #icon>
									<DeleteIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Supprimer le dossier') }}
							</NcActionButton>
						</template>
						<ProjectNavItem v-for="project in entry.projects"
							:key="project.id"
							:project="project"
							:current="isCurrent(project)"
							:folders="folders"
							:folder-id="entry.id"
							:can-up="canMoveKey({ type: 'project', id: project.id }, -1)"
							:can-down="canMoveKey({ type: 'project', id: project.id }, 1)"
							@move="moveKey({ type: 'project', id: project.id }, $event)"
							@folder="toFolder(project.id, $event)" />
						<NcAppNavigationItem v-if="!entry.projects.length"
							:name="t('gestionprojets', 'Dossier vide : menu « … » d\'un projet › Ranger dans un dossier')"
							class="gp-muted gp-nav-empty" />
					</NcAppNavigationItem>
					<ProjectNavItem v-else
						:key="'p-' + entry.project.id"
						:project="entry.project"
						:current="isCurrent(entry.project)"
						:folders="folders"
						:can-up="canMoveKey({ type: 'project', id: entry.project.id }, -1)"
						:can-down="canMoveKey({ type: 'project', id: entry.project.id }, 1)"
						@move="moveKey({ type: 'project', id: entry.project.id }, $event)"
						@folder="toFolder(entry.project.id, $event)" />
				</template>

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
	NcAppNavigationNew, NcAppNavigationSearch, NcContent, NcCounterBubble, NcModal, NcActionButton,
} from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import FolderOpenIcon from 'vue-material-design-icons/FolderOpen.vue'
import FolderPlusIcon from 'vue-material-design-icons/FolderPlus.vue'
import ArrowUpIcon from 'vue-material-design-icons/ArrowUp.vue'
import ArrowDownIcon from 'vue-material-design-icons/ArrowDown.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import ProjectNavItem from './components/ProjectNavItem.vue'
import { api, errorMessage } from './services/api.js'
import * as layoutOps from './utils/projectLayout.js'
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
		NcAppNavigationNew, NcAppNavigationSearch, NcContent, NcCounterBubble, NcModal, NcActionButton,
		FolderIcon, FolderOpenIcon, FolderPlusIcon, ArrowUpIcon, ArrowDownIcon, DeleteIcon, ProjectNavItem,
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
		/** Arbre complet : classement de l'utilisateur complété par les nouveaux projets */
		tree() {
			return layoutOps.normalize(store.layout, store.projects.filter((p) => !p.archived))
		},
		folders() {
			return this.tree.filter((i) => i.type === 'folder').map((f) => ({ id: f.id, name: f.name }))
		},
		visibleIds() {
			return new Set(this.activeProjects.map((p) => p.id))
		},
		/** Éléments affichés : dossiers (avec leurs projets visibles) et projets hors dossier */
		navEntries() {
			const byId = new Map(store.projects.map((p) => [p.id, p]))
			const filtering = !!this.filter.trim()
			const out = []
			for (const i of this.tree) {
				if (i.type === 'folder') {
					const projects = i.projects.filter((id) => this.visibleIds.has(id)).map((id) => byId.get(id))
					if (!filtering || projects.length) out.push({ ...i, projects })
				} else if (this.visibleIds.has(i.id)) {
					out.push({ type: 'project', project: byId.get(i.id) })
				}
			}
			return out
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
		api.projectLayout().then((r) => { store.layout = r.items || [] }).catch(() => {})
	},
	methods: {
		visible(i) {
			if (i.type === 'project') return this.visibleIds.has(i.id)
			return !this.filter.trim() || i.projects.some((id) => this.visibleIds.has(id))
		},
		canMoveKey(key, dir) {
			return layoutOps.canMove(this.tree, key, dir, this.visible)
		},
		moveKey(key, dir) {
			this.update(layoutOps.move(this.tree, key, dir, this.visible))
		},
		toFolder(projectId, folderId) {
			this.update(layoutOps.moveToFolder(this.tree, projectId, folderId))
		},
		setOpen(folderId, open) {
			if (this.filter.trim()) return
			this.update(layoutOps.setFolderOpen(this.tree, folderId, open))
		},
		rename(folderId, name) {
			if (name.trim()) this.update(layoutOps.renameFolder(this.tree, folderId, name))
		},
		newFolder() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du dossier'), '')
			if (name && name.trim()) this.update(layoutOps.addFolder(this.tree, name.slice(0, 100)))
		},
		deleteFolder(folder) {
			if (folder.projects.length && !window.confirm(this.t('gestionprojets', 'Supprimer le dossier « {name} » ? Ses projets restent dans la liste, hors dossier.', { name: folder.name }))) return
			this.update(layoutOps.removeFolder(this.tree, folder.id))
		},
		/** Classement enregistré pour l'utilisateur (regroupé si plusieurs changements rapprochés) */
		update(items) {
			store.layout = items
			clearTimeout(this.saveTimer)
			this.saveTimer = setTimeout(() => {
				api.saveProjectLayout(store.layout).catch((e) => showError(errorMessage(e)))
			}, 400)
		},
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
.gp-nav-empty :deep(.app-navigation-entry__name) {
	white-space: normal;
	font-size: 0.85em;
}

.gp-mobile-modal {
	padding: 20px 24px 24px;
}

.gp-mobile-modal h2 {
	margin: 0 0 16px;
}
</style>
