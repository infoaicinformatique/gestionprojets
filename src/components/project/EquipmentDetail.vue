<template>
	<!-- Racine non téléportée : le Dialog/Modal est déplacé dans <body> -->
	<div>
		<NcModal size="large" :name="eq ? eq.name : ''" @close="$emit('close')">
			<div v-if="!eq" class="gp-loading">
				<NcLoadingIcon :size="32" />
			</div>
			<div v-else class="gp-modal gp-eqd">
				<div class="gp-eqd__head">
					<div class="gp-eqd__qr" :title="eq.qrUrl" v-html="qr" />
					<div class="gp-eqd__title">
						<h2>
							<span v-if="eq.code" class="gp-eqd__code">{{ eq.code }}</span>
							{{ eq.name }}
							<span v-if="eq.archived" class="gp-badge" style="--gp-badge-color: #777">{{ t('gestionprojets', 'Archivé') }}</span>
						</h2>
						<p class="gp-muted">
							{{ [eq.category, eq.location].filter(Boolean).join(' · ') }}
						</p>
						<dl class="gp-eqd__info">
							<template v-if="eq.supplier">
								<dt>{{ t('gestionprojets', 'Prestataire') }}</dt><dd>{{ eq.supplier }}</dd>
							</template>
							<template v-if="eq.contract">
								<dt>{{ t('gestionprojets', 'Contrat') }}</dt><dd>{{ eq.contract }}</dd>
							</template>
							<template v-if="eq.serial">
								<dt>{{ t('gestionprojets', 'N° de série') }}</dt><dd>{{ eq.serial }}</dd>
							</template>
							<template v-if="eq.installDate">
								<dt>{{ t('gestionprojets', 'Mise en service') }}</dt><dd>{{ formatDate(eq.installDate) }}</dd>
							</template>
						</dl>
						<p v-if="eq.notes" class="gp-eqd__notes">
							{{ eq.notes }}
						</p>
					</div>
					<div class="gp-eqd__actions">
						<NcButton @click="print">
							<template #icon>
								<PrinterIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Étiquette') }}
						</NcButton>
						<NcActions v-if="eq.canEdit">
							<NcActionButton :close-after-click="true" @click="editing = true">
								<template #icon>
									<PencilIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Modifier') }}
							</NcActionButton>
							<NcActionButton :close-after-click="true" @click="archive">
								<template #icon>
									<ArchiveIcon :size="20" />
								</template>
								{{ eq.archived ? t('gestionprojets', 'Réactiver') : t('gestionprojets', 'Archiver (hors service)') }}
							</NcActionButton>
							<NcActionButton v-if="canManage" :close-after-click="true" @click="remove">
								<template #icon>
									<DeleteIcon :size="20" />
								</template>
								{{ t('gestionprojets', 'Supprimer') }}
							</NcActionButton>
						</NcActions>
					</div>
				</div>

				<section>
					<h3>
						<CalendarClockIcon :size="20" />
						{{ t('gestionprojets', 'Maintenance préventive') }}
					</h3>
					<p v-if="!eq.plans.length" class="gp-muted gp-small">
						{{ t('gestionprojets', 'Aucun plan : ajoutez les contrôles périodiques (réglementaires ou non). La tâche de chaque échéance est créée automatiquement avant la date.') }}
					</p>
					<ul class="gp-eqd__plans">
						<li v-for="p in eq.plans" :key="p.id" :class="{ inactive: !p.active, late: p.active && p.nextDate < today }">
							<div>
								<strong>
									<span v-if="p.regulatory" :title="t('gestionprojets', 'Contrôle réglementaire')">⚖ </span>{{ p.title }}
								</strong>
								<span class="gp-muted">— {{ periodText(p) }}</span>
								<div class="gp-small">
									{{ t('gestionprojets', 'Prochaine échéance : {date}', { date: formatDate(p.nextDate) }) }}
									· {{ n('gestionprojets', 'tâche créée {n} jour avant', 'tâche créée {n} jours avant', p.leadDays, { n: p.leadDays }) }}
									<template v-if="p.assigneeName">
										· {{ p.assigneeName }}
									</template>
									<template v-if="p.lastDone">
										· {{ t('gestionprojets', 'dernière réalisation : {date}', { date: formatDate(p.lastDone) }) }}
									</template>
									<template v-if="!p.active">
										· <em>{{ t('gestionprojets', 'suspendu') }}</em>
									</template>
								</div>
							</div>
							<div v-if="eq.canEdit">
								<NcButton type="tertiary" @click="editPlan(p)">
									{{ t('gestionprojets', 'Modifier') }}
								</NcButton>
							</div>
						</li>
					</ul>
					<form v-if="planForm" class="gp-card gp-eqd__planform" @submit.prevent="savePlan">
						<div class="gp-form-row">
							<label class="gp-field">
								<span>{{ t('gestionprojets', 'Intitulé') }}</span>
								<input v-model="planForm.title" type="text" required :placeholder="t('gestionprojets', 'Contrôle annuel, nettoyage des filtres…')">
							</label>
							<label class="gp-field gp-field--small">
								<span>{{ t('gestionprojets', 'Tous les') }}</span>
								<input v-model.number="planForm.every" type="number" min="1" max="120">
							</label>
							<label class="gp-field gp-field--small">
								<span>&nbsp;</span>
								<select v-model="planForm.unit">
									<option value="day">{{ t('gestionprojets', 'jours') }}</option>
									<option value="week">{{ t('gestionprojets', 'semaines') }}</option>
									<option value="month">{{ t('gestionprojets', 'mois') }}</option>
									<option value="year">{{ t('gestionprojets', 'ans') }}</option>
								</select>
							</label>
						</div>
						<div class="gp-form-row">
							<label class="gp-field">
								<span>{{ t('gestionprojets', 'Prochaine échéance') }}</span>
								<input v-model="planForm.nextDate" type="date" required>
							</label>
							<label class="gp-field">
								<span>{{ t('gestionprojets', 'Créer la tâche (jours avant)') }}</span>
								<input v-model.number="planForm.leadDays" type="number" min="0" max="365">
							</label>
							<label class="gp-field">
								<span>{{ t('gestionprojets', 'Responsable') }}</span>
								<select v-model="planForm.assignee">
									<option value="">{{ t('gestionprojets', 'Aucun') }}</option>
									<option v-for="m in people" :key="m.id" :value="m.id">{{ m.name }}</option>
								</select>
							</label>
						</div>
						<label class="gp-field">
							<span>{{ t('gestionprojets', 'Points de contrôle (un par ligne, ajoutés en checklist)') }}</span>
							<textarea v-model="planForm.checklist" rows="3" />
						</label>
						<div class="gp-form-row gp-eqd__switches">
							<NcCheckboxRadioSwitch :checked.sync="planForm.regulatory">
								{{ t('gestionprojets', 'Contrôle réglementaire') }}
							</NcCheckboxRadioSwitch>
							<NcCheckboxRadioSwitch :checked.sync="planForm.active">
								{{ t('gestionprojets', 'Actif') }}
							</NcCheckboxRadioSwitch>
						</div>
						<div class="gp-modal__actions">
							<NcButton v-if="planForm.id" type="error" @click="deletePlan">
								{{ t('gestionprojets', 'Supprimer') }}
							</NcButton>
							<span style="flex: 1" />
							<NcButton @click="planForm = null">
								{{ t('gestionprojets', 'Annuler') }}
							</NcButton>
							<NcButton type="primary" native-type="submit" :disabled="busy">
								{{ t('gestionprojets', 'Enregistrer') }}
							</NcButton>
						</div>
					</form>
					<NcButton v-else-if="eq.canEdit" @click="editPlan(null)">
						<template #icon>
							<PlusIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Ajouter un plan de maintenance') }}
					</NcButton>
				</section>

				<section>
					<h3>
						<WrenchIcon :size="20" />
						{{ t('gestionprojets', 'Interventions') }}
					</h3>
					<form v-if="eq.canEdit" class="gp-eqd__report" @submit.prevent="report">
						<input v-model="reportTitle" type="text" :placeholder="t('gestionprojets', 'Nouvelle intervention : panne, réparation, remplacement…')">
						<NcButton native-type="submit" :disabled="!reportTitle.trim() || busy">
							{{ t('gestionprojets', 'Créer') }}
						</NcButton>
					</form>
					<p v-if="!eq.interventions.length" class="gp-muted gp-small">
						{{ t('gestionprojets', 'Aucune intervention pour le moment.') }}
					</p>
					<ul class="gp-eqd__tasks">
						<li v-for="tk in eq.interventions" :key="tk.id" @click="openTask(tk)">
							<StatusBadge :status="tk.status" />
							<span class="gp-eqd__task-title">
								<span v-if="tk.maintPlanId" :title="t('gestionprojets', 'Maintenance préventive')">🗓 </span>{{ tk.title }}
							</span>
							<span class="gp-small" :class="{ 'gp-overdue': isOverdue(tk) }">{{ formatDate(tk.endDate) }}</span>
							<AssigneeAvatars :assignees="tk.assignees" />
						</li>
					</ul>
					<ReportList v-if="eq.reports && eq.reports.length"
						:reports="eq.reports"
						:can-delete="canManage"
						@deleted="(r) => eq.reports.splice(eq.reports.indexOf(r), 1)" />
				</section>
			</div>
			<EquipmentForm v-if="editing" :equipment="eq" :categories="categories" @close="editing = false" @saved="editing = false; load(); $emit('changed')" />
		</NcModal>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, NcLoadingIcon, NcModal } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import PrinterIcon from 'vue-material-design-icons/Printer.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import ArchiveIcon from 'vue-material-design-icons/Archive.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import WrenchIcon from 'vue-material-design-icons/Wrench.vue'
import CalendarClockIcon from 'vue-material-design-icons/CalendarClock.vue'
import StatusBadge from '../StatusBadge.vue'
import AssigneeAvatars from '../AssigneeAvatars.vue'
import EquipmentForm from './EquipmentForm.vue'
import ReportList from '../ReportList.vue'
import { store, getters, actions } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { formatDate, isOverdue, todayISO, addDays } from '../../utils/dates.js'
import { qrSvg, printLabels } from '../../utils/qr.js'

export default {
	name: 'EquipmentDetail',
	components: {
		NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, NcLoadingIcon, NcModal, StatusBadge, AssigneeAvatars, EquipmentForm,
		PrinterIcon, PencilIcon, ArchiveIcon, DeleteIcon, PlusIcon, WrenchIcon, CalendarClockIcon, ReportList,
	},
	props: {
		equipmentId: { type: Number, required: true },
		categories: { type: Array, default: () => [] },
	},
	data() {
		return { eq: null, qr: '', busy: false, editing: false, planForm: null, reportTitle: '', today: todayISO() }
	},
	computed: {
		canManage() {
			return getters.canManage()
		},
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
		isOverdue,
		async load() {
			try {
				this.eq = await api.getEquipment(this.equipmentId)
				this.qr = await qrSvg(this.eq.qrUrl)
			} catch (e) {
				showError(errorMessage(e))
				this.$emit('close')
			}
		},
		periodText(p) {
			const unit = { day: this.t('gestionprojets', 'jour(s)'), week: this.t('gestionprojets', 'semaine(s)'), month: this.t('gestionprojets', 'mois'), year: this.t('gestionprojets', 'an(s)') }[p.unit]
			return this.t('gestionprojets', 'tous les {n} {unit}', { n: p.every, unit })
		},
		print() {
			printLabels([this.eq], store.project.name)
		},
		editPlan(p) {
			this.planForm = p
				? { ...p, checklist: (p.checklist || []).join('\n'), assignee: p.assignee || '' }
				: { title: '', every: 1, unit: 'year', nextDate: addDays(todayISO(), 30), leadDays: 14, assignee: '', checklist: '', regulatory: false, active: true }
		},
		async savePlan() {
			this.busy = true
			try {
				const f = this.planForm
				const data = { title: f.title, every: f.every, unit: f.unit, nextDate: f.nextDate, leadDays: f.leadDays, assignee: f.assignee || null, checklist: f.checklist, regulatory: f.regulatory, active: f.active }
				if (f.id) await api.updatePlan(this.eq.id, f.id, data)
				else await api.createPlan(this.eq.id, data)
				this.planForm = null
				await this.load()
				await actions.loadTasks(store.project.id)
				this.$emit('changed')
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async deletePlan() {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer ce plan de maintenance ? Les tâches déjà créées sont conservées.'))) return
			try {
				await api.deletePlan(this.eq.id, this.planForm.id)
				this.planForm = null
				await this.load()
				this.$emit('changed')
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async report() {
			this.busy = true
			try {
				await api.createIntervention(this.eq.id, { title: this.reportTitle.trim() })
				this.reportTitle = ''
				await this.load()
				await actions.loadTasks(store.project.id)
				this.$emit('changed')
				showSuccess(this.t('gestionprojets', 'Intervention créée'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		openTask(tk) {
			if (tk.projectId === store.project?.id) {
				actions.openTask(tk.id)
				this.$emit('close')
			} else {
				this.$router.push({ name: 'task', params: { id: tk.projectId, taskId: tk.id } })
			}
		},
		async archive() {
			try {
				await api.updateEquipment(this.eq.id, { archived: !this.eq.archived })
				await this.load()
				this.$emit('changed')
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove() {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer « {name} » et ses plans de maintenance ? Les interventions restent dans le projet.', { name: this.eq.name }))) return
			try {
				await api.deleteEquipment(this.eq.id)
				this.$emit('changed')
				this.$emit('close')
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-eqd {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
		margin: 8px 0;
	}

	&__head {
		display: flex;
		gap: 16px;
		align-items: flex-start;
	}

	&__qr {
		flex: 0 0 120px;
		width: 120px;
		height: 120px;

		:deep(svg) {
			width: 100%;
			height: 100%;
		}
	}

	&__title {
		flex: 1 1 auto;
		min-width: 0;

		h2 {
			margin: 0;
			display: flex;
			gap: 8px;
			align-items: center;
			flex-wrap: wrap;
		}

		p {
			margin: 2px 0 6px;
		}
	}

	&__code {
		font-family: monospace;
		background: var(--color-background-dark);
		padding: 0 6px;
		border-radius: 4px;
	}

	&__info {
		display: grid;
		grid-template-columns: auto 1fr;
		gap: 2px 12px;
		margin: 0;

		dt {
			color: var(--color-text-maxcontrast);
		}

		dd {
			margin: 0;
		}
	}

	&__notes {
		white-space: pre-wrap;
	}

	&__actions {
		display: flex;
		gap: 4px;
	}

	&__plans, &__tasks {
		list-style: none;
		margin: 0 0 8px;
		padding: 0;

		li {
			display: flex;
			gap: 10px;
			align-items: center;
			justify-content: space-between;
			padding: 6px 0;
			border-bottom: 1px solid var(--color-border);
		}
	}

	&__plans li {
		&.inactive {
			opacity: .6;
		}

		&.late strong {
			color: #c9302c;
		}
	}

	&__tasks li {
		cursor: pointer;
		justify-content: flex-start;

		&:hover {
			background: var(--color-background-hover);
		}
	}

	&__task-title {
		flex: 1 1 auto;
	}

	&__planform {
		display: flex;
		flex-direction: column;
		gap: 8px;
		margin-bottom: 8px;
	}

	&__switches {
		gap: 24px;
	}

	&__report {
		display: flex;
		gap: 8px;
		margin-bottom: 8px;

		input {
			flex: 1;
			margin: 0;
		}
	}
}

.gp-field--small {
	flex: 0 1 120px !important;
}
</style>
