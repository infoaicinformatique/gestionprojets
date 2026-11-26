<template>
	<div class="gp-risks">
		<div class="gp-toolbar">
			<NcButton v-if="canEdit" type="primary" @click="edit(null)">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouveau risque') }}
			</NcButton>
			<NcCheckboxRadioSwitch :checked.sync="showClosed">
				{{ t('gestionprojets', 'Afficher les risques clos') }}
			</NcCheckboxRadioSwitch>
			<span class="spacer" />
			<span class="gp-muted gp-hint">
				{{ t('gestionprojets', 'Criticité = probabilité × impact. Un risque survenu devient un problème à traiter.') }}
			</span>
		</div>

		<div v-if="data === null" class="gp-center">
			<NcLoadingIcon :size="32" />
		</div>
		<template v-else>
			<div class="gp-risks__top">
				<section class="gp-card gp-risks__matrix">
					<h3>{{ t('gestionprojets', 'Matrice des risques ouverts') }}</h3>
					<div class="gp-matrix">
						<div class="gp-matrix__ylabel">
							{{ t('gestionprojets', 'Probabilité') }}
						</div>
						<div class="gp-matrix__grid">
							<template v-for="p in [5, 4, 3, 2, 1]">
								<div :key="'pl' + p" class="gp-matrix__axis" :title="PROBABILITY[p]">
									{{ p }}
								</div>
								<button v-for="i in [1, 2, 3, 4, 5]"
									:key="p + '-' + i"
									type="button"
									class="gp-matrix__cell"
									:class="['gp-level--' + levelOf(p * i), { 'gp-matrix__cell--active': cell && cell.p === p && cell.i === i }]"
									:title="t('gestionprojets', 'Probabilité {p} × impact {i} = {s}', { p, i, s: p * i })"
									@click="toggleCell(p, i)">
									{{ data.matrix[p][i] || '' }}
								</button>
							</template>
							<div />
							<div v-for="i in [1, 2, 3, 4, 5]" :key="'il' + i" class="gp-matrix__axis" :title="IMPACT[i]">
								{{ i }}
							</div>
						</div>
						<div class="gp-matrix__xlabel">
							{{ t('gestionprojets', 'Impact') }}
						</div>
					</div>
				</section>
				<section class="gp-card gp-risks__kpis">
					<h3>{{ t('gestionprojets', 'Synthèse') }}</h3>
					<div v-for="l in ['critical', 'high', 'medium', 'low']" :key="l" class="gp-risks__kpi">
						<span class="gp-chip" :class="'gp-level--' + l">{{ LEVELS[l] }}</span>
						<strong>{{ data.counts[l] }}</strong>
					</div>
					<div class="gp-risks__kpi">
						<span>🔥 {{ t('gestionprojets', 'Survenus (problèmes)') }}</span>
						<strong>{{ data.occurred }}</strong>
					</div>
					<div class="gp-risks__kpi" :class="{ 'gp-overdue': data.reviewDue }">
						<span>📅 {{ t('gestionprojets', 'Revues à faire') }}</span>
						<strong>{{ data.reviewDue }}</strong>
					</div>
				</section>
			</div>

			<p v-if="cell" class="gp-muted">
				{{ t('gestionprojets', 'Filtre : probabilité {p} × impact {i}.', { p: cell.p, i: cell.i }) }}
				<a href="#" @click.prevent="cell = null">{{ t('gestionprojets', 'Tout afficher') }}</a>
			</p>
			<NcEmptyContent v-if="!visible.length"
				:name="data.risks.length ? t('gestionprojets', 'Aucun risque à afficher') : t('gestionprojets', 'Aucun risque identifié')"
				:description="t('gestionprojets', 'Recensez ce qui pourrait retarder le projet, dépasser le budget ou nuire à la qualité, et prévoyez une réponse.')">
				<template #icon>
					<AlertIcon />
				</template>
			</NcEmptyContent>
			<table v-else class="gp-risks__table">
				<thead>
					<tr>
						<th>{{ t('gestionprojets', 'Risque') }}</th>
						<th>{{ t('gestionprojets', 'Criticité') }}</th>
						<th>{{ t('gestionprojets', 'Statut') }}</th>
						<th>{{ t('gestionprojets', 'Responsable') }}</th>
						<th>{{ t('gestionprojets', 'Revue') }}</th>
						<th>{{ t('gestionprojets', 'Réponse') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="r in visible" :key="r.id" :class="{ 'gp-muted': r.status === 'closed' }" @click="edit(r)">
						<td>
							<strong>{{ r.title }}</strong>
							<span class="gp-small gp-muted">{{ CATEGORIES[r.category] }}</span>
						</td>
						<td>
							<span class="gp-chip" :class="'gp-level--' + r.level">{{ r.score }} · {{ LEVELS[r.level] }}</span>
						</td>
						<td>{{ STATUSES[r.status] }}</td>
						<td>{{ r.ownerName || '—' }}</td>
						<td :class="{ 'gp-overdue': r.reviewDue }">
							{{ r.reviewDate ? formatDate(r.reviewDate) : '—' }}
						</td>
						<td>
							{{ r.strategy ? STRATEGIES[r.strategy] : '—' }}
							<router-link v-if="r.taskId"
								:to="{ name: 'task', params: { id: store.project.id, taskId: r.taskId } }"
								class="gp-small"
								@click.native.stop>
								{{ t('gestionprojets', 'tâche') }}
							</router-link>
						</td>
					</tr>
				</tbody>
			</table>
		</template>

		<NcModal v-if="form" size="normal" :name="form.id ? t('gestionprojets', 'Modifier le risque') : t('gestionprojets', 'Nouveau risque')" @close="form = null">
			<form class="gp-modal gp-risk-form" @submit.prevent="save">
				<h2>{{ form.id ? t('gestionprojets', 'Modifier le risque') : t('gestionprojets', 'Nouveau risque') }}</h2>
				<NcTextField :value.sync="form.title" :label="t('gestionprojets', 'Risque (ce qui pourrait arriver)')" :required="true" :disabled="!canEdit" />
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Description, causes et conséquences') }}</span>
					<textarea v-model="form.description" rows="3" :disabled="!canEdit" />
				</label>
				<div class="gp-risk-form__row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Catégorie') }}</span>
						<select v-model="form.category" :disabled="!canEdit">
							<option v-for="(label, id) in CATEGORIES" :key="id" :value="id">{{ label }}</option>
						</select>
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Probabilité') }}</span>
						<select v-model.number="form.probability" :disabled="!canEdit">
							<option v-for="p in [1, 2, 3, 4, 5]" :key="p" :value="p">{{ p }} — {{ PROBABILITY[p] }}</option>
						</select>
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Impact') }}</span>
						<select v-model.number="form.impact" :disabled="!canEdit">
							<option v-for="i in [1, 2, 3, 4, 5]" :key="i" :value="i">{{ i }} — {{ IMPACT[i] }}</option>
						</select>
					</label>
					<div class="gp-field">
						<span>{{ t('gestionprojets', 'Criticité') }}</span>
						<span class="gp-chip gp-risk-form__score" :class="'gp-level--' + levelOf(form.probability * form.impact)">
							{{ form.probability * form.impact }} · {{ LEVELS[levelOf(form.probability * form.impact)] }}
						</span>
					</div>
				</div>
				<div class="gp-risk-form__row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Statut') }}</span>
						<select v-model="form.status" :disabled="!canEdit">
							<option v-for="(label, id) in STATUSES" :key="id" :value="id">{{ label }}</option>
						</select>
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Réponse') }}</span>
						<select v-model="form.strategy" :disabled="!canEdit">
							<option :value="null">—</option>
							<option v-for="(label, id) in STRATEGIES" :key="id" :value="id">{{ label }}</option>
						</select>
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Responsable') }}</span>
						<select v-model="form.owner" :disabled="!canEdit">
							<option :value="null">—</option>
							<option v-for="m in people" :key="m.id" :value="m.id">{{ m.name }}</option>
						</select>
					</label>
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Prochaine revue') }}</span>
						<input v-model="form.reviewDate" type="date" :disabled="!canEdit">
					</label>
				</div>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Plan d\'action') }}</span>
					<textarea v-model="form.actionPlan" rows="3" :disabled="!canEdit" />
				</label>
				<p v-if="form.id && form.taskId">
					<router-link :to="{ name: 'task', params: { id: store.project.id, taskId: form.taskId } }" @click.native="form = null">
						{{ t('gestionprojets', 'Ouvrir la tâche de traitement') }}
					</router-link>
				</p>
				<div class="gp-modal__actions">
					<NcButton v-if="form.id && canEdit" type="error" @click="remove">
						{{ t('gestionprojets', 'Supprimer') }}
					</NcButton>
					<NcButton v-if="form.id && canEdit && !form.taskId" @click="mitigate">
						{{ t('gestionprojets', 'Créer la tâche de traitement') }}
					</NcButton>
					<span class="spacer" />
					<NcButton v-if="canEdit" type="primary" native-type="submit" :disabled="saving">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcModal>
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcEmptyContent, NcLoadingIcon, NcModal, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import AlertIcon from 'vue-material-design-icons/AlertOutline.vue'
import { api, errorMessage } from '../../services/api.js'
import { store, getters, actions } from '../../store/index.js'
import { formatDate } from '../../utils/dates.js'
import { RISK_CATEGORIES, RISK_IMPACT, RISK_LEVELS, RISK_PROBABILITY, RISK_STATUSES, RISK_STRATEGIES, riskLevel } from '../../utils/risks.js'

export default {
	name: 'RiskRegister',
	components: { NcButton, NcCheckboxRadioSwitch, NcEmptyContent, NcLoadingIcon, NcModal, NcTextField, PlusIcon, AlertIcon },
	data() {
		return {
			store,
			data: null,
			showClosed: false,
			cell: null,
			form: null,
			saving: false,
			CATEGORIES: RISK_CATEGORIES,
			PROBABILITY: RISK_PROBABILITY,
			IMPACT: RISK_IMPACT,
			LEVELS: RISK_LEVELS,
			STATUSES: RISK_STATUSES,
			STRATEGIES: RISK_STRATEGIES,
		}
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		visible() {
			return (this.data?.risks || []).filter((r) => (this.showClosed || r.status !== 'closed')
				&& (!this.cell || (r.probability === this.cell.p && r.impact === this.cell.i && ['open', 'mitigating'].includes(r.status))))
		},
		/** Responsables possibles : comptes de l'équipe (membres individuels et propriétaire) */
		people() {
			const p = store.project
			const list = (p?.members || []).filter((m) => m.type === 'user').map((m) => ({ id: m.principal, name: m.displayName }))
			if (p?.ownerId && !list.some((m) => m.id === p.ownerId)) list.unshift({ id: p.ownerId, name: p.ownerDisplayName })
			return list
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		levelOf: riskLevel,
		async load() {
			try {
				this.data = await api.listRisks(store.project.id)
			} catch (e) {
				showError(errorMessage(e))
				this.data = { risks: [], matrix: {}, counts: {}, occurred: 0, reviewDue: 0 }
			}
		},
		toggleCell(p, i) {
			this.cell = this.cell && this.cell.p === p && this.cell.i === i ? null : { p, i }
		},
		edit(r) {
			this.form = r
				? { ...r }
				: { title: '', description: '', category: 'other', probability: 3, impact: 3, status: 'open', strategy: null, owner: null, reviewDate: '', actionPlan: '' }
		},
		async save() {
			this.saving = true
			const f = this.form
			const body = {
				title: f.title, description: f.description, category: f.category, probability: f.probability, impact: f.impact,
				status: f.status, strategy: f.strategy, owner: f.owner, reviewDate: f.reviewDate || null, actionPlan: f.actionPlan,
			}
			try {
				if (f.id) await api.updateRisk(f.id, body)
				else await api.createRisk(store.project.id, body)
				this.form = null
				await this.load()
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
		async remove() {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer le risque « {title} » ?', { title: this.form.title }))) return
			try {
				await api.deleteRisk(this.form.id)
				this.form = null
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async mitigate() {
			try {
				const r = await api.createRiskTask(this.form.id)
				this.form = { ...r }
				showSuccess(this.t('gestionprojets', 'Tâche de traitement créée et affectée au responsable'))
				await this.load()
				await actions.loadProject(store.project.id)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-risks {
	padding: 0 4px;

	&__top {
		display: grid;
		grid-template-columns: minmax(280px, 420px) minmax(220px, 1fr);
		gap: 16px;
		margin: 12px 0;

		@media (max-width: 800px) {
			grid-template-columns: 1fr;
		}
	}

	&__kpi {
		display: flex;
		justify-content: space-between;
		align-items: center;
		padding: 4px 0;
	}

	&__table {
		width: 100%;
		border-collapse: collapse;

		th, td {
			text-align: left;
			padding: 8px;
			border-bottom: 1px solid var(--color-border);
			vertical-align: top;
		}

		th {
			color: var(--color-text-maxcontrast);
			font-weight: 600;
		}

		tbody tr {
			cursor: pointer;

			&:hover {
				background: var(--color-background-hover);
			}
		}

		td span.gp-small {
			display: block;
		}
	}
}

.gp-matrix {
	display: grid;
	grid-template-columns: 22px 1fr;
	grid-template-rows: 1fr auto;

	&__ylabel {
		writing-mode: vertical-rl;
		transform: rotate(180deg);
		text-align: center;
		color: var(--color-text-maxcontrast);
		font-size: 12px;
	}

	&__xlabel {
		grid-column: 2;
		text-align: center;
		color: var(--color-text-maxcontrast);
		font-size: 12px;
	}

	&__grid {
		display: grid;
		grid-template-columns: 20px repeat(5, 1fr);
		gap: 3px;
	}

	&__axis {
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 12px;
		color: var(--color-text-maxcontrast);
	}

	&__cell {
		aspect-ratio: 1;
		min-height: 36px;
		margin: 0;
		border: 2px solid transparent;
		border-radius: 6px;
		font-weight: 700;
		font-size: 15px;
		cursor: pointer;

		&--active {
			border-color: var(--color-main-text);
		}
	}
}

/* Couleurs fixes (lisibles quel que soit le thème et la version de Nextcloud) */
.gp-level--low { background: #d8efdc; color: #1d5a2c; }
.gp-level--medium { background: #fbeab2; color: #6b4e00; }
.gp-level--high { background: #f7c59f; color: #7a3300; }
.gp-level--critical { background: #c9302c; color: #fff; }

.gp-chip {
	display: inline-block;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill, 10px);
	font-size: 12px;
	font-weight: 600;
	white-space: nowrap;
}

.gp-risk-form {
	&__row {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
		gap: 8px 12px;
	}

	&__score {
		align-self: flex-start;
		margin-top: 6px;
	}

	select, input[type=date], textarea {
		width: 100%;
	}
}
</style>
