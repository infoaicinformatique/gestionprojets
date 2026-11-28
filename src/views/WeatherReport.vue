<template>
	<div class="gp-page gp-wreport">
		<div class="gp-wreport__head">
			<h2>{{ t('gestionprojets', 'Météo des projets') }}</h2>
			<span v-if="report" class="gp-muted">{{ t('gestionprojets', 'Semaine {w}', { w: report.week.slice(6) }) }}</span>
		</div>
		<div v-if="!report" class="gp-loading">
			<NcLoadingIcon :size="32" />
		</div>
		<template v-else>
			<div class="gp-wreport__counts">
				<div v-for="w in weathers" :key="w.id" class="gp-card gp-wreport__count" :style="{ '--wc': w.color }">
					<span class="gp-wreport__big">{{ w.icon }}</span>
					<strong>{{ report.counts[w.id] }}</strong>
					<span class="gp-muted gp-small">{{ w.label }}</span>
				</div>
				<div class="gp-card gp-wreport__count" style="--wc: #8a8a8a">
					<span class="gp-wreport__big">❔</span>
					<strong>{{ report.missing }}</strong>
					<span class="gp-muted gp-small">{{ t('gestionprojets', 'Sans météo cette semaine') }}</span>
				</div>
			</div>

			<div class="gp-wreport__list">
				<router-link v-for="p in report.projects"
					:key="p.id"
					:to="{ name: 'project', params: { id: p.id } }"
					class="gp-card gp-wreport__project"
					:style="{ '--pc': p.color, '--wc': p.weather ? color(p.weather.weather) : '#8a8a8a' }">
					<span class="gp-wreport__icon" :class="{ stale: p.weather && !p.weather.current }">
						{{ p.weather ? icon(p.weather.weather) : '❔' }}
					</span>
					<div class="gp-wreport__body">
						<div class="gp-wreport__title">
							<strong>{{ p.name }}</strong>
							<span v-if="p.weather && p.weather.trend > 0" class="up" :title="t('gestionprojets', 'En amélioration')">↗ {{ icon(p.weather.previous) }}</span>
							<span v-else-if="p.weather && p.weather.trend < 0" class="down" :title="t('gestionprojets', 'En dégradation')">↘ {{ icon(p.weather.previous) }}</span>
							<span class="gp-muted gp-small">{{ p.owner }}</span>
						</div>
						<p v-if="p.weather && p.weather.comment" class="gp-wreport__comment">
							« {{ p.weather.comment }} »
						</p>
						<p v-if="p.weather && !p.weather.current" class="gp-muted gp-small">
							{{ t('gestionprojets', 'Dernière météo : semaine {w}', { w: p.weather.week.slice(6) }) }}
						</p>
						<div class="gp-wreport__facts gp-small">
							<ProgressBar :value="p.progress" :color="p.color" />
							<span :class="{ 'gp-overdue': p.overdue }">{{ n('gestionprojets', '{n} en retard', '{n} en retard', p.overdue, { n: p.overdue }) }}</span>
							<span v-if="p.blocked">{{ n('gestionprojets', '{n} bloquée', '{n} bloquées', p.blocked, { n: p.blocked }) }}</span>
							<span v-if="p.endDate">{{ t('gestionprojets', 'Fin : {d}', { d: formatDate(p.endDate) }) }}</span>
						</div>
					</div>
				</router-link>
			</div>
		</template>
	</div>
</template>

<script>
import { NcLoadingIcon } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import ProgressBar from '../components/ProgressBar.vue'
import { api, errorMessage } from '../services/api.js'
import { formatDate } from '../utils/dates.js'
import { WEATHERS, weatherOf } from '../utils/weather.js'

export default {
	name: 'WeatherReport',
	components: { NcLoadingIcon, ProgressBar },
	data() {
		return { report: null, weathers: WEATHERS }
	},
	async created() {
		try {
			this.report = await api.weatherReport()
		} catch (e) {
			showError(errorMessage(e))
		}
	},
	methods: {
		formatDate,
		icon(id) {
			return weatherOf(id)?.icon || ''
		},
		color(id) {
			return weatherOf(id)?.color || '#8a8a8a'
		},
	},
}
</script>

<style scoped lang="scss">
.gp-wreport {
	padding: 16px 16px 16px 56px;
	display: flex;
	flex-direction: column;
	gap: 16px;

	&__head {
		display: flex;
		align-items: baseline;
		gap: 12px;

		h2 {
			margin: 0;
		}
	}

	&__counts {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
		gap: 10px;
	}

	&__count {
		display: flex;
		flex-direction: column;
		align-items: center;
		border-top: 4px solid var(--wc);

		strong {
			font-size: 24px;
		}
	}

	&__big {
		font-size: 30px;
	}

	&__list {
		display: flex;
		flex-direction: column;
		gap: 8px;
	}

	&__project {
		display: flex;
		gap: 14px;
		align-items: flex-start;
		border-left: 5px solid var(--wc);
		color: inherit;
	}

	&__icon {
		font-size: 34px;
		line-height: 1;

		&.stale {
			opacity: .4;
		}
	}

	&__body {
		flex: 1 1 auto;
		min-width: 0;
	}

	&__title {
		display: flex;
		gap: 10px;
		align-items: baseline;
		flex-wrap: wrap;

		.up {
			color: #2d7b41;
		}

		.down {
			color: #c9302c;
		}
	}

	&__comment {
		font-style: italic;
		margin: 4px 0;
	}

	&__facts {
		display: flex;
		gap: 14px;
		align-items: center;
		flex-wrap: wrap;
		margin-top: 6px;

		> :first-child {
			flex: 0 0 160px;
		}
	}
}
</style>
