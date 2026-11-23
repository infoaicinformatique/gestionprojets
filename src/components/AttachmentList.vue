<template>
	<div class="gp-attachments"
		:class="{ 'gp-attachments--drop': dragOver }"
		@dragover.prevent="canEdit && (dragOver = true)"
		@dragleave.prevent="dragOver = false"
		@drop.prevent="onDrop">
		<div v-if="canEdit" class="gp-toolbar">
			<NcButton type="primary" :disabled="uploading" @click="$refs.file.click()">
				<template #icon>
					<UploadIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Téléverser') }}
			</NcButton>
			<NcButton :disabled="uploading" @click="pickFromFiles">
				<template #icon>
					<FolderIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Depuis Fichiers') }}
			</NcButton>
			<NcButton v-if="store.config.textEnabled" :disabled="uploading" @click="showDocument = true">
				<template #icon>
					<FileDocumentPlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouveau document') }}
			</NcButton>
			<span class="gp-spacer" />
			<div v-if="!compact && images.length" class="gp-viewmode" role="group">
				<NcButton :type="mode === 'list' ? 'primary' : 'tertiary'" :aria-label="t('gestionprojets', 'Liste')" @click="mode = 'list'">
					<template #icon>
						<FormatListBulletedIcon :size="18" />
					</template>
				</NcButton>
				<NcButton :type="mode === 'gallery' ? 'primary' : 'tertiary'" :aria-label="t('gestionprojets', 'Galerie')" @click="mode = 'gallery'">
					<template #icon>
						<ImageMultipleIcon :size="18" />
					</template>
				</NcButton>
			</div>
			<span v-if="uploading" class="gp-muted">{{ t('gestionprojets', 'Envoi… {p} %', { p: progress }) }}</span>
			<input ref="file"
				type="file"
				multiple
				hidden
				@change="onFileInput">
		</div>
		<DocumentModal v-if="showDocument"
			:project-id="projectId"
			:task-id="taskId"
			@created="(d) => { items.unshift(d); changed() }"
			@close="showDocument = false" />
		<p v-if="canEdit && !compact" class="gp-muted gp-attachments__hint">
			{{ t('gestionprojets', 'Glissez-déposez des fichiers ici. Ils sont enregistrés dans le dossier du projet, partagé avec l\'équipe.') }}
		</p>

		<div v-if="loading" class="gp-center">
			<NcLoadingIcon />
		</div>
		<p v-else-if="!items.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucune pièce jointe') }}
		</p>
		<div v-else-if="mode === 'gallery'" class="gp-gallery">
			<button v-for="a in images"
				:key="a.id"
				class="gp-gallery__item"
				:title="a.fileName"
				@click="open(a, $event)">
				<img :src="thumb(a)" :alt="a.fileName" loading="lazy">
				<span class="gp-gallery__name">{{ a.fileName }}</span>
			</button>
		</div>
		<ul v-else class="gp-attachments__list">
			<li v-for="a in items" :key="a.id" class="gp-att">
				<img v-if="a.previewUrl && !broken[a.id]"
					:src="a.previewUrl"
					class="gp-att__thumb"
					alt=""
					@error="$set(broken, a.id, true)">
				<span v-else class="gp-att__thumb gp-att__thumb--icon">
					<FileIcon :size="28" />
				</span>
				<div class="gp-att__info">
					<a :href="a.filesUrl || a.downloadUrl"
						target="_blank"
						class="gp-att__name"
						:title="a.path || a.fileName"
						@click="open(a, $event)">{{ a.fileName }}</a>
					<span class="gp-muted">
						{{ formatSize(a.size) }} · {{ a.addedByDisplayName }} · {{ relativeTime(a.createdAt) }}
						<template v-if="showTask && a.taskId && taskTitle(a.taskId)">
							· <a href="#" @click.prevent="openTask(a.taskId)">{{ taskTitle(a.taskId) }}</a>
						</template>
						<template v-if="a.mode === 'link'"> · {{ t('gestionprojets', 'lié') }}</template>
					</span>
				</div>
				<NcActions>
					<NcActionLink :href="a.downloadUrl" :download="a.fileName">
						<template #icon>
							<DownloadIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Télécharger') }}
					</NcActionLink>
					<NcActionLink v-if="a.filesUrl" :href="a.filesUrl" target="_blank">
						<template #icon>
							<FolderIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Ouvrir dans Fichiers') }}
					</NcActionLink>
					<NcActionButton v-if="canEdit" :close-after-click="true" @click="remove(a, false)">
						<template #icon>
							<LinkOffIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Détacher') }}
					</NcActionButton>
					<NcActionButton v-if="canEdit && a.mode === 'upload'" :close-after-click="true" @click="remove(a, true)">
						<template #icon>
							<DeleteIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Supprimer le fichier') }}
					</NcActionButton>
				</NcActions>
			</li>
		</ul>
	</div>
</template>

<script>
import { NcActionButton, NcActionLink, NcActions, NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { getFilePickerBuilder, showError, showSuccess } from '@nextcloud/dialogs'
import UploadIcon from 'vue-material-design-icons/Upload.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import FileIcon from 'vue-material-design-icons/File.vue'
import DownloadIcon from 'vue-material-design-icons/Download.vue'
import LinkOffIcon from 'vue-material-design-icons/LinkOff.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { api, errorMessage } from '../services/api.js'
import { store, getters, actions } from '../store/index.js'
import { canOpen, openInViewer } from '../services/viewer.js'
import DocumentModal from './DocumentModal.vue'
import FileDocumentPlusIcon from 'vue-material-design-icons/FileDocumentPlus.vue'
import ImageMultipleIcon from 'vue-material-design-icons/ImageMultiple.vue'
import FormatListBulletedIcon from 'vue-material-design-icons/FormatListBulleted.vue'
import { formatSize, relativeTime } from '../utils/dates.js'

export default {
	name: 'AttachmentList',
	components: {
		NcActionButton, NcActionLink, NcActions, NcButton, NcLoadingIcon,
		UploadIcon, FolderIcon, FileIcon, DownloadIcon, LinkOffIcon, DeleteIcon, DocumentModal, FileDocumentPlusIcon, ImageMultipleIcon, FormatListBulletedIcon,
	},
	props: {
		projectId: { type: Number, required: true },
		taskId: { type: Number, default: null },
		showTask: { type: Boolean, default: false },
		compact: { type: Boolean, default: false },
	},
	data() {
		return { store, items: [], loading: true, uploading: false, progress: 0, dragOver: false, broken: {}, showDocument: false, mode: 'list' }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		images() {
			return this.items.filter((a) => (a.mimetype || '').startsWith('image/') && a.previewUrl)
		},
	},
	watch: {
		taskId() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatSize,
		relativeTime,
		/**
		 * Ouvre la pièce jointe dans la visionneuse de Nextcloud (images, PDF, vidéos, documents Text…).
		 */
		open(a, evt) {
			if (canOpen(a)) {
				evt?.preventDefault()
				openInViewer(a)
			} else if (evt?.currentTarget?.tagName === 'BUTTON') {
				window.open(a.filesUrl || a.downloadUrl, '_blank')
			}
		},
		thumb(a) {
			return a.previewUrl.replace('x=128&y=128', 'x=320&y=320')
		},
		taskTitle(id) {
			return getters.taskById(id)?.title
		},
		openTask(id) {
			actions.openTask(id)
		},
		async load() {
			this.loading = true
			try {
				this.items = await api.listAttachments(this.projectId, this.taskId)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		onFileInput(e) {
			this.upload([...e.target.files])
			e.target.value = ''
		},
		onDrop(e) {
			this.dragOver = false
			if (!this.canEdit) return
			const files = [...(e.dataTransfer?.files || [])]
			if (files.length) this.upload(files)
		},
		async upload(files) {
			if (!files.length) return
			this.uploading = true
			this.progress = 0
			try {
				const added = await api.uploadAttachments(this.projectId, this.taskId, files, (evt) => {
					if (evt.total) this.progress = Math.round(evt.loaded / evt.total * 100)
				})
				this.items = [...added, ...this.items]
				showSuccess(this.n('gestionprojets', '{n} fichier ajouté', '{n} fichiers ajoutés', added.length, { n: added.length }))
				this.changed()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Échec du téléversement')))
			} finally {
				this.uploading = false
			}
		},
		async pickFromFiles() {
			let paths
			try {
				paths = await getFilePickerBuilder(this.t('gestionprojets', 'Joindre des fichiers'))
					.setMultiSelect(true)
					.allowDirectories(false)
					.build()
					.pick()
			} catch (e) {
				return // annulé
			}
			for (const path of [].concat(paths)) {
				try {
					const a = await api.linkAttachment(this.projectId, this.taskId, path)
					this.items.unshift(a)
				} catch (e) {
					showError(errorMessage(e))
				}
			}
			this.changed()
		},
		async remove(a, deleteFile) {
			if (deleteFile && !window.confirm(this.t('gestionprojets', 'Supprimer définitivement « {name} » de Nextcloud Files ?', { name: a.fileName }))) {
				return
			}
			try {
				await api.deleteAttachment(a.id, deleteFile)
				this.items = this.items.filter((x) => x.id !== a.id)
				this.changed()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		changed() {
			const task = this.taskId && getters.taskById(this.taskId)
			if (task) task.attachmentCount = this.items.length
			actions.touch()
		},
	},
}
</script>

<style scoped lang="scss">
.gp-attachments {
	border-radius: var(--border-radius-large);
	transition: background .15s;

	&--drop {
		background: var(--color-primary-element-light);
		outline: 2px dashed var(--color-primary-element);
	}

	&__hint {
		font-size: 12px;
		margin: -4px 0 8px;
	}

	&__list {
		display: flex;
		flex-direction: column;
	}
}

.gp-att {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 6px 4px;
	border-bottom: 1px solid var(--color-border);

	&__thumb {
		width: 40px;
		height: 40px;
		object-fit: cover;
		border-radius: var(--border-radius);
		flex-shrink: 0;

		&--icon {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			background: var(--color-background-dark);
		}
	}

	&__info {
		flex: 1;
		min-width: 0;
		display: flex;
		flex-direction: column;

		.gp-muted {
			font-size: 12px;
		}
	}

	&__name {
		font-weight: 600;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;

		&:hover {
			text-decoration: underline;
		}
	}
}

.gp-spacer {
	flex: 1;
}

.gp-viewmode {
	display: flex;
	gap: 2px;
}

.gp-gallery {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
	gap: 10px;

	&__item {
		position: relative;
		padding: 0;
		margin: 0;
		border: none;
		border-radius: var(--border-radius-large);
		overflow: hidden;
		aspect-ratio: 1;
		cursor: zoom-in;
		background: var(--color-background-dark);

		img {
			width: 100%;
			height: 100%;
			object-fit: cover;
			transition: transform .2s;
		}

		&:hover img {
			transform: scale(1.04);
		}
	}

	&__name {
		position: absolute;
		inset: auto 0 0 0;
		padding: 4px 8px;
		font-size: 12px;
		color: #fff;
		background: linear-gradient(transparent, rgba(0, 0, 0, .6));
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
		text-align: left;
	}
}

.gp-center {
	display: flex;
	justify-content: center;
	padding: 16px;
}
</style>
