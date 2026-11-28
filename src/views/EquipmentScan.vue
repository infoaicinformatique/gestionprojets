<template>
	<div class="gp-scan">
		<div v-if="loading" class="gp-loading">
			<NcLoadingIcon :size="32" />
		</div>
		<NcEmptyContent v-else-if="error" :name="error">
			<template #icon>
				<QrcodeScanIcon />
			</template>
		</NcEmptyContent>
		<template v-else>
			<div class="gp-scan__card" :style="{ '--c': eq.projectColor }">
				<div class="gp-scan__project">
					{{ eq.projectName }}
				</div>
				<h2>
					<span v-if="eq.code" class="gp-scan__code">{{ eq.code }}</span>
					{{ eq.name }}
				</h2>
				<p class="gp-muted">
					{{ [eq.category, eq.location].filter(Boolean).join(' · ') }}
				</p>
				<p v-if="eq.supplier" class="gp-small">
					{{ t('gestionprojets', 'Prestataire : {name}', { name: eq.supplier }) }}<template v-if="eq.contract">
						· {{ eq.contract }}
					</template>
				</p>
				<p v-if="nextPlan" class="gp-scan__next" :class="{ late: nextPlan.nextDate < today }">
					🗓 {{ t('gestionprojets', 'Prochaine maintenance : {title} le {date}', { title: nextPlan.title, date: formatDate(nextPlan.nextDate) }) }}
				</p>
				<router-link :to="{ name: 'project', params: { id: eq.projectId, view: 'equipment' } }" class="gp-small">
					{{ t('gestionprojets', 'Voir dans le registre des équipements') }}
				</router-link>
			</div>

			<form v-if="eq.canEdit" class="gp-scan__card gp-scan__report" @submit.prevent="report">
				<h3>{{ t('gestionprojets', 'Signaler une intervention') }}</h3>
				<input v-model="form.title"
					type="text"
					required
					:placeholder="t('gestionprojets', 'Que se passe-t-il ? (panne, fuite, bruit…)')">
				<textarea v-model="form.description" rows="3" :placeholder="t('gestionprojets', 'Détails (facultatif)')" />
				<div class="gp-scan__row">
					<select v-model.number="form.priority" :aria-label="t('gestionprojets', 'Priorité')">
						<option v-for="p in priorities" :key="p.id" :value="p.id">
							{{ p.label }}
						</option>
					</select>
					<label class="gp-scan__photo">
						<CameraIcon :size="20" />
						{{ photos.length ? n('gestionprojets', '{n} photo', '{n} photos', photos.length, { n: photos.length }) : t('gestionprojets', 'Photos') }}
						<input type="file"
							accept="image/*"
							capture="environment"
							multiple
							@change="photos.push(...$event.target.files); $event.target.value = ''">
					</label>
				</div>
				<NcButton type="primary" native-type="submit" :wide="true" :disabled="busy || !form.title.trim()">
					{{ busy ? t('gestionprojets', 'Envoi…') : t('gestionprojets', 'Envoyer') }}
				</NcButton>
			</form>

			<div class="gp-scan__card">
				<h3>{{ t('gestionprojets', 'Interventions en cours') }}</h3>
				<p v-if="!open.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucune intervention en cours.') }}
				</p>
				<div v-for="tk in open" :key="tk.id" class="gp-scan__task">
					<div>
						<strong>{{ tk.title }}</strong>
						<div class="gp-small" :class="{ 'gp-overdue': isOverdue(tk) }">
							{{ formatDate(tk.endDate) }} · {{ statusLabel(tk.status) }}
							<template v-if="tk.checklist.total">
								· ☑ {{ tk.checklist.done }}/{{ tk.checklist.total }}
							</template>
						</div>
					</div>
					<NcButton v-if="eq.canEdit" :disabled="busy" @click="finish(tk)">
						{{ t('gestionprojets', 'Terminer') }}
					</NcButton>
				</div>
			</div>

			<div v-if="done.length" class="gp-scan__card">
				<h3>{{ t('gestionprojets', 'Historique') }}</h3>
				<div v-for="tk in done.slice(0, 10)" :key="tk.id" class="gp-scan__task">
					<span>✔ {{ tk.title }}</span>
					<span class="gp-small gp-muted">{{ formatDate(tk.endDate) }}</span>
				</div>
			</div>
		</template>
	</div>
</template>

<script>
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import QrcodeScanIcon from 'vue-material-design-icons/QrcodeScan.vue'
import CameraIcon from 'vue-material-design-icons/Camera.vue'
import { PRIORITIES, statusOf } from '../utils/constants.js'
import { api, errorMessage } from '../services/api.js'
import { formatDate, isOverdue, todayISO } from '../utils/dates.js'

export default {
	name: 'EquipmentScan',
	components: { NcButton, NcEmptyContent, NcLoadingIcon, QrcodeScanIcon, CameraIcon },
	props: {
		token: { type: String, required: true },
	},
	data() {
		return {
			loading: true, error: '', busy: false, eq: null, photos: [], today: todayISO(),
			priorities: PRIORITIES, form: { title: '', description: '', priority: 1 },
		}
	},
	computed: {
		open() {
			return this.eq.interventions.filter((x) => !['done', 'cancelled'].includes(x.status))
		},
		done() {
			return this.eq.interventions.filter((x) => x.status === 'done')
		},
		nextPlan() {
			return this.eq.plans.filter((p) => p.active).sort((a, b) => a.nextDate.localeCompare(b.nextDate))[0] || null
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		isOverdue,
		statusLabel(s) {
			return statusOf(s).label
		},
		async load() {
			try {
				this.eq = await api.equipmentByToken(this.token)
			} catch (e) {
				this.error = e?.response?.status === 403
					? this.t('gestionprojets', 'Vous n\'avez pas accès au projet de cet équipement.')
					: this.t('gestionprojets', 'Équipement introuvable : l\'étiquette n\'est plus valable.')
			} finally {
				this.loading = false
			}
		},
		async report() {
			this.busy = true
			try {
				const task = await api.createIntervention(this.eq.id, { ...this.form, title: this.form.title.trim() })
				if (this.photos.length) {
					await api.uploadAttachments(this.eq.projectId, task.id, this.photos, () => {})
				}
				this.form = { title: '', description: '', priority: 1 }
				this.photos = []
				await this.load()
				showSuccess(this.t('gestionprojets', 'Intervention signalée'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async finish(tk) {
			this.busy = true
			try {
				await api.updateTask(tk.id, { status: 'done' })
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-scan {
	max-width: 640px;
	margin: 0 auto;
	padding: 56px 12px 24px;
	display: flex;
	flex-direction: column;
	gap: 12px;

	&__card {
		border: 1px solid var(--color-border);
		border-left: 5px solid var(--c, var(--color-primary-element));
		border-radius: var(--border-radius-large);
		padding: 12px 14px;
		background: var(--color-main-background);

		h2, h3 {
			margin: 0 0 6px;
		}

		p {
			margin: 2px 0;
		}
	}

	&__project {
		font-size: 12px;
		color: var(--color-text-maxcontrast);
	}

	&__code {
		font-family: monospace;
		background: var(--color-background-dark);
		padding: 0 6px;
		border-radius: 4px;
	}

	&__next {
		font-weight: bold;

		&.late {
			color: #c9302c;
		}
	}

	&__report {
		display: flex;
		flex-direction: column;
		gap: 8px;

		input[type=text], textarea, select {
			width: 100%;
			margin: 0;
			font-size: 16px;
		}
	}

	&__row {
		display: flex;
		gap: 8px;

		select {
			flex: 1;
		}
	}

	&__photo {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 6px 12px;
		border-radius: var(--border-radius-large);
		background: var(--color-primary-element-light);
		cursor: pointer;
		white-space: nowrap;

		input {
			display: none;
		}
	}

	&__task {
		display: flex;
		justify-content: space-between;
		align-items: center;
		gap: 8px;
		padding: 6px 0;
		border-bottom: 1px solid var(--color-border);
	}
}
</style>
