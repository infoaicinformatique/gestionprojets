<template>
	<section class="gp-card gp-riskcard">
		<h3>
			<ShieldAlertIcon :size="18" />
			{{ t('gestionprojets', 'Risques') }}
			<span class="gp-spacer" />
			<router-link :to="{ name: 'project', params: { id: projectId, view: 'risks' } }" class="gp-small">
				{{ t('gestionprojets', 'Registre') }}
			</router-link>
		</h3>
		<div v-if="data === null" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<p v-else-if="!open.length && !data.occurred" class="gp-muted">
			{{ t('gestionprojets', 'Aucun risque ouvert. Recensez dans le registre ce qui pourrait compromettre le projet.') }}
		</p>
		<template v-else>
			<div class="gp-riskcard__counts">
				<span v-for="l in ['critical', 'high', 'medium', 'low']" :key="l" class="gp-chip" :class="'gp-level--' + l">
					{{ data.counts[l] }} {{ LEVELS[l].toLowerCase() }}
				</span>
				<span v-if="data.occurred" class="gp-chip gp-chip--plain">🔥 {{ data.occurred }} {{ t('gestionprojets', 'survenu(s)') }}</span>
			</div>
			<ul>
				<li v-for="r in open.slice(0, 4)" :key="r.id">
					<span class="gp-chip" :class="'gp-level--' + r.level">{{ r.score }}</span>
					<span class="gp-riskcard__title">{{ r.title }}</span>
					<span v-if="r.reviewDue" class="gp-overdue gp-small">{{ t('gestionprojets', 'revue') }}</span>
				</li>
			</ul>
		</template>
	</section>
</template>

<script>
import { NcLoadingIcon } from '@nextcloud/vue'
import ShieldAlertIcon from 'vue-material-design-icons/ShieldAlertOutline.vue'
import { api } from '../../services/api.js'
import { store } from '../../store/index.js'
import { RISK_LEVELS } from '../../utils/risks.js'

export default {
	name: 'RiskCard',
	components: { NcLoadingIcon, ShieldAlertIcon },
	props: {
		projectId: { type: Number, required: true },
	},
	data() {
		return { store, data: null, LEVELS: RISK_LEVELS }
	},
	computed: {
		open() {
			return (this.data?.risks || []).filter((r) => ['open', 'mitigating'].includes(r.status))
		},
	},
	watch: {
		'store.revision'() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		async load() {
			try {
				this.data = await api.listRisks(this.projectId)
			} catch (e) {
				this.data = { risks: [], counts: {}, occurred: 0 }
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-riskcard {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__counts {
		display: flex;
		flex-wrap: wrap;
		gap: 6px;
		margin-bottom: 8px;
	}

	li {
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 3px 0;
	}

	&__title {
		flex: 1;
		min-width: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}

.gp-chip {
	display: inline-block;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill, 10px);
	font-size: 12px;
	font-weight: 600;
	white-space: nowrap;
}

.gp-chip--plain {
	background: var(--color-background-hover);
}

.gp-level--low { background: #d8efdc; color: #1d5a2c; }
.gp-level--medium { background: #fbeab2; color: #6b4e00; }
.gp-level--high { background: #f7c59f; color: #7a3300; }
.gp-level--critical { background: #c9302c; color: #fff; }
</style>
