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
		<template #actions>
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
			<NcActionSeparator v-if="folders.length || folderId" />
			<NcActionCaption v-if="folders.length" :name="t('gestionprojets', 'Ranger dans un dossier')" />
			<NcActionButton v-for="f in folders.filter((x) => x.id !== folderId)"
				:key="f.id"
				:close-after-click="true"
				@click="$emit('folder', f.id)">
				<template #icon>
					<FolderIcon :size="20" />
				</template>
				{{ f.name }}
			</NcActionButton>
			<NcActionButton v-if="folderId" :close-after-click="true" @click="$emit('folder', null)">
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

/** Projet dans la barre latérale, avec ses actions de classement (monter, descendre, ranger dans un dossier). */
export default {
	name: 'ProjectNavItem',
	components: { NcActionButton, NcActionCaption, NcActionSeparator, NcAppNavigationIconBullet, NcAppNavigationItem, NcCounterBubble, ArrowUpIcon, ArrowDownIcon, FolderIcon, FolderRemoveIcon },
	props: {
		project: { type: Object, required: true },
		current: { type: Boolean, default: false },
		canUp: { type: Boolean, default: false },
		canDown: { type: Boolean, default: false },
		folders: { type: Array, default: () => [] },
		folderId: { type: String, default: null },
	},
	emits: ['move', 'folder'],
}
</script>
