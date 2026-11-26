<template>
	<section class="gp-card gp-baseline">
		<h3>
			<PinIcon :size="18" />
			{{ t('gestionprojets', 'Écarts au planning de référence') }}
			<span class="gp-spacer" />
			<router-link :to="{ name: 'project', params: { id: projectId, view: 'gantt' } }" class="gp-small">
				{{ t('gestionprojets', 'Gantt') }}
			</router-link>
		</h3>
		<div v-if="variance === null" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<template v-else-if="!variance.baseline">
			<p class="gp-muted">
				{{ t('gestionprojets', 'Figez le planning (au lancement, après un avenant…) pour suivre les dérives de chaque tâche et jalon en jours.') }}
			</p>
			<NcButton v-if="canManage" @click="freeze">
				<template #icon>
					<PinIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Figer le planning actuel') }}
			</NcButton>
		</template>
		<template v-else>
			<div class="gp-baseline__kpis">
				<div :class="kpiClass(s.endSlip)">
					<strong>{{ signed(s.endSlip) }}</strong>
					<span>{{ t('gestionprojets', 'fin du projet') }}</span>
				</div>
				<div :class="s.late ? 'bad' : 'good'">
					<strong>{{ s.late }}</strong>
					<span>{{ n('gestionprojets', 'tâche en retard', 'tâches en retard', s.late) }}</span>
				</div>
				<div :class="s.lateMilestones ? 'bad' : 'good'">
					<strong>{{ s.lateMilestones }}</strong>
					<span>{{ n('gestionprojets', 'jalon décalé', 'jalons décalés', s.lateMilestones) }}</span>
				</div>
				<div>
					<strong>{{ s.added }} / {{ s.removed }}</strong>
					<span>{{ t('gestionprojets', 'tâches ajoutées / retirées') }}</span>
				</div>
			</div>
			<p class="gp-muted gp-small">
				{{ t('gestionprojets', 'Référence « {name} » du {date} : fin prévue le {end}, fin actuelle le {current}.', {
					name: variance.baseline.name,
					date: date(variance.baseline.createdAt),
					end: formatDate(s.baselineEnd),
					current: formatDate(s.currentEnd),
				}) }}
			</p>
			<ul v-if="variance.milestones.length" class="gp-baseline__milestones">
				<li v-for="m in variance.milestones" :key="m.taskId">
					<router-link :to="{ name: 'task', params: { id: projectId, taskId: m.taskId } }">
						◆ {{ m.title }}
					</router-link>
					<span class="gp-small">
						<span class="gp-muted">{{ short(m.baselineEnd) }} → {{ short(m.end) }}</span>
						<strong :class="kpiClass(m.endDelta)">{{ signed(m.endDelta) }}</strong>
					</span>
				</li>
			</ul>
			<details class="gp-baseline__all">
				<summary>{{ n('gestionprojets', '{n} planning de référence enregistré', '{n} plannings de référence enregistrés', list.length, { n: list.length }) }}</summary>
				<ul>
					<li v-for="b in list" :key="b.id">
						<strong v-if="b.id === referenceId">✓</strong>
						<span>{{ b.name }}</span>
						<span class="gp-muted gp-small">{{ date(b.createdAt) }} · {{ b.createdByName }} · {{ n('gestionprojets', '{n} tâche', '{n} tâches', b.tasks, { n: b.tasks }) }}</span>
						<span class="gp-spacer" />
						<NcButton v-if="canManage && b.id !== referenceId" type="tertiary" @click="use(b.id)">
							{{ t('gestionprojets', 'Prendre comme référence') }}
						</NcButton>
						<NcButton v-if="canManage" type="tertiary" :aria-label="t('gestionprojets', 'Supprimer')" @click="remove(b)">
							<template #icon>
								<DeleteIcon :size="18" />
							</template>
						</NcButton>
					</li>
				</ul>
				<NcButton v-if="canManage" @click="freeze">
					<template #icon>
						<PinIcon :size="20" />
					</template>
					{{ t('gestionprojets', 'Figer à nouveau le planning actuel') }}
				</NcButton>
			</details>
		</template>
	</section>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import PinIcon from 'vue-material-design-icons/Pin.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { api, errorMessage } from '../../services/api.js'
import { store, getters } from '../../store/index.js'
import { formatDate, formatShort, todayISO } from '../../utils/dates.js'

export default {
	name: 'BaselineCard',
	components: { NcButton, NcLoadingIcon, PinIcon, DeleteIcon },
	props: {
		projectId: { type: Number, required: true },
	},
	data() {
		return { store, variance: null, list: [], referenceId: null }
	},
	computed: {
		s() {
			return this.variance?.summary || {}
		},
		canManage() {
			return getters.canManage() && !store.project?.archived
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
		formatDate(d) {
			return d ? formatDate(d) : '—'
		},
		short(d) {
			return d ? formatShort(d) : '—'
		},
		date(ts) {
			return ts ? new Date(ts * 1000).toLocaleDateString() : ''
		},
		signed(v) {
			if (v === null || v === undefined) return '—'
			if (v === 0) return this.t('gestionprojets', 'à l\'heure')
			return (v > 0 ? '+' : '−') + Math.abs(v) + ' j'
		},
		kpiClass(v) {
			return v > 0 ? 'bad' : (v === null || v === undefined ? '' : 'good')
		},
		async load() {
			try {
				const [variance, list] = await Promise.all([api.baselineVariance(this.projectId), api.listBaselines(this.projectId)])
				this.list = list.baselines
				this.referenceId = list.referenceId
				this.variance = variance
			} catch (e) {
				this.variance = { baseline: null }
			}
		},
		async freeze() {
			const name = window.prompt(this.t('gestionprojets', 'Nom du planning de référence (ex. « Lancement », « Avenant n° 1 ») :'),
				this.t('gestionprojets', 'Référence du {date}', { date: formatDate(todayISO()) }))
			if (name === null) return
			try {
				await api.createBaseline(this.projectId, name)
				showSuccess(this.t('gestionprojets', 'Planning figé : les écarts sont mesurés par rapport à cette référence'))
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async use(id) {
			await api.setBaselineReference(this.projectId, id)
			await this.load()
		},
		async remove(b) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer le planning de référence « {name} » ?', { name: b.name }))) return
			await api.deleteBaseline(this.projectId, b.id)
			await this.load()
		},
	},
}
</script>

<style scoped lang="scss">
.gp-baseline {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__kpis {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
		gap: 8px;
		margin-bottom: 8px;

		div {
			display: flex;
			flex-direction: column;
			padding: 8px 10px;
			border-radius: var(--border-radius-large, 10px);
			background: var(--color-background-hover);
		}

		strong {
			font-size: 18px;
		}

		span {
			font-size: 12px;
			color: var(--color-text-maxcontrast);
		}
	}

	.bad {
		color: var(--color-error-text, var(--color-error));
	}

	.good {
		color: var(--color-success-text, var(--color-success));
	}

	&__milestones li {
		display: flex;
		flex-direction: column;
		padding: 4px 0;
		border-bottom: 1px solid var(--color-border);

		strong {
			margin-left: 6px;
		}
	}

	&__all {
		ul {
			margin: 6px 0;
		}

		li {
			display: flex;
			align-items: center;
			gap: 8px;
			flex-wrap: wrap;
		}

		summary {
			cursor: pointer;
			color: var(--color-text-maxcontrast);
		}
	}
}
</style>
