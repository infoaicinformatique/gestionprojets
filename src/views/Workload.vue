<template>
	<div class="gp-page">
		<div class="gp-page__header">
			<h2>{{ t('gestionprojets', 'Plan de charge') }}</h2>
		</div>
		<p class="gp-muted">
			{{ t('gestionprojets', 'Taux d\'occupation de chaque ressource tous projets confondus, calculé à partir des affectations, de la charge estimée restante et des capacités. Cliquez sur une ressource pour voir le détail de ses tâches.') }}
		</p>
		<WorkloadGrid />
	</div>
</template>

<script>
import WorkloadGrid from '../components/WorkloadGrid.vue'

export default {
	name: 'Workload',
	components: { WorkloadGrid },
}
</script>
