<template>
	<NcAppNavigationItem :name="project.name"
		:to="{ name: 'project', params: { id: project.id } }"
		:class="{ active: current }"
		:force-menu="false">
		<template #icon>
			<NcAppNavigationIconBullet :color="project.color.replace('#', '')" />
		</template>
		<template #counter>
			<NcCounterBubble v-if="project.stats && project.stats.overdue" type="highlighted" :count="project.stats.overdue" />
		</template>
		<template v-if="!locked" #actions>
			<NcActionButton :disabled="!canUp" :close-after-click="true" @click="$emit('move', -1)">
				<template #icon>
					<ArrowUpIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Monter') }}
			</NcActionButton>
			<NcActionButton :disabled="!canDown" :close-after-click="true" @click="$emit('move', 1)">
				<template #icon>
					<ArrowDownIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Descendre') }}
			</NcActionButton>
			<NcActionSeparator v-if="targets.length || folderKey" />
			<NcActionCaption v-if="targets.length" :name="t('gestionprojets', 'Ranger dans un dossier')" />
			<NcActionButton v-for="f in targets"
				:key="f.key"
				:close-after-click="true"
				@click="$emit('folder', f.key)">
				<template #icon>
					<FolderAccountIcon v-if="f.shared" :size="20" />
					<FolderIcon v-else :size="20" />
				</template>
				{{ f.shared ? t('gestionprojets', '{name} (équipe)', { name: f.name }) : f.name }}
			</NcActionButton>
			<NcActionButton v-if="folderKey" :close-after-click="true" @click="$emit('folder', null)">
				<template #icon>
					<FolderRemoveIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Sortir du dossier') }}
			</NcActionButton>
		</template>
	</NcAppNavigationItem>
</template>

<script>
import { NcActionButton, NcActionCaption, NcActionSeparator, NcAppNavigationIconBullet, NcAppNavigationItem, NcCounterBubble } from '@nextcloud/vue'
import ArrowUpIcon from 'vue-material-design-icons/ArrowUp.vue'
import ArrowDownIcon from 'vue-material-design-icons/ArrowDown.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import FolderRemoveIcon from 'vue-material-design-icons/FolderRemove.vue'
import FolderAccountIcon from 'vue-material-design-icons/FolderAccount.vue'

/** Projet dans la barre latérale, avec ses actions de classement (monter, descendre, ranger dans un dossier personnel ou d'équipe). */
export default {
	name: 'ProjectNavItem',
	components: { NcActionButton, NcActionCaption, NcActionSeparator, NcAppNavigationIconBullet, NcAppNavigationItem, NcCounterBubble, ArrowUpIcon, ArrowDownIcon, FolderIcon, FolderRemoveIcon, FolderAccountIcon },
	props: {
		project: { type: Object, required: true },
		current: { type: Boolean, default: false },
		canUp: { type: Boolean, default: false },
		canDown: { type: Boolean, default: false },
		/** Dossiers où ranger le projet : [{ key: 'folder:id' | 'shared:id', name, shared }] */
		folders: { type: Array, default: () => [] },
		/** Dossier actuel (même forme de clé), null hors dossier */
		folderKey: { type: String, default: null },
		/** Projet d'un dossier d'équipe que l'utilisateur ne peut pas gérer : pas d'actions de classement */
		locked: { type: Boolean, default: false },
	},
	emits: ['move', 'folder'],
	computed: {
		targets() {
			return this.folders.filter((f) => f.key !== this.folderKey)
		},
	},
}
</script>
