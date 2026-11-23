<template>
	<div class="gp-files">
		<div class="gp-files__head">
			<p class="gp-muted">
				{{ t('gestionprojets', 'Toutes les pièces jointes du projet et de ses tâches.') }}
				<template v-if="project.folderPath">
					{{ t('gestionprojets', 'Dossier Nextcloud :') }}
					<a :href="folderUrl" target="_blank"><strong>{{ project.folderPath }}</strong></a>
				</template>
			</p>
		</div>
		<AttachmentList :project-id="project.id" :show-task="true" />
	</div>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import AttachmentList from '../AttachmentList.vue'
import { store } from '../../store/index.js'

export default {
	name: 'ProjectFiles',
	components: { AttachmentList },
	computed: {
		project() {
			return store.project
		},
		folderUrl() {
			return generateUrl('/apps/files/?dir={dir}', { dir: this.project.folderPath })
		},
	},
}
</script>

<style scoped>
.gp-files {
	max-width: 900px;
}
</style>
