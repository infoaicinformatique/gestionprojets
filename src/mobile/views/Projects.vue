<template>
	<div class="m-page">
		<input v-model="search"
			type="search"
			class="m-search"
			:placeholder="t('gestionprojets', 'Rechercher un projet')">
		<div v-if="!state.projectsLoaded" class="m-empty">
			…
		</div>
		<div v-else-if="!filtered.length" class="m-empty">
			<span class="m-empty__icon">📁</span>
			{{ t('gestionprojets', 'Aucun projet') }}
		</div>
		<ul v-else class="m-list">
			<li v-for="p in filtered" :key="p.id" class="m-row" @click="$router.push('/project/' + p.id)">
				<span class="m-row__bar" :style="{ background: p.color || 'var(--color-primary-element)' }" />
				<div class="m-row__main">
					<span class="m-row__title">{{ p.name }}</span>
					<span class="m-row__sub">
						<template v-if="p.stats">
							{{ n('gestionprojets', '{n} tâche', '{n} tâches', p.stats.total, { n: p.stats.total }) }}
							<span v-if="p.stats.overdue" class="m-overdue"> · {{ n('gestionprojets', '{n} en retard', '{n} en retard', p.stats.overdue, { n: p.stats.overdue }) }}</span>
						</template>
					</span>
					<span class="m-progress"><span :style="{ width: (p.progress || 0) + '%', background: p.color || 'var(--color-primary-element)' }" /></span>
				</div>
				<span class="m-proj__right">
					<span v-if="weather(p)" class="m-proj__weather" :title="weather(p).label">{{ weather(p).icon }}</span>
					<span class="m-small m-muted">{{ p.progress || 0 }} %</span>
				</span>
			</li>
		</ul>
	</div>
</template>

<script>
import { state, loadProjects } from '../state.js'
import { weatherOf } from '../../utils/weather.js'

export default {
	name: 'Projects',
	data() {
		return { state, search: '' }
	},
	computed: {
		filtered() {
			const q = this.search.trim().toLowerCase()
			return [...state.projects]
				.filter((p) => !q || (p.name || '').toLowerCase().includes(q) || (p.code || '').toLowerCase().includes(q))
				.sort((a, b) => (a.name || '').localeCompare(b.name || ''))
		},
	},
	activated() {
		loadProjects(true)
	},
	methods: {
		weather(p) {
			return p.weather ? weatherOf(p.weather.weather) : null
		},
	},
}
</script>

<style scoped>
.m-proj__right {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	gap: 2px;
}

.m-proj__weather {
	font-size: 22px;
}
</style>
