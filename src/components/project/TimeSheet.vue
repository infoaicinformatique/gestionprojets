<template>
	<div class="gp-timesheet">
		<form v-if="canEdit" class="gp-timesheet__form gp-card" @submit.prevent="add">
			<NcSelect v-model="form.task"
				:options="taskOptions"
				label="label"
				:input-label="t('gestionprojets', 'Tâche')"
				:placeholder="t('gestionprojets', 'Choisir une tâche')"
				class="gp-timesheet__task" />
			<label class="gp-field">
				<span>{{ t('gestionprojets', 'Date') }}</span>
				<input v-model="form.date" type="date" required>
			</label>
			<label class="gp-field gp-timesheet__hours">
				<span>{{ t('gestionprojets', 'Heures') }}</span>
				<input v-model.number="form.hours"
					type="number"
					min="0.25"
					max="24"
					step="0.25"
					required>
			</label>
			<label class="gp-field gp-timesheet__comment">
				<span>{{ t('gestionprojets', 'Commentaire') }}</span>
				<input v-model="form.comment" type="text">
			</label>
			<NcButton type="primary" native-type="submit" :disabled="!form.task || !form.hours">
				{{ t('gestionprojets', 'Ajouter') }}
			</NcButton>
		</form>

		<div class="gp-toolbar">
			<NcSelect :aria-label-combobox="t('gestionprojets', 'Période')" v-model="period"
				:options="periods"
				label="label"
				:reduce="(p) => p.id"
				:clearable="false" />
			<span class="spacer" />
			<strong>{{ t('gestionprojets', 'Total : {h}', { h: formatHours(total) }) }}</strong>
			<NcButton type="tertiary" @click="exportCsv">
				<template #icon>
					<FileDelimitedIcon :size="20" />
				</template>
				CSV
			</NcButton>
		</div>

		<div class="gp-timesheet__layout">
			<table class="gp-table">
				<thead>
					<tr>
						<th>{{ t('gestionprojets', 'Date') }}</th>
						<th>{{ t('gestionprojets', 'Personne') }}</th>
						<th>{{ t('gestionprojets', 'Tâche') }}</th>
						<th>{{ t('gestionprojets', 'Commentaire') }}</th>
						<th class="num">
							{{ t('gestionprojets', 'Heures') }}
						</th>
						<th />
					</tr>
				</thead>
				<tbody>
					<tr v-if="!entries.length">
						<td colspan="6" class="gp-muted">
							{{ t('gestionprojets', 'Aucune saisie sur la période') }}
						</td>
					</tr>
					<tr v-for="e in entries" :key="e.id">
						<td>{{ formatDate(e.date) }}</td>
						<td>
							<NcUserBubble :user="e.userId" :display-name="e.userDisplayName" />
						</td>
						<td>
							<a href="#" @click.prevent="openTask(e.taskId)">{{ taskTitle(e.taskId) }}</a>
						</td>
						<td class="gp-muted">
							{{ e.comment }}
						</td>
						<td class="num">
							{{ formatHours(e.hours) }}
						</td>
						<td>
							<NcButton v-if="canDelete(e)"
								type="tertiary"
								:aria-label="t('gestionprojets', 'Supprimer')"
								@click="remove(e)">
								<template #icon>
									<DeleteIcon :size="18" />
								</template>
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
			<aside class="gp-card gp-timesheet__summary">
				<h3>{{ t('gestionprojets', 'Par personne') }}</h3>
				<div v-for="u in byUser" :key="u.id" class="gp-sum-row">
					<span>{{ u.name }}</span><strong>{{ formatHours(u.hours) }}</strong>
				</div>
				<h3>{{ t('gestionprojets', 'Par tâche') }}</h3>
				<div v-for="tk in byTask" :key="tk.id" class="gp-sum-row">
					<span>{{ tk.name }}</span><strong>{{ formatHours(tk.hours) }}</strong>
				</div>
			</aside>
		</div>
	</div>
</template>

<script>
import { NcButton, NcSelect, NcUserBubble } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import FileDelimitedIcon from 'vue-material-design-icons/FileDelimited.vue'
import { api, errorMessage } from '../../services/api.js'
import { store, getters, actions } from '../../store/index.js'
import { formatDate, formatHours, todayISO, startOfWeek, startOfMonth, addDays } from '../../utils/dates.js'

export default {
	name: 'TimeSheet',
	components: { NcButton, NcSelect, NcUserBubble, DeleteIcon, FileDelimitedIcon },
	data() {
		return {
			entries: [],
			period: 'month',
			periods: [
				{ id: 'week', label: this.t('gestionprojets', 'Cette semaine') },
				{ id: 'month', label: this.t('gestionprojets', 'Ce mois-ci') },
				{ id: 'last30', label: this.t('gestionprojets', '30 derniers jours') },
				{ id: 'all', label: this.t('gestionprojets', 'Tout') },
			],
			form: { task: null, date: todayISO(), hours: 1, comment: '' },
		}
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
		taskOptions() {
			return getters.tree()
				.filter(({ task }) => !getters.hasChildren(task.id) && task.type !== 'milestone')
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
		range() {
			const today = todayISO()
			switch (this.period) {
			case 'week': return { from: startOfWeek(today), to: addDays(startOfWeek(today), 6) }
			case 'month': return { from: startOfMonth(today), to: addDays(startOfMonth(addDays(startOfMonth(today), 32)), -1) }
			case 'last30': return { from: addDays(today, -30), to: today }
			default: return {}
			}
		},
		total() {
			return this.entries.reduce((s, e) => s + e.hours, 0)
		},
		byUser() {
			const m = {}
			for (const e of this.entries) {
				m[e.userId] = m[e.userId] || { id: e.userId, name: e.userDisplayName, hours: 0 }
				m[e.userId].hours += e.hours
			}
			return Object.values(m).sort((a, b) => b.hours - a.hours)
		},
		byTask() {
			const m = {}
			for (const e of this.entries) {
				m[e.taskId] = m[e.taskId] || { id: e.taskId, name: this.taskTitle(e.taskId), hours: 0 }
				m[e.taskId].hours += e.hours
			}
			return Object.values(m).sort((a, b) => b.hours - a.hours)
		},
	},
	watch: {
		period() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		formatHours,
		taskTitle(id) {
			return getters.taskById(id)?.title || '#' + id
		},
		openTask(id) {
			actions.openTask(id)
		},
		canDelete(e) {
			return this.canEdit && (e.userId === getCurrentUser()?.uid || getters.canManage())
		},
		async load() {
			this.entries = await api.projectTimeEntries(store.project.id, this.range)
		},
		async add() {
			try {
				const e = await api.addTimeEntry(this.form.task.id, { date: this.form.date, hours: this.form.hours, comment: this.form.comment })
				this.entries.unshift(e)
				this.form.comment = ''
				await actions.loadTasks(store.project.id)
				actions.touch()
			} catch (err) {
				showError(errorMessage(err))
			}
		},
		async remove(e) {
			await api.deleteTimeEntry(e.id)
			this.entries = this.entries.filter((x) => x.id !== e.id)
			actions.touch()
		},
		exportCsv() {
			const rows = [['Date', 'Personne', 'Tâche', 'Commentaire', 'Heures']]
			for (const e of this.entries) {
				rows.push([e.date, e.userDisplayName, this.taskTitle(e.taskId), e.comment || '', String(e.hours).replace('.', ',')])
			}
			const csv = rows.map((r) => r.map((v) => '"' + String(v).replace(/"/g, '""') + '"').join(';')).join('\r\n')
			const a = document.createElement('a')
			a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }))
			a.download = 'temps-' + store.project.name.replace(/[^\w\- ]+/g, '_') + '.csv'
			a.click()
		},
	},
}
</script>

<style scoped lang="scss">
.gp-timesheet {
	&__form {
		display: flex;
		gap: 12px;
		align-items: flex-end;
		flex-wrap: wrap;
		margin-bottom: 16px;
	}

	&__task {
		min-width: 260px;
		flex: 2 1 260px;
	}

	&__hours {
		width: 90px;
	}

	&__comment {
		flex: 2 1 200px;
	}

	&__layout {
		display: grid;
		grid-template-columns: minmax(0, 1fr) 280px;
		gap: 16px;
		align-items: start;

		@media (max-width: 1100px) {
			grid-template-columns: 1fr;
		}
	}

	&__summary h3 + .gp-sum-row {
		margin-top: 0;
	}

	&__summary h3:not(:first-child) {
		margin-top: 16px;
	}
}

.gp-sum-row {
	display: flex;
	justify-content: space-between;
	gap: 8px;
	padding: 3px 0;
	font-size: 13px;

	span {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}
</style>
