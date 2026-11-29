<template>
	<div>
		<p class="gp-muted">
			{{ t('gestionprojets', 'Charge des ressources sur les tâches de ce projet (la vue « Plan de charge » de la navigation couvre tous les projets).') }}
		</p>
		<WorkloadGrid :key="version" :project-id="projectId" />
		<LevelingPanel :project-id="projectId" @applied="onApplied" />
	</div>
</template>

<script>
import WorkloadGrid from '../WorkloadGrid.vue'
import LevelingPanel from '../LevelingPanel.vue'
import { store, actions } from '../../store/index.js'

export default {
	name: 'ProjectWorkload',
	components: { WorkloadGrid, LevelingPanel },
	data() {
		return { version: 0 }
	},
	methods: {
		onApplied() {
			this.version++
			actions.loadTasks(this.projectId).catch(() => {})
		},
	},
	computed: {
		projectId() {
			return store.project.id
		},
	},
}
</script>
