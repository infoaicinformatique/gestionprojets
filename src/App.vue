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
						<NcActionButton v-if="store.sharedFolders.canManage" :close-after-click="true" @click="newSharedFolder">
							<template #icon>
								<FolderAccountIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Nouveau dossier d\'équipe') }}
						</NcActionButton>
					</template>
				</NcAppNavigationCaption>
				<NcAppNavigationItem v-if="store.projectsLoaded && activeProjects.length === 0 && !navEntries.length"
					:name="t('gestionprojets', 'Aucun projet')"
					class="gp-muted" />
				<template v-for="entry in navEntries">
					<NcAppNavigationItem v-if="entry.type !== 'project'"
						:key="entry.type + '-' + entry.id"
						class="gp-nav-folder"
						:class="{ 'gp-nav-folder--shared': entry.type === 'shared' }"
						:name="entry.name"
						:title="entry.type === 'shared' ? t('gestionprojets', 'Dossier d\'équipe : le même pour tous') : null"
						:allow-collapse="true"
						:open="entry.open || !!filter.trim()"
						:editable="entry.type === 'folder' || store.sharedFolders.canManage"
						:edit-label="t('gestionprojets', 'Renommer le dossier')"
						@update:open="setOpen(entry, $event)"
						@update:name="rename(entry, $event)">
						<template #icon>
							<FolderAccountIcon v-if="entry.type === 'shared'" :size="20" />
							<FolderOpenIcon v-else-if="entry.open || filter.trim()" :size="20" />
							<FolderIcon v-else :size="20" />
						</template>
						<template #counter>
							<NcCounterBubble v-if="!entry.open && entry.projects.length" :count="entry.projects.length" />
						</template>
						<template #actions>
							<NcActionButton :disabled="!canMoveKey(entry, -1)" :close-after-click="true" @click="moveKey(entry, -1)">
								<template #icon>
									<ArrowUpIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Monter') }}
							</NcActionButton>
							<NcActionButton :disabled="!canMoveKey(entry, 1)" :close-after-click="true" @click="moveKey(entry, 1)">
								<template #icon>
									<ArrowDownIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Descendre') }}
							</NcActionButton>
							<NcActionButton v-if="entry.type === 'folder' || store.sharedFolders.canManage" :close-after-click="true" @click="deleteFolder(entry)">
								<template #icon>
									<DeleteIcon :size="20" />
								</template>
								{{ entry.type === 'shared' ? t('gestionprojets', 'Supprimer le dossier d\'équipe') : t('gestionprojets', 'Supprimer le dossier') }}
							</NcActionButton>
						</template>
						<ProjectNavItem v-for="(project, index) in entry.projects"
							:key="project.id"
							:project="project"
							:current="isCurrent(project)"
							:folders="folderTargets"
							:folder-key="entry.type + ':' + entry.id"
							:locked="entry.type === 'shared' && !store.sharedFolders.canManage"
							:can-up="entry.type === 'shared' ? index > 0 : canMoveKey({ type: 'project', id: project.id }, -1)"
							:can-down="entry.type === 'shared' ? index < entry.projects.length - 1 : canMoveKey({ type: 'project', id: project.id }, 1)"
							@move="moveProject(project.id, $event)"
							@folder="toFolder(project.id, $event)" />
						<NcAppNavigationItem v-if="!entry.projects.length"
							:name="t('gestionprojets', 'Dossier vide : menu « … » d\'un projet › Ranger dans un dossier')"
							class="gp-muted gp-nav-empty" />
					</NcAppNavigationItem>
					<ProjectNavItem v-else
						:key="'p-' + entry.project.id"
						:project="entry.project"
						:current="isCurrent(entry.project)"
						:folders="folderTargets"
						:can-up="canMoveKey({ type: 'project', id: entry.project.id }, -1)"
						:can-down="canMoveKey({ type: 'project', id: entry.project.id }, 1)"
						@move="moveProject(entry.project.id, $event)"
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
import FolderAccountIcon from 'vue-material-design-icons/FolderAccount.vue'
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
		FolderIcon, FolderOpenIcon, FolderPlusIcon, FolderAccountIcon, ArrowUpIcon, ArrowDownIcon, DeleteIcon, ProjectNavItem,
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
		/** Arbre complet : classement de l'utilisateur complété par les nouveaux projets et les dossiers d'équipe */
		tree() {
			return layoutOps.normalize(store.layout, store.projects.filter((p) => !p.archived), store.sharedFolders.folders)
		},
		sharedById() {
			return new Map(store.sharedFolders.folders.map((f) => [f.id, f]))
		},
		/** Dossiers où ranger un projet : personnels, et d'équipe pour ceux qui peuvent les gérer */
		folderTargets() {
			const out = []
			for (const i of this.tree) {
				if (i.type === 'folder') out.push({ key: 'folder:' + i.id, name: i.name, shared: false })
				else if (i.type === 'shared' && store.sharedFolders.canManage) out.push({ key: 'shared:' + i.id, name: this.sharedById.get(i.id)?.name || '', shared: true })
			}
			return out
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
				if (i.type === 'folder' || i.type === 'shared') {
					const folder = i.type === 'shared' ? { ...i, ...this.sharedById.get(i.id), open: i.open } : i
					const projects = folder.projects.filter((id) => this.visibleIds.has(id)).map((id) => byId.get(id))
					// Dossier d'équipe sans projet visible : seulement pour ceux qui le gèrent
					if (i.type === 'shared' && !projects.length && !store.sharedFolders.canManage) continue
					if (!filtering || projects.length) out.push({ ...folder, type: i.type, projects })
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
		this.loadShared()
	},
	methods: {
		loadShared() {
			return api.sharedFolders().then((r) => { store.sharedFolders = r }).catch(() => {})
		},
		/** Appel au serveur pour un dossier d'équipe : la réponse est l'état à jour */
		async shared(promise) {
			try {
				store.sharedFolders = await promise
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		inShared(projectId) {
			return store.sharedFolders.folders.find((f) => f.projects.includes(projectId)) || null
		},
		visible(i) {
			if (i.type === 'project') return this.visibleIds.has(i.id)
			if (i.type === 'shared') {
				const f = this.sharedById.get(i.id)
				const n = f ? f.projects.filter((id) => this.visibleIds.has(id)).length : 0
				return this.filter.trim() ? n > 0 : (n > 0 || store.sharedFolders.canManage)
			}
			return !this.filter.trim() || i.projects.some((id) => this.visibleIds.has(id))
		},
		canMoveKey(key, dir) {
			return layoutOps.canMove(this.tree, { type: key.type, id: key.id }, dir, this.visible)
		},
		moveKey(key, dir) {
			this.update(layoutOps.move(this.tree, { type: key.type, id: key.id }, dir, this.visible))
		},
		moveProject(projectId, dir) {
			if (this.inShared(projectId)) return this.shared(api.moveInSharedFolder(projectId, dir))
			this.moveKey({ type: 'project', id: projectId }, dir)
		},
		/** target : « folder:id », « shared:id » ou null (hors dossier) */
		async toFolder(projectId, target) {
			const [kind, id] = target ? target.split(/:(.*)/s) : [null, null]
			if (kind === 'shared') return this.shared(api.placeInSharedFolder(projectId, id))
			if (this.inShared(projectId)) {
				await this.shared(api.placeInSharedFolder(projectId, null))
			}
			this.update(layoutOps.moveToFolder(this.tree, projectId, kind === 'folder' ? id : null))
		},
		setOpen(entry, open) {
			if (this.filter.trim()) return
			this.update(layoutOps.setFolderOpen(this.tree, entry.id, open, entry.type))
		},
		rename(entry, name) {
			if (!name.trim()) return
			if (entry.type === 'shared') return this.shared(api.renameSharedFolder(entry.id, name.trim()))
			this.update(layoutOps.renameFolder(this.tree, entry.id, name))
		},
		newFolder() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du dossier'), '')
			if (name && name.trim()) this.update(layoutOps.addFolder(this.tree, name.slice(0, 100)))
		},
		newSharedFolder() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du dossier d\'équipe (visible par tous)'), '')
			if (name && name.trim()) this.shared(api.createSharedFolder(name.trim().slice(0, 100)))
		},
		deleteFolder(folder) {
			if (folder.type === 'shared') {
				if (!window.confirm(this.t('gestionprojets', 'Supprimer le dossier d\'équipe « {name} » pour tout le monde ? Ses projets restent dans les listes, hors dossier.', { name: folder.name }))) return
				return this.shared(api.deleteSharedFolder(folder.id))
			}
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
