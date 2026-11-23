<template>
	<div>
		<p class="gp-muted">
			{{ t('gestionprojets', 'Charge des ressources sur les tâches de ce projet (la vue « Plan de charge » de la navigation couvre tous les projets).') }}
		</p>
		<WorkloadGrid :project-id="projectId" />
	</div>
</template>

<script>
import WorkloadGrid from '../WorkloadGrid.vue'
import { store } from '../../store/index.js'

export default {
	name: 'ProjectWorkload',
	components: { WorkloadGrid },
	computed: {
		projectId() {
			return store.project.id
		},
	},
}
</script>
