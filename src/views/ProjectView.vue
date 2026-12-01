<template>
	<div class="gp-project">
		<input ref="planningFile"
			type="file"
			accept=".xml,.xlsx,.csv,.txt,application/xml,text/xml,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
			hidden
			@change="importPlanning">
		<NcEmptyContent v-if="error" class="gp-empty" :name="error">
			<template #icon>
				<AlertCircleIcon />
			</template>
		</NcEmptyContent>
		<div v-else-if="!project" class="gp-loading">
			<NcLoadingIcon :size="48" />
		</div>
		<template v-else>
			<header class="gp-project__header">
				<span class="gp-project__color" :style="{ background: project.color }" />
				<div class="gp-project__title">
					<h2>
						<span v-if="project.code" class="gp-muted">{{ project.code }} · </span>{{ project.name }}
					</h2>
					<div class="gp-project__meta">
						<StatusBadge :status="project.status" kind="project" />
						<span v-if="project.isTemplate" class="gp-badge" style="--gp-badge-color: #6d3fc0" :title="t('gestionprojets', 'Modèle de projet : proposé dans « Nouveau projet ». Ses dates servent de trame et sont recalées à chaque utilisation.')">{{ t('gestionprojets', 'Modèle') }}</span>
						<span v-else-if="project.archived" class="gp-badge" style="--gp-badge-color: #777">{{ t('gestionprojets', 'Archivé') }}</span>
						<span v-if="project.startDate || project.endDate" class="gp-muted">
							<CalendarRangeIcon :size="16" class="gp-inline-icon" />
							{{ formatDate(project.startDate) || '…' }} → {{ formatDate(project.endDate) || '…' }}
						</span>
						<span class="gp-muted">
							<AccountIcon :size="16" class="gp-inline-icon" />
							{{ project.ownerDisplayName }}
						</span>
					</div>
				</div>
				<div class="gp-project__actions">
					<NcButton v-if="project.talkUrl" type="secondary" :href="project.talkUrl" target="_blank">
						<template #icon>
							<ChatIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Discussion') }}
					</NcButton>
					<NcButton v-if="project.folderPath" type="secondary" :href="folderUrl" target="_blank">
						<template #icon>
							<FolderIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Dossier') }}
					</NcButton>
					<NcActions v-if="appLinks.length"
						:force-name="true"
						:menu-name="t('gestionprojets', 'Applications')"
						type="secondary">
						<template #icon>
							<AppsIcon :size="20" />
						</template>
						<NcActionLink v-for="l in appLinks"
							:key="l.id"
							:href="l.href"
							target="_blank">
							<template #icon>
								<component :is="l.icon" :size="20" />
							</template>
							{{ l.label }}
						</NcActionLink>
					</NcActions>
					<NcActions :force-menu="true">
						<NcActionButton v-if="canManage" :close-after-click="true" @click="showEdit = true">
							<template #icon>
								<PencilIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Modifier le projet') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && !project.talkUrl && project.talkAvailable" :close-after-click="true" @click="createTalk">
							<template #icon>
								<ChatPlusIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer une conversation Talk') }}
						</NcActionButton>
						<NcActionButton v-if="canManage" :close-after-click="true" @click="showReport = true">
							<template #icon>
								<EmailFastIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Envoyer un rapport d\'avancement par e-mail…') }}
						</NcActionButton>
						<NcActionButton v-if="canManage" :close-after-click="true" @click="writeTeam">
							<template #icon>
								<EmailIcon :size="20" />
							</template>
							{{ store.config.webmailEnabled ? t('gestionprojets', 'Écrire à l\'équipe (Webmail)') : store.config.mailEnabled ? t('gestionprojets', 'Écrire à l\'équipe (Mail)') : t('gestionprojets', 'Écrire à l\'équipe') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.talkUrl" :close-after-click="true" @click="syncTalk">
							<template #icon>
								<AccountSyncIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Synchroniser la conversation Talk (participants et bot)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.formsEnabled && !project.formId" :close-after-click="true" @click="createForm">
							<template #icon>
								<FormSelectIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer un formulaire de demandes (Formulaires)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.formsEnabled && !project.formId" :close-after-click="true" @click="showFormPicker = true">
							<template #icon>
								<LinkVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Associer un formulaire existant…') }}
						</NcActionButton>
						<NcActionLink v-if="project.formResultsUrl" :href="project.formResultsUrl" target="_blank">
							<template #icon>
								<FormSelectIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Réponses au formulaire') }}
						</NcActionLink>
						<NcActionButton v-if="canManage && project.formId" :close-after-click="true" @click="unlinkForm">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier le formulaire') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.mapsEnabled && !project.mapFolderId && project.hasFolder" :close-after-click="true" @click="createMap">
							<template #icon>
								<MapPlusIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer la carte du projet (Maps)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.mapFolderId" :close-after-click="true" @click="unlinkMap">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier la carte du projet') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.cospendEnabled && !project.cospendProjectId" :close-after-click="true" :disabled="cospendSyncing" @click="createCospend">
							<template #icon>
								<CashMultipleIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer le suivi des dépenses (Cospend)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.cospendEnabled && !project.cospendProjectId" :close-after-click="true" @click="showCospendPicker = true">
							<template #icon>
								<LinkVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Associer un projet Cospend existant…') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.cospendEnabled && project.cospendProjectId" :close-after-click="true" :disabled="cospendSyncing" @click="syncCospend">
							<template #icon>
								<AccountSyncIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Synchroniser l\'équipe avec Cospend') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.cospendProjectId" :close-after-click="true" @click="unlinkCospend">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier le projet Cospend') }}
						</NcActionButton>
						<NcActionButton v-if="store.config.photosEnabled && project.isFolderOwner" :close-after-click="true" :disabled="photosSyncing" @click="syncPhotos">
							<template #icon>
								<ImageAlbumIcon :size="20" />
							</template>
							{{ project.photosAlbum ? t('gestionprojets', 'Mettre à jour l\'album Photos du projet') : t('gestionprojets', 'Créer l\'album Photos du projet') }}
						</NcActionButton>
						<NcActionButton v-if="canEdit && store.config.tablesEnabled" :close-after-click="true" :disabled="tableSyncing" @click="syncTable">
							<template #icon>
								<TableLargeIcon :size="20" />
							</template>
							{{ project.tableId ? t('gestionprojets', 'Synchroniser la table de suivi (Tables)') : t('gestionprojets', 'Créer la table de suivi (Tables)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.collectivesEnabled && !project.collectiveId" :close-after-click="true" @click="createCollective">
							<template #icon>
								<BookOpenPageVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer l\'espace de documentation (Collectives)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && store.config.collectivesEnabled && !project.collectiveId" :close-after-click="true" @click="showCollectivePicker = true">
							<template #icon>
								<LinkVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Associer un collectif existant…') }}
						</NcActionButton>
						<NcActionButton v-if="canEdit && project.collectiveId && store.config.collectivesStatusPage" :close-after-click="true" @click="openStatusPage">
							<template #icon>
								<BookOpenPageVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Page « Suivi du projet » (Collectives)') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.collectiveId" :close-after-click="true" @click="unlinkCollective">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier le collectif') }}
						</NcActionButton>
						<NcActionButton v-if="canEdit && store.config.deckEnabled" :close-after-click="true" :disabled="deckSyncing" @click="syncDeck">
							<template #icon>
								<CardsIcon :size="20" />
							</template>
							{{ project.deckBoardId ? t('gestionprojets', 'Synchroniser avec Deck') : t('gestionprojets', 'Créer un tableau Deck du projet') }}
						</NcActionButton>
						<NcActionButton v-if="canEdit && store.config.deckEnabled" :close-after-click="true" @click="showDeckImport = true">
							<template #icon>
								<DatabaseImportIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Importer les cartes d\'un tableau Deck…') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.matrixAvailable && !project.matrixRoomId" :close-after-click="true" @click="createMatrix">
							<template #icon>
								<MatrixIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer un salon Element') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.matrixAvailable && !project.matrixRoomId" :close-after-click="true" @click="linkMatrix">
							<template #icon>
								<LinkVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Associer un salon Element existant…') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.matrixRoomId && project.widgetEnabled" :close-after-click="true" @click="addWidget">
							<template #icon>
								<WidgetsIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Épingler le widget du projet dans le salon') }}
						</NcActionButton>
						<NcActionButton v-if="project.widgetUrl" :close-after-click="true" @click="copyWidget">
							<template #icon>
								<ContentCopyIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Copier la commande /addwidget (autres salons)') }}
						</NcActionButton>
						<NcActionButton v-if="project.widgetUrl" :close-after-click="true" @click="regenerateWidget">
							<template #icon>
								<RefreshIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Révoquer et régénérer le lien du widget') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.matrixRoomId" :close-after-click="true" @click="unlinkMatrix">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier le salon Element') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.mattermostAvailable && !project.mattermostChannelId" :close-after-click="true" @click="createMattermost">
							<template #icon>
								<PoundIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer un canal Mattermost') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.mattermostAvailable && !project.mattermostChannelId" :close-after-click="true" @click="linkMattermost">
							<template #icon>
								<LinkVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Associer un canal Mattermost existant…') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.mattermostAvailable && project.mattermostChannelId" :close-after-click="true" @click="createMattermost">
							<template #icon>
								<RefreshIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Ajouter l\'équipe au canal Mattermost') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.mattermostChannelId" :close-after-click="true" @click="unlinkMattermost">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier le canal Mattermost') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.rocketchatAvailable && !project.rocketchatRoomId" :close-after-click="true" @click="createRocketchat">
							<template #icon>
								<RocketIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Créer un salon Rocket.Chat') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.rocketchatAvailable && !project.rocketchatRoomId" :close-after-click="true" @click="linkRocketchat">
							<template #icon>
								<LinkVariantIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Associer un salon Rocket.Chat existant…') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.rocketchatAvailable && project.rocketchatRoomId" :close-after-click="true" @click="createRocketchat">
							<template #icon>
								<RefreshIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Inviter l\'équipe dans le salon Rocket.Chat') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && project.rocketchatRoomId" :close-after-click="true" @click="unlinkRocketchat">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dissocier le salon Rocket.Chat') }}
						</NcActionButton>
						<NcActionButton v-if="project.calendarUrl" :close-after-click="true" @click="copyCalendar">
							<template #icon>
								<CalendarExportIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Copier le lien d\'abonnement Agenda (iCal)') }}
						</NcActionButton>
						<NcActionButton v-if="canEdit" :close-after-click="true" @click="$refs.planningFile.click()">
							<template #icon>
								<FileImportIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Importer un planning (MS Project, Excel, CSV)…') }}
						</NcActionButton>
						<NcActionLink :href="exportUrl('msproject')" :close-after-click="true">
							<template #icon>
								<FileExportIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Exporter vers MS Project (.xml)') }}
						</NcActionLink>
						<NcActionLink :href="exportUrl('xlsx')" :close-after-click="true">
							<template #icon>
								<MicrosoftExcelIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Exporter vers Excel (.xlsx)') }}
						</NcActionLink>
						<NcActionButton :close-after-click="true" @click="exportCsv">
							<template #icon>
								<FileDelimitedIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Exporter les tâches (CSV)') }}
						</NcActionButton>
						<NcActionButton v-if="store.config.canCreateProjects" :close-after-click="true" @click="duplicate">
							<template #icon>
								<ContentCopyIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Dupliquer') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && !project.isTemplate" :close-after-click="true" @click="saveTemplate">
							<template #icon>
								<ContentCopyIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Enregistrer comme modèle') }}
						</NcActionButton>
						<NcActionButton v-if="canManage && !project.isTemplate" :close-after-click="true" @click="toggleArchive">
							<template #icon>
								<ArchiveIcon :size="20" />
							</template>
							{{ project.archived ? t('gestionprojets', 'Désarchiver') : t('gestionprojets', 'Archiver') }}
						</NcActionButton>
						<NcActionButton v-if="isOwner" :close-after-click="true" @click="remove">
							<template #icon>
								<DeleteIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Supprimer le projet') }}
						</NcActionButton>
					</NcActions>
				</div>
			</header>

			<nav class="gp-tabs" role="tablist">
				<router-link v-for="tab in tabs"
					:key="tab.id"
					:to="{ name: 'project', params: { id: project.id, view: tab.id } }"
					class="gp-tab"
					:class="{ 'gp-tab--active': currentView === tab.id }"
					role="tab">
					<component :is="tab.icon" :size="18" />
					<span>{{ tab.label }}</span>
				</router-link>
				<button v-if="canManage"
					type="button"
					class="gp-tab gp-tab--modules"
					:title="t('gestionprojets', 'Choisir les modules affichés')"
					:aria-label="t('gestionprojets', 'Choisir les modules affichés')"
					@click="openModules">
					<ViewGridPlusIcon :size="18" />
					<span v-if="(project.hiddenModules || []).length">{{ n('gestionprojets', '{n} masqué', '{n} masqués', project.hiddenModules.length, { n: project.hiddenModules.length }) }}</span>
				</button>
			</nav>

			<div class="gp-project__body">
				<component :is="viewComponent" :key="currentView" />
			</div>
		</template>

		<ReportModal v-if="showReport" @close="showReport = false" />
		<NcDialog v-if="showFormPicker" :name="t('gestionprojets', 'Associer un formulaire')" @closing="showFormPicker = false">
			<div class="gp-modal">
				<p class="gp-muted">
					{{ t('gestionprojets', 'Chaque nouvelle réponse au formulaire créera une tâche dans ce projet.') }}
				</p>
				<NcSelect v-model="pickedForm"
					:options="forms"
					label="title"
					:loading="formsLoading"
					:input-label="t('gestionprojets', 'Formulaire')" />
				<div class="gp-modal__actions">
					<NcButton type="primary" :disabled="!pickedForm" @click="linkForm">
						{{ t('gestionprojets', 'Associer') }}
					</NcButton>
				</div>
			</div>
		</NcDialog>
		<NcDialog v-if="showCollectivePicker" :name="t('gestionprojets', 'Associer un collectif')" @closing="showCollectivePicker = false">
			<div class="gp-modal">
				<NcSelect v-model="pickedCollective"
					:options="collectives"
					label="name"
					:loading="!collectives.length"
					:input-label="t('gestionprojets', 'Collectif')" />
				<div class="gp-modal__actions">
					<NcButton type="primary" :disabled="!pickedCollective" @click="linkCollective">
						{{ t('gestionprojets', 'Associer') }}
					</NcButton>
				</div>
			</div>
		</NcDialog>
		<NcDialog v-if="showCospendPicker" :name="t('gestionprojets', 'Associer un projet Cospend')" @closing="showCospendPicker = false">
			<div class="gp-modal">
				<p class="gp-muted">
					{{ t('gestionprojets', 'Les dépenses du projet Cospend s\'ajouteront au coût du projet. L\'équipe y sera ajoutée comme membres.') }}
				</p>
				<NcSelect v-model="pickedCospend"
					:options="cospendProjects"
					label="name"
					:loading="cospendLoading"
					:input-label="t('gestionprojets', 'Projet Cospend')" />
				<div class="gp-modal__actions">
					<NcButton type="primary" :disabled="!pickedCospend" @click="linkCospend">
						{{ t('gestionprojets', 'Associer') }}
					</NcButton>
				</div>
			</div>
		</NcDialog>
		<DeckImportModal v-if="showDeckImport" :project-id="project.id" @close="showDeckImport = false" @done="onDeckImported" />
		<ProjectFormModal v-if="showEdit" :project="project" @close="showEdit = false" @saved="showEdit = false" />
		<NcModal v-if="modulesDraft" size="normal" :name="t('gestionprojets', 'Modules affichés')" @close="modulesDraft = null">
			<div class="gp-modal">
				<h2>{{ t('gestionprojets', 'Modules affichés dans le menu') }}</h2>
				<p class="gp-muted">
					{{ t('gestionprojets', 'Masquez les modules dont l\'équipe ne se sert pas. Leurs données sont conservées et ils peuvent être réaffichés à tout moment.') }}
				</p>
				<ModulePicker v-model="modulesDraft" />
				<div class="gp-modal__actions">
					<NcButton @click="modulesDraft = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" @click="saveModules">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</div>
		</NcModal>
	</div>
</template>

<script>
import { NcActionButton, NcActionLink, NcActions, NcButton, NcDialog, NcEmptyContent, NcLoadingIcon, NcModal, NcSelect } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { getCurrentUser } from '@nextcloud/auth'
import AlertCircleIcon from 'vue-material-design-icons/AlertCircle.vue'
import CalendarRangeIcon from 'vue-material-design-icons/CalendarRange.vue'
import AccountIcon from 'vue-material-design-icons/Account.vue'
import ChatIcon from 'vue-material-design-icons/Chat.vue'
import ChatPlusIcon from 'vue-material-design-icons/ChatPlus.vue'
import PoundIcon from 'vue-material-design-icons/Pound.vue'
import RocketIcon from 'vue-material-design-icons/Rocket.vue'
import ShieldAlertIcon from 'vue-material-design-icons/ShieldAlertOutline.vue'
import FileImportIcon from 'vue-material-design-icons/FileImport.vue'
import FileExportIcon from 'vue-material-design-icons/FileExport.vue'
import MicrosoftExcelIcon from 'vue-material-design-icons/MicrosoftExcel.vue'
import MatrixIcon from 'vue-material-design-icons/Matrix.vue'
import WidgetsIcon from 'vue-material-design-icons/Widgets.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import LinkVariantIcon from 'vue-material-design-icons/LinkVariant.vue'
import LinkVariantOffIcon from 'vue-material-design-icons/LinkVariantOff.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import CalendarExportIcon from 'vue-material-design-icons/CalendarExport.vue'
import FileDelimitedIcon from 'vue-material-design-icons/FileDelimited.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import ArchiveIcon from 'vue-material-design-icons/Archive.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import ViewDashboardIcon from 'vue-material-design-icons/ViewDashboard.vue'
import FormatListBulletedIcon from 'vue-material-design-icons/FormatListBulleted.vue'
import AccountVoiceIcon from 'vue-material-design-icons/AccountVoice.vue'
import WrenchIcon from 'vue-material-design-icons/Wrench.vue'
import RobotIcon from 'vue-material-design-icons/Robot.vue'
import ViewColumnIcon from 'vue-material-design-icons/ViewColumn.vue'
import ChartGanttIcon from 'vue-material-design-icons/ChartGantt.vue'
import CalendarMonthIcon from 'vue-material-design-icons/CalendarMonth.vue'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import TimelineClockIcon from 'vue-material-design-icons/TimelineClock.vue'
import TimerIcon from 'vue-material-design-icons/Timer.vue'
import AccountGroupIcon from 'vue-material-design-icons/AccountGroup.vue'
import ChartBarIcon from 'vue-material-design-icons/ChartBar.vue'
import NoteMultipleIcon from 'vue-material-design-icons/NoteMultiple.vue'

import StatusBadge from '../components/StatusBadge.vue'
import ProjectFormModal from '../components/ProjectFormModal.vue'
import ModulePicker from '../components/ModulePicker.vue'
import ViewGridPlusIcon from 'vue-material-design-icons/ViewGridPlus.vue'
import { isHidden } from '../utils/modules.js'
import DeckImportModal from '../components/DeckImportModal.vue'
import ReportModal from '../components/ReportModal.vue'
import EmailIcon from 'vue-material-design-icons/Email.vue'
import AppsIcon from 'vue-material-design-icons/Apps.vue'
import ImageAlbumIcon from 'vue-material-design-icons/ImageAlbum.vue'
import AccountTieIcon from 'vue-material-design-icons/AccountTieOutline.vue'
import TimerAlertIcon from 'vue-material-design-icons/TimerAlertOutline.vue'
import CashMultipleIcon from 'vue-material-design-icons/CashMultiple.vue'
import LinkBoxVariantIcon from 'vue-material-design-icons/LinkBoxVariant.vue'
import MapIcon from 'vue-material-design-icons/Map.vue'
import MapPlusIcon from 'vue-material-design-icons/MapPlus.vue'
import BookmarkMultipleIcon from 'vue-material-design-icons/BookmarkMultiple.vue'
import { createProject as createCospendProject, listProjects as listCospendProjects, syncTeam as syncCospendTeam } from '../services/cospend.js'
import { createAlbum, addImages } from '../services/photos.js'
import CheckboxMarkedCircleOutlineIcon from 'vue-material-design-icons/CheckboxMarkedCircleOutline.vue'
import EmailFastIcon from 'vue-material-design-icons/EmailFast.vue'
import { composeUrl, projectSubject } from '../services/mail.js'
import CardsIcon from 'vue-material-design-icons/Cards.vue'
import DatabaseImportIcon from 'vue-material-design-icons/DatabaseImport.vue'
import { syncProject } from '../services/deck.js'
import { enableBot, syncParticipants } from '../services/talk.js'
import { createRequestForm, listForms } from '../services/forms.js'
import { syncProjectToTable } from '../services/tables.js'
import FormSelectIcon from 'vue-material-design-icons/FormSelect.vue'
import TableLargeIcon from 'vue-material-design-icons/TableLarge.vue'
import { createForProject, listCollectives, collectivePath } from '../services/collectives.js'
import BookOpenPageVariantIcon from 'vue-material-design-icons/BookOpenPageVariant.vue'
import AccountSyncIcon from 'vue-material-design-icons/AccountSync.vue'
import { store, getters, actions } from '../store/index.js'
import { api, errorMessage } from '../services/api.js'
import { formatDate } from '../utils/dates.js'
import { statusOf, priorityOf } from '../utils/constants.js'

const VIEWS = {
	overview: () => import('../components/project/ProjectOverview.vue'),
	list: () => import('../components/project/TaskList.vue'),
	kanban: () => import('../components/project/KanbanBoard.vue'),
	gantt: () => import('../components/project/GanttChart.vue'),
	calendar: () => import('../components/project/ProjectCalendar.vue'),
	files: () => import('../components/project/ProjectFiles.vue'),
	notes: () => import('../components/project/ProjectNotes.vue'),
	links: () => import('../components/project/ProjectLinks.vue'),
	activity: () => import('../components/project/ActivityTimeline.vue'),
	time: () => import('../components/project/TimeSheet.vue'),
	workload: () => import('../components/project/ProjectWorkload.vue'),
	members: () => import('../components/project/ProjectMembers.vue'),
	risks: () => import('../components/project/RiskRegister.vue'),
	meeting: () => import('../components/project/MeetingView.vue'),
	equipment: () => import('../components/project/EquipmentRegistry.vue'),
	automations: () => import('../components/project/AutomationRules.vue'),
	finance: () => import('../components/project/ProjectFinance.vue'),
	sla: () => import('../components/project/ProjectSla.vue'),
	portal: () => import('../components/project/ProjectPortal.vue'),
}

export default {
	name: 'ProjectView',
	components: {
		NcActionButton, NcActionLink, NcActions, NcButton, NcDialog, FormSelectIcon, TableLargeIcon, NcEmptyContent, NcLoadingIcon, NcSelect, BookOpenPageVariantIcon, AccountSyncIcon, StatusBadge, ProjectFormModal, DeckImportModal, ReportModal, EmailIcon, AppsIcon, ImageAlbumIcon, CashMultipleIcon, BookmarkMultipleIcon, MapIcon, MapPlusIcon, EmailFastIcon, CardsIcon, DatabaseImportIcon, CalendarMonthIcon,
		AlertCircleIcon, CalendarRangeIcon, AccountIcon, ChatIcon, ChatPlusIcon, MatrixIcon, PoundIcon, RocketIcon, ShieldAlertIcon, FileImportIcon, FileExportIcon, MicrosoftExcelIcon, WidgetsIcon, RefreshIcon, LinkVariantIcon, LinkVariantOffIcon, FolderIcon, PencilIcon, CalendarExportIcon,
		TimerAlertIcon, AccountTieIcon, FileDelimitedIcon, ContentCopyIcon, ArchiveIcon, DeleteIcon, ModulePicker, ViewGridPlusIcon, NcModal,
	},
	props: {
		id: { type: Number, required: true },
		view: { type: String, default: 'overview' },
		taskId: { type: Number, default: null },
	},
	data() {
		return { store, modulesDraft: null, error: null, showEdit: false, showDeckImport: false, deckSyncing: false, showCollectivePicker: false, collectives: [], pickedCollective: null, showFormPicker: false, forms: [], formsLoading: false, pickedForm: null, tableSyncing: false, showReport: false, photosSyncing: false, cospendSyncing: false, showCospendPicker: false, cospendProjects: [], cospendLoading: false, pickedCospend: null }
	},
	computed: {
		project() {
			return store.project && store.project.id === this.id ? store.project : null
		},
		currentView() {
			// Module masqué (lien ou favori ancien) : retour à la synthèse
			return VIEWS[this.view] && !isHidden(this.project, this.view) ? this.view : 'overview'
		},
		viewComponent() {
			return VIEWS[this.currentView]
		},
		canManage() {
			return getters.canManage()
		},
		canEdit() {
			return getters.canEdit()
		},
		/** Liens vers les applications Nextcloud associées au projet */
		appLinks() {
			const p = this.project
			const c = store.config
			return [
				p.matrixUrl && { id: 'element', label: this.t('gestionprojets', 'Salon Element'), href: p.matrixUrl, icon: MatrixIcon },
				p.mattermostUrl && { id: 'mattermost', label: this.t('gestionprojets', 'Canal Mattermost'), href: p.mattermostUrl, icon: PoundIcon },
				p.rocketchatUrl && { id: 'rocketchat', label: this.t('gestionprojets', 'Salon Rocket.Chat'), href: p.rocketchatUrl, icon: RocketIcon },
				p.mapUrl && c.mapsEnabled && { id: 'maps', label: this.t('gestionprojets', 'Carte du projet (Maps)'), href: p.mapUrl, icon: MapIcon },
				p.bookmarksUrl && c.bookmarksEnabled && { id: 'bookmarks', label: this.t('gestionprojets', 'Signets (Bookmarks)'), href: p.bookmarksUrl, icon: BookmarkMultipleIcon },
				p.cospendUrl && c.cospendEnabled && { id: 'cospend', label: this.t('gestionprojets', 'Dépenses (Cospend)'), href: p.cospendUrl, icon: CashMultipleIcon },
				p.photosUrl && c.photosEnabled && { id: 'photos', label: this.t('gestionprojets', 'Album Photos'), href: p.photosUrl, icon: ImageAlbumIcon },
				p.collectiveUrl && c.collectivesEnabled && { id: 'collectives', label: this.t('gestionprojets', 'Documentation (Collectives)'), href: p.collectiveUrl, icon: BookOpenPageVariantIcon },
				p.deckUrl && c.deckEnabled && { id: 'deck', label: this.t('gestionprojets', 'Tableau Deck'), href: p.deckUrl, icon: CardsIcon },
				c.tasksEnabled && c.tasksAppEnabled && { id: 'tasks', label: this.t('gestionprojets', 'Liste dans Tâches'), href: generateUrl('/apps/tasks/'), icon: CheckboxMarkedCircleOutlineIcon },
				c.calendarEnabled && c.calendarAppEnabled && { id: 'calendar', label: this.t('gestionprojets', 'Agenda'), href: this.calendarAppUrl, icon: CalendarMonthIcon },
				p.formUrl && c.formsEnabled && { id: 'form', label: this.t('gestionprojets', 'Formulaire de demandes'), href: p.formUrl, icon: FormSelectIcon },
				p.tableUrl && c.tablesEnabled && { id: 'tables', label: this.t('gestionprojets', 'Table de suivi (Tables)'), href: p.tableUrl, icon: TableLargeIcon },
			].filter(Boolean)
		},
		calendarAppUrl() {
			const p = this.project
			const day = p.startDate && p.startDate > new Date().toISOString().slice(0, 10) ? p.startDate : 'now'
			return generateUrl('/apps/calendar/dayGridMonth/' + day)
		},
		isOwner() {
			return this.project?.ownerId === getCurrentUser()?.uid
		},
		folderUrl() {
			return generateUrl('/apps/files/?dir={dir}&fileid={fileid}', { dir: this.project.folderPath, fileid: this.project.folderId })
		},
		tabs() {
			return [
				{ id: 'overview', label: this.t('gestionprojets', 'Synthèse'), icon: ViewDashboardIcon },
				{ id: 'list', label: this.t('gestionprojets', 'Tâches'), icon: FormatListBulletedIcon },
				{ id: 'meeting', label: this.t('gestionprojets', 'Réunion'), icon: AccountVoiceIcon },
				{ id: 'kanban', label: this.t('gestionprojets', 'Kanban'), icon: ViewColumnIcon },
				{ id: 'gantt', label: this.t('gestionprojets', 'Gantt'), icon: ChartGanttIcon },
				{ id: 'calendar', label: this.t('gestionprojets', 'Calendrier'), icon: CalendarMonthIcon },
				{ id: 'risks', label: this.t('gestionprojets', 'Risques'), icon: ShieldAlertIcon },
				{ id: 'equipment', label: this.t('gestionprojets', 'Équipements'), icon: WrenchIcon },
				{ id: 'files', label: this.t('gestionprojets', 'Fichiers'), icon: PaperclipIcon },
				store.config.notesEnabled && { id: 'notes', label: this.t('gestionprojets', 'Notes'), icon: NoteMultipleIcon },
				(store.config.bookmarksEnabled || store.config.passwordsEnabled) && { id: 'links', label: this.t('gestionprojets', 'Liens et accès'), icon: LinkBoxVariantIcon },
				{ id: 'activity', label: this.t('gestionprojets', 'Historique'), icon: TimelineClockIcon },
				{ id: 'time', label: this.t('gestionprojets', 'Temps'), icon: TimerIcon },
				{ id: 'finance', label: this.t('gestionprojets', 'Finances'), icon: CashMultipleIcon },
				{ id: 'sla', label: this.t('gestionprojets', 'Délais (SLA)'), icon: TimerAlertIcon },
				{ id: 'portal', label: this.t('gestionprojets', 'Portail client'), icon: AccountTieIcon },
				{ id: 'workload', label: this.t('gestionprojets', 'Charge'), icon: ChartBarIcon },
				{ id: 'members', label: this.t('gestionprojets', 'Équipe'), icon: AccountGroupIcon },
				this.canEdit && { id: 'automations', label: this.t('gestionprojets', 'Automatisations'), icon: RobotIcon },
			].filter((tab) => tab && !isHidden(this.project, tab.id))
		},
	},
	watch: {
		showFormPicker(v) {
			if (!v) return
			this.formsLoading = true
			listForms().then((list) => { this.forms = list }).catch(() => showError(this.t('gestionprojets', 'Impossible de lire les formulaires')))
				.finally(() => { this.formsLoading = false })
		},
		showCospendPicker(v) {
			if (!v) return
			this.cospendLoading = true
			listCospendProjects().then((list) => { this.cospendProjects = list }).catch(() => showError(this.t('gestionprojets', 'Impossible de lire les projets Cospend')))
				.finally(() => { this.cospendLoading = false })
		},
		showCollectivePicker(v) {
			if (v) listCollectives().then((list) => { this.collectives = list }).catch(() => showError(this.t('gestionprojets', 'Impossible de lire les collectifs')))
		},
		id: {
			immediate: true,
			handler() {
				this.load()
			},
		},
		taskId: {
			immediate: true,
			handler(v) {
				if (v) actions.openTask(v)
			},
		},
	},
	methods: {
		openModules() {
			this.modulesDraft = [...(this.project.hiddenModules || [])]
		},
		async saveModules() {
			try {
				await actions.updateProject({ hiddenModules: this.modulesDraft })
				this.modulesDraft = null
				if (isHidden(this.project, this.view)) {
					this.$router.replace({ name: 'project', params: { id: this.project.id, view: 'overview' } })
				}
			} catch (e) {
				// message déjà affiché
			}
		},
		formatDate,
		async load() {
			this.error = null
			try {
				await actions.loadProject(this.id)
				if (this.taskId) {
					actions.openTask(this.taskId)
				}
			} catch (e) {
				this.error = errorMessage(e, this.t('gestionprojets', 'Projet introuvable'))
			}
		},
		async createTalk() {
			try {
				await api.createTalkRoom(this.project.id)
				await actions.refreshProject()
				await this.setupTalk()
				showSuccess(this.t('gestionprojets', 'Conversation Talk créée'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		talkToken() {
			return (this.project.talkUrl || '').split('/call/')[1] || null
		},
		async setupTalk() {
			const token = this.talkToken()
			if (!token) return
			await syncParticipants(token, this.project.members)
			if (this.project.talkBotName) {
				await enableBot(token, this.project.talkBotName).catch(() => {})
			}
		},
		async syncTalk() {
			try {
				await this.setupTalk()
				showSuccess(this.t('gestionprojets', 'Conversation Talk synchronisée'))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Synchronisation Talk impossible')))
			}
		},
		async syncPhotos() {
			this.photosSyncing = true
			try {
				const name = await createAlbum(store.project)
				const attachments = await api.listAttachments(store.project.id)
				const added = await addImages(name, attachments)
				store.project = await api.setPhotos(store.project.id, name)
				showSuccess(added === 0
					? this.t('gestionprojets', 'Album « {name} » à jour, partagé avec l\'équipe', { name })
					: this.n('gestionprojets', 'Album « {name} » : {n} image ajoutée, partagé avec l\'équipe', 'Album « {name} » : {n} images ajoutées, partagé avec l\'équipe', added, { name, n: added }))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création de l\'album impossible')))
			} finally {
				this.photosSyncing = false
			}
		},
		async writeTeam() {
			try {
				const recipients = await api.reportRecipients(store.project.id)
				const emails = recipients.filter((r) => r.kind === 'member').map((r) => r.email)
				const link = window.location.origin + generateUrl('/apps/gestionprojets/projects/{id}', { id: store.project.id })
				window.open(composeUrl(emails, projectSubject(store.project), '\n\n—\n' + link), '_blank')
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async createForm() {
			try {
				const form = await createRequestForm(store.project)
				store.project = await api.setForm(store.project.id, form.id, form.hash)
				showSuccess(this.t('gestionprojets', 'Formulaire de demandes créé et partagé avec l\'équipe'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création du formulaire impossible')))
			}
		},
		async linkForm() {
			const f = this.pickedForm
			this.showFormPicker = false
			store.project = await api.setForm(store.project.id, f.id, f.hash)
			this.pickedForm = null
		},
		async unlinkForm() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier le formulaire ? Les nouvelles réponses ne créeront plus de tâches.'))) return
			store.project = await api.setForm(store.project.id, null, null)
		},
		async syncTable() {
			this.tableSyncing = true
			try {
				const { count } = await syncProjectToTable(store.project, getters.tree())
				await actions.refreshProject()
				await actions.loadTasks(store.project.id)
				showSuccess(this.n('gestionprojets', '{n} ligne synchronisée dans Tables', '{n} lignes synchronisées dans Tables', count, { n: count }))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Synchronisation avec Tables impossible')))
			} finally {
				this.tableSyncing = false
			}
		},
		/**
		 * Ajoute l'équipe au projet Cospend (membres et partages) puis l'associe au projet.
		 */
		async attachCospend(cospendId, created) {
			this.cospendSyncing = true
			try {
				const team = await api.getTeam(store.project.id)
				const { members } = await syncCospendTeam(cospendId, team)
				store.project = await api.setCospend(store.project.id, cospendId)
				showSuccess(created
					? this.t('gestionprojets', 'Projet Cospend créé et partagé avec l\'équipe ({n} membres)', { n: team.length })
					: this.n('gestionprojets', 'Projet Cospend associé ({n} membre ajouté)', 'Projet Cospend associé ({n} membres ajoutés)', members, { n: members }))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Association du projet Cospend impossible')))
			} finally {
				this.cospendSyncing = false
			}
		},
		async createCospend() {
			let id
			try {
				id = await createCospendProject(store.project, store.config.currency)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création du projet Cospend impossible')))
				return
			}
			await this.attachCospend(id, true)
		},
		async linkCospend() {
			const p = this.pickedCospend
			this.showCospendPicker = false
			this.pickedCospend = null
			await this.attachCospend(p.id, false)
		},
		async createMap() {
			try {
				store.project = await api.createMap(store.project.id)
				showSuccess(this.t('gestionprojets', 'Carte du projet créée : l\'équipe la retrouve dans « Mes cartes » de Maps'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création de la carte impossible')))
			}
		},
		async unlinkMap() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier la carte ? Son dossier reste dans le dossier du projet.'))) return
			store.project = await api.unlinkMap(store.project.id)
		},
		async syncCospend() {
			this.cospendSyncing = true
			try {
				const { members, shares } = await syncCospendTeam(store.project.cospendProjectId, await api.getTeam(store.project.id))
				showSuccess(members || shares
					? this.t('gestionprojets', 'Cospend : {m} membre(s) et {s} partage(s) ajoutés', { m: members, s: shares })
					: this.t('gestionprojets', 'Cospend : l\'équipe est déjà à jour'))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Synchronisation avec Cospend impossible')))
			} finally {
				this.cospendSyncing = false
			}
		},
		async unlinkCospend() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier le projet Cospend ? Ses dépenses ne seront plus comptées dans le coût du projet. Il n\'est pas supprimé.'))) return
			store.project = await api.setCospend(store.project.id, null)
			actions.touch()
		},
		async createCollective() {
			try {
				const c = await createForProject(store.project, store.config.collectivesPages || [])
				store.project = await api.setCollective(store.project.id, c.id, collectivePath(c))
				showSuccess(this.t('gestionprojets', 'Espace de documentation créé et partagé avec l\'équipe'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création du collectif impossible')))
			}
		},
		async linkCollective() {
			const c = this.pickedCollective
			this.showCollectivePicker = false
			store.project = await api.setCollective(store.project.id, c.id, collectivePath(c))
			this.pickedCollective = null
		},
		async openStatusPage() {
			try {
				const { url } = await api.collectiveStatusPage(store.project.id)
				window.open(url, '_blank')
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Mise à jour de la page de suivi impossible')))
			}
		},
		async unlinkCollective() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier le collectif ? Il n\'est pas supprimé.'))) return
			store.project = await api.setCollective(store.project.id, null, null)
		},
		async syncDeck() {
			this.deckSyncing = true
			const toast = showSuccess(this.t('gestionprojets', 'Synchronisation avec Deck…'), { timeout: -1 })
			try {
				const { count } = await syncProject(store.project, store.tasks)
				await actions.refreshProject()
				await actions.loadTasks(store.project.id)
				showSuccess(this.n('gestionprojets', '{n} carte synchronisée avec Deck', '{n} cartes synchronisées avec Deck', count, { n: count }))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Synchronisation avec Deck impossible')))
			} finally {
				toast.hideToast()
				this.deckSyncing = false
			}
		},
		async onDeckImported() {
			this.showDeckImport = false
			await actions.loadProject(store.project.id)
			actions.touch()
		},
		async createMatrix() {
			try {
				store.project = await api.setupMatrix(this.project.id)
				showSuccess(this.t('gestionprojets', 'Salon Element créé, les membres y ont été invités'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async linkMatrix() {
			const room = window.prompt(this.t('gestionprojets', 'Identifiant (!abc:serveur) ou alias (#salon:serveur) du salon Element :'))
			if (!room) return
			try {
				store.project = await api.setupMatrix(this.project.id, room.trim())
				showSuccess(this.t('gestionprojets', 'Salon Element associé'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async addWidget() {
			try {
				store.project = await api.addMatrixWidget(this.project.id)
				showSuccess(this.t('gestionprojets', 'Widget épinglé en haut du salon Element'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async copyWidget() {
			const cmd = '/addwidget ' + this.project.widgetUrl
			try {
				await navigator.clipboard.writeText(cmd)
				showSuccess(this.t('gestionprojets', 'Commande copiée : collez-la dans n\'importe quel salon Element pour y ajouter le widget du projet'))
			} catch (e) {
				window.prompt(this.t('gestionprojets', 'Commande à coller dans un salon Element'), cmd)
			}
		},
		async regenerateWidget() {
			if (!window.confirm(this.t('gestionprojets', 'Les widgets utilisant l\'ancien lien cesseront de fonctionner (le salon associé est mis à jour automatiquement). Continuer ?'))) return
			try {
				store.project = await api.regenerateWidget(this.project.id)
				showSuccess(this.t('gestionprojets', 'Nouveau lien de widget généré'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async unlinkMatrix() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier le salon Element ? Le salon n\'est pas supprimé, mais les événements n\'y seront plus publiés.'))) return
			store.project = await api.unlinkMatrix(this.project.id)
		},
		async createMattermost() {
			const linked = !!this.project.mattermostChannelId
			try {
				store.project = await api.setupMattermost(this.project.id)
				showSuccess(linked
					? this.t('gestionprojets', 'Membres du projet ajoutés au canal Mattermost')
					: this.t('gestionprojets', 'Canal Mattermost créé, les membres y ont été ajoutés'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async linkMattermost() {
			const channel = window.prompt(this.t('gestionprojets', 'Adresse du canal Mattermost (https://…/equipe/channels/nom) ou son nom :'))
			if (!channel) return
			try {
				store.project = await api.setupMattermost(this.project.id, channel.trim())
				showSuccess(this.t('gestionprojets', 'Canal Mattermost associé'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async unlinkMattermost() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier le canal Mattermost ? Le canal n\'est pas supprimé, mais les événements n\'y seront plus publiés.'))) return
			store.project = await api.unlinkMattermost(this.project.id)
		},
		async createRocketchat() {
			const linked = !!this.project.rocketchatRoomId
			try {
				store.project = await api.setupRocketchat(this.project.id)
				showSuccess(linked
					? this.t('gestionprojets', 'Membres du projet invités dans le salon Rocket.Chat')
					: this.t('gestionprojets', 'Salon Rocket.Chat créé, les membres y ont été invités'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async linkRocketchat() {
			const room = window.prompt(this.t('gestionprojets', 'Adresse du salon Rocket.Chat (https://…/group/nom ou /channel/nom) ou son nom :'))
			if (!room) return
			try {
				store.project = await api.setupRocketchat(this.project.id, room.trim())
				showSuccess(this.t('gestionprojets', 'Salon Rocket.Chat associé'))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async unlinkRocketchat() {
			if (!window.confirm(this.t('gestionprojets', 'Dissocier le salon Rocket.Chat ? Le salon n\'est pas supprimé, mais les événements n\'y seront plus publiés.'))) return
			store.project = await api.unlinkRocketchat(this.project.id)
		},
		async copyCalendar() {
			try {
				await navigator.clipboard.writeText(this.project.calendarUrl)
				showSuccess(this.t('gestionprojets', 'Lien copié : ajoutez-le dans Agenda → « Nouvel abonnement depuis un lien »'))
			} catch (e) {
				window.prompt(this.t('gestionprojets', 'Lien d\'abonnement'), this.project.calendarUrl)
			}
		},
		async toggleArchive() {
			await actions.updateProject({ archived: !this.project.archived })
			actions.loadProjects()
		},
		async duplicate() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du nouveau projet'), this.project.name + ' (copie)')
			if (!name) return
			const shift = Number(window.prompt(this.t('gestionprojets', 'Décaler toutes les dates de combien de jours ?'), '0') || 0)
			try {
				const copy = await api.duplicateProject(this.project.id, name, shift)
				await actions.loadProjects()
				this.$router.push({ name: 'project', params: { id: copy.id } })
				showSuccess(this.t('gestionprojets', 'Projet dupliqué'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async saveTemplate() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du modèle'), this.t('gestionprojets', 'Modèle — {name}', { name: this.project.name }))
			if (!name) return
			try {
				const tpl = await api.saveAsTemplate(this.project.id, name)
				showSuccess(this.t('gestionprojets', 'Modèle « {name} » enregistré : il est proposé dans « Nouveau projet ».', { name: tpl.name }))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove() {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer définitivement le projet « {name} » et toutes ses tâches ? Les fichiers restent dans Nextcloud Files.', { name: this.project.name }))) {
				return
			}
			await actions.deleteProject(this.project.id)
			this.$router.push({ name: 'home' })
		},
		exportUrl(format) {
			return generateUrl('/apps/gestionprojets/api/v1/projects/{id}/export?format={format}', { id: this.project.id, format })
		},
		async importPlanning(event) {
			const file = event.target.files[0]
			event.target.value = ''
			if (!file) return
			const form = new FormData()
			form.append('file', file)
			try {
				const r = await api.importPlanningFile(this.project.id, form)
				const kind = { msproject: 'MS Project', excel: 'Excel', csv: 'CSV' }[r.format] || r.format
				showSuccess(this.n('gestionprojets', '{kind} : {n} tâche importée', '{kind} : {n} tâches importées', r.created, { kind, n: r.created })
					+ (r.dependencies ? ' · ' + this.n('gestionprojets', '{n} dépendance', '{n} dépendances', r.dependencies, { n: r.dependencies }) : '')
					+ (r.skipped ? ' · ' + this.n('gestionprojets', '{n} lien ignoré', '{n} liens ignorés', r.skipped, { n: r.skipped }) : ''))
				await actions.loadProject(this.project.id)
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		exportCsv() {
			const rows = [['ID', 'WBS', 'Titre', 'Type', 'Statut', 'Priorité', 'Début', 'Fin', 'Avancement %', 'Charge estimée (h)', 'Temps passé (h)', 'Affectés']]
			const counters = []
			for (const { task, level } of getters.tree()) {
				counters.length = level + 1
				counters[level] = (counters[level] || 0) + 1
				rows.push([
					task.id, counters.join('.'), task.title, task.type, statusOf(task.status).label, priorityOf(task.priority).label,
					task.startDate || '', task.endDate || '', task.progress, task.estimatedHours ?? '', task.spentHours,
					task.assignees.map((a) => a.resource?.displayName).filter(Boolean).join(', '),
				])
			}
			const csv = rows.map((r) => r.map((v) => '"' + String(v ?? '').replace(/"/g, '""') + '"').join(';')).join('\r\n')
			const blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' })
			const a = document.createElement('a')
			a.href = URL.createObjectURL(blob)
			a.download = this.project.name.replace(/[^\w\- ]+/g, '_') + '.csv'
			a.click()
			setTimeout(() => URL.revokeObjectURL(a.href), 1000)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-project {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;

	&__header {
		flex: 0 0 auto;
		display: flex;
		align-items: center;
		gap: 12px;
		padding: 12px 16px 8px 56px;
		flex-wrap: wrap;
	}

	&__color {
		width: 12px;
		align-self: stretch;
		border-radius: 6px;
	}

	&__title {
		flex: 1 1 300px;
		min-width: 0;

		h2 {
			margin: 0;
			font-size: 22px;
			font-weight: bold;
			white-space: nowrap;
			overflow: hidden;
			text-overflow: ellipsis;
		}
	}

	&__meta {
		display: flex;
		gap: 12px;
		align-items: center;
		flex-wrap: wrap;
		margin-top: 4px;
		font-size: 13px;
	}

	&__actions {
		display: flex;
		gap: 8px;
		align-items: center;
	}

	&__body {
		flex: 1 1 auto;
		min-height: 0;
		overflow: auto;
		padding: 16px;
	}
}

.gp-inline-icon {
	display: inline-flex;
	vertical-align: text-bottom;
}

.gp-tabs {
	flex: 0 0 auto;
	display: flex;
	gap: 4px;
	padding: 0 16px;
	border-bottom: 1px solid var(--color-border);
	overflow-x: auto;
	scrollbar-width: thin;
}

.gp-tab {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 10px 12px;
	color: var(--color-text-maxcontrast);
	border-bottom: 3px solid transparent;
	white-space: nowrap;
	font-weight: 500;

	&:hover {
		color: var(--color-main-text);
		background: var(--color-background-hover);
		border-radius: var(--border-radius) var(--border-radius) 0 0;
	}

	&--active {
		color: var(--color-main-text);
		border-bottom-color: var(--color-primary-element);
	}
}

.gp-loading {
	display: flex;
	justify-content: center;
	padding-top: 20vh;
}
</style>
