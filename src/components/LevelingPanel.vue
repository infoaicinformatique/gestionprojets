<template>
	<div class="gp-level">
		<div class="gp-level__head">
			<h3>{{ t('gestionprojets', 'Surcharges et solutions') }}</h3>
			<span class="gp-muted gp-small">{{ t('gestionprojets', '{n} prochaines semaines', { n: Math.round(horizon / 7) }) }}</span>
			<NcButton type="tertiary" :disabled="loading" @click="load">
				{{ t('gestionprojets', 'Actualiser') }}
			</NcButton>
		</div>
		<div v-if="loading && !data" class="gp-loading">
			<NcLoadingIcon :size="28" />
		</div>
		<template v-else-if="data">
			<p v-if="!data.overloads.length" class="gp-level__ok">
				✅ {{ t('gestionprojets', 'Personne n\'est en surcharge sur cette période.') }}
			</p>
			<template v-else>
				<ul class="gp-level__overloads">
					<li v-for="o in data.overloads" :key="o.resourceId">
						<strong>{{ o.name }}</strong> :
						{{ n('gestionprojets', '{n} jour en surcharge', '{n} jours en surcharge', o.days, { n: o.days }) }}
						<span class="gp-muted gp-small">({{ o.periods.map(periodText).join(' ; ') }})</span>
					</li>
				</ul>
				<p v-if="!data.suggestions.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucune solution automatique : les tâches concernées n\'ont pas de marge et personne de l\'équipe n\'est disponible. Revoyez les priorités ou la capacité.') }}
				</p>
				<div v-for="(s, i) in data.suggestions" :key="i" class="gp-card gp-level__item">
					<span class="gp-level__icon">{{ s.kind === 'shift' ? '⏩' : s.kind === 'stretch' ? '↔️' : '👥' }}</span>
					<div class="gp-level__body">
						<div>
							<span v-if="s.kind === 'shift'">
								{{ t('gestionprojets', 'Décaler « {task} » de {n} jour(s) ouvré(s) : du {from} au {to}.', { task: s.task.title, n: s.shiftDays, from: formatDate(s.patch.startDate), to: formatDate(s.patch.endDate) }) }}
							</span>
							<span v-else-if="s.kind === 'stretch'">
								{{ t('gestionprojets', 'Allonger « {task} » de {n} jour(s) ouvré(s), jusqu\'au {to} : {after} h par jour au lieu de {before} h.', { task: s.task.title, n: s.extraDays, to: formatDate(s.patch.endDate), after: s.hoursPerDayAfter, before: s.task.hoursPerDay }) }}
							</span>
							<span v-else>
								{{ t('gestionprojets', 'Confier « {task} » à {name} (occupé au plus à {p} % sur la période).', { task: s.task.title, name: s.toName, p: s.toLoad }) }}
							</span>
						</div>
						<div class="gp-muted gp-small">
							<span class="gp-level__dot" :style="{ background: s.task.projectColor || 'var(--color-primary-element)' }" />
							{{ s.task.projectName }} ·
							<template v-if="s.gain > 0">
								{{ n('gestionprojets', 'supprime {n} jour de surcharge', 'supprime {n} jours de surcharge', s.gain, { n: s.gain }) }}
							</template>
							<template v-else>
								{{ t('gestionprojets', 'réduit la surcharge de {h} h', { h: s.hoursSaved }) }}
							</template>
							({{ s.resourceName }}, {{ periodText(s.period) }})
							<template v-if="s.kind !== 'reassign'">
								· {{ t('gestionprojets', 'marge : {n} j, la fin du projet ne bouge pas', { n: s.float }) }}
							</template>
						</div>
					</div>
					<NcButton type="tertiary" @click="openTask(s.task)">
						{{ t('gestionprojets', 'Voir') }}
					</NcButton>
					<NcButton type="primary" :disabled="applying" @click="apply(s)">
						{{ t('gestionprojets', 'Appliquer') }}
					</NcButton>
				</div>
			</template>
		</template>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'
import { formatDate } from '../utils/dates.js'

export default {
	name: 'LevelingPanel',
	components: { NcButton, NcLoadingIcon },
	props: {
		projectId: { type: Number, default: null },
		horizon: { type: Number, default: 56 },
	},
	data() {
		return { data: null, loading: false, applying: false }
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		periodText(p) {
			return p.from === p.to
				? this.t('gestionprojets', 'le {d}', { d: formatDate(p.from) })
				: this.t('gestionprojets', 'du {from} au {to}', { from: formatDate(p.from), to: formatDate(p.to) })
		},
		async load() {
			this.loading = true
			try {
				this.data = await api.leveling(this.projectId, this.horizon)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		async apply(s) {
			this.applying = true
			try {
				await api.updateTask(s.task.id, s.patch)
				showSuccess(this.t('gestionprojets', 'Planning mis à jour'))
				this.$emit('applied')
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.applying = false
			}
		},
		openTask(task) {
			this.$router.push({ name: 'task', params: { id: task.projectId, taskId: task.id } })
		},
	},
}
</script>

<style scoped lang="scss">
.gp-level {
	margin-top: 20px;

	&__head {
		display: flex;
		align-items: baseline;
		gap: 12px;

		h3 {
			margin: 0;
		}
	}

	&__ok {
		color: #2d7a46;
	}

	&__overloads {
		margin: 8px 0;
		padding-left: 18px;
		list-style: disc;
	}

	&__item {
		display: flex;
		align-items: center;
		gap: 12px;
		margin-top: 8px;
	}

	&__icon {
		font-size: 22px;
	}

	&__body {
		flex: 1;
		min-width: 0;
	}

	&__dot {
		display: inline-block;
		width: 8px;
		height: 8px;
		border-radius: 50%;
	}
}
</style>
