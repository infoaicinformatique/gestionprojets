<template>
	<div class="gp-page gp-absences">
		<h2>{{ t('gestionprojets', 'Absences et astreintes') }}</h2>
		<p class="gp-muted">
			{{ t('gestionprojets', 'Les absences réduisent la capacité dans le plan de charge, et un avertissement s\'affiche quand une tâche est affectée à une personne absente. Les astreintes sont indiquées pour information. Chacun peut aussi importer ses absences depuis son agenda (paramètres personnels).') }}
		</p>

		<p v-if="todayAbsent.length" class="gp-absences__today">
			<strong>{{ t('gestionprojets', 'Aujourd\'hui :') }}</strong>
			<span v-for="a in todayAbsent" :key="a.id">{{ kindOf(a.kind).icon }} {{ a.displayName }}</span>
		</p>

		<form class="gp-card gp-absences__form" @submit.prevent="add">
			<label v-if="canManage" class="gp-field">
				<span>{{ t('gestionprojets', 'Personne') }}</span>
				<select v-model="form.userId">
					<option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
				</select>
			</label>
			<label class="gp-field">
				<span>{{ t('gestionprojets', 'Du') }}</span>
				<input v-model="form.startDate" type="date" required>
			</label>
			<label class="gp-field">
				<span>{{ t('gestionprojets', 'Au') }}</span>
				<input v-model="form.endDate" type="date" required :min="form.startDate">
			</label>
			<label class="gp-field">
				<span>{{ t('gestionprojets', 'Type') }}</span>
				<select v-model="form.kind">
					<option v-for="k in kinds" :key="k.id" :value="k.id">{{ k.icon }} {{ k.label }}</option>
				</select>
			</label>
			<label class="gp-field gp-absences__note">
				<span>{{ t('gestionprojets', 'Note') }}</span>
				<input v-model="form.note" type="text">
			</label>
			<NcButton type="primary" native-type="submit" :disabled="busy">
				{{ t('gestionprojets', 'Ajouter') }}
			</NcButton>
		</form>

		<div class="gp-absences__timeline gp-card">
			<div class="gp-absences__nav">
				<NcButton type="tertiary" @click="shift(-28)">
					‹
				</NcButton>
				<strong>{{ formatDate(from) }} → {{ formatDate(to) }}</strong>
				<NcButton type="tertiary" @click="shift(28)">
					›
				</NcButton>
			</div>
			<div class="gp-absences__grid" :style="{ gridTemplateColumns: '180px repeat(' + days.length + ', 1fr)' }">
				<div />
				<div v-for="d in days" :key="'h' + d.date" class="gp-absences__day" :class="{ weekend: d.weekend, today: d.date === today }">
					<span v-if="d.first">{{ d.label }}</span>
				</div>
				<template v-for="p in rows">
					<div :key="'n' + p.id" class="gp-absences__name">
						{{ p.name }}
					</div>
					<div v-for="d in days"
						:key="p.id + d.date"
						class="gp-absences__cell"
						:class="{ weekend: d.weekend }"
						:style="cellStyle(p.id, d.date)"
						:title="cellTitle(p.id, d.date)" />
				</template>
			</div>
			<div class="gp-absences__legend">
				<span v-for="k in kinds" :key="k.id"><i :style="{ background: k.color }" /> {{ k.label }}</span>
			</div>
		</div>

		<table class="gp-table">
			<thead>
				<tr>
					<th>{{ t('gestionprojets', 'Personne') }}</th>
					<th>{{ t('gestionprojets', 'Du') }}</th>
					<th>{{ t('gestionprojets', 'Au') }}</th>
					<th>{{ t('gestionprojets', 'Type') }}</th>
					<th>{{ t('gestionprojets', 'Note') }}</th>
					<th />
				</tr>
			</thead>
			<tbody>
				<tr v-for="a in absences" :key="a.id">
					<td>{{ a.displayName }}</td>
					<td>{{ formatDate(a.startDate) }}</td>
					<td>{{ formatDate(a.endDate) }}</td>
					<td>{{ kindOf(a.kind).icon }} {{ kindOf(a.kind).label }}</td>
					<td>
						{{ a.note }}
						<span v-if="a.source === 'calendar'" class="gp-muted gp-small">({{ t('gestionprojets', 'agenda') }})</span>
					</td>
					<td>
						<NcButton v-if="(a.userId === uid || canManage) && a.source !== 'calendar'"
							type="tertiary"
							:aria-label="t('gestionprojets', 'Supprimer')"
							@click="remove(a)">
							<template #icon>
								<DeleteIcon :size="18" />
							</template>
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { store, actions } from '../store/index.js'
import { api, errorMessage } from '../services/api.js'
import { formatDate, todayISO, addDays, startOfWeek, weekday } from '../utils/dates.js'
import { ABSENCE_KINDS, kindOf } from '../utils/absences.js'

export default {
	name: 'Absences',
	components: { NcButton, DeleteIcon },
	data() {
		const uid = getCurrentUser()?.uid
		const from = startOfWeek(todayISO())
		return {
			uid, from, to: addDays(from, 55), today: todayISO(), kinds: ABSENCE_KINDS, absences: [], resources: [], busy: false,
			form: { userId: uid, startDate: todayISO(), endDate: todayISO(), kind: 'leave', note: '' },
		}
	},
	computed: {
		canManage() {
			return !!store.config.canManageResources
		},
		people() {
			const list = this.resources.filter((r) => r.userId).map((r) => ({ id: r.userId, name: r.displayName }))
			if (!list.some((p) => p.id === this.uid)) list.unshift({ id: this.uid, name: getCurrentUser()?.displayName || this.uid })
			return list.sort((a, b) => a.name.localeCompare(b.name))
		},
		rows() {
			const ids = new Set([...this.people.map((p) => p.id), ...this.absences.map((a) => a.userId)])
			return [...ids].map((id) => ({ id, name: this.people.find((p) => p.id === id)?.name || this.absences.find((a) => a.userId === id)?.displayName || id }))
				.sort((a, b) => a.name.localeCompare(b.name))
		},
		days() {
			const out = []
			for (let d = this.from; d <= this.to; d = addDays(d, 1)) {
				const wd = weekday(d)
				out.push({ date: d, weekend: wd === 0 || wd === 6, first: wd === 1, label: formatDate(d, { day: 'numeric', month: 'short' }) })
			}
			return out
		},
		todayAbsent() {
			return this.absences.filter((a) => a.startDate <= this.today && a.endDate >= this.today)
		},
	},
	created() {
		this.load()
		api.listResources?.().then((r) => { this.resources = r }).catch(() => {})
	},
	methods: {
		formatDate,
		kindOf,
		async load() {
			try {
				this.absences = await api.listAbsences(this.from, this.to)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		shift(n) {
			this.from = addDays(this.from, n)
			this.to = addDays(this.to, n)
			this.load()
		},
		absenceOn(uid, date) {
			return this.absences.find((a) => a.userId === uid && a.startDate <= date && a.endDate >= date)
		},
		cellStyle(uid, date) {
			const a = this.absenceOn(uid, date)
			return a ? { background: kindOf(a.kind).color, opacity: a.informative ? 0.5 : 0.85 } : {}
		},
		cellTitle(uid, date) {
			const a = this.absenceOn(uid, date)
			return a ? `${a.displayName} — ${kindOf(a.kind).label}${a.note ? ' : ' + a.note : ''} (${formatDate(a.startDate)} → ${formatDate(a.endDate)})` : formatDate(date)
		},
		async add() {
			this.busy = true
			try {
				await api.createAbsence({ ...this.form, userId: this.canManage ? this.form.userId : this.uid })
				this.form.note = ''
				await this.load()
				await actions.loadAbsences(true)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.busy = false
			}
		},
		async remove(a) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer cette absence ?'))) return
			try {
				await api.deleteAbsence(a.id)
				await this.load()
				await actions.loadAbsences(true)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-absences {
	padding: 16px 16px 16px 56px;
	display: flex;
	flex-direction: column;
	gap: 14px;

	h2 {
		margin: 0;
	}

	&__today {
		display: flex;
		gap: 12px;
		flex-wrap: wrap;
		margin: 0;
	}

	&__form {
		display: flex;
		gap: 10px;
		align-items: flex-end;
		flex-wrap: wrap;

		input, select {
			margin: 0;
		}
	}

	&__note {
		flex: 1 1 200px;
	}

	&__nav {
		display: flex;
		align-items: center;
		gap: 10px;
		margin-bottom: 6px;
	}

	&__grid {
		display: grid;
		gap: 1px;
		font-size: 11px;
		overflow-x: auto;
	}

	&__day {
		min-height: 18px;
		white-space: nowrap;
		color: var(--color-text-maxcontrast);

		&.today {
			border-bottom: 2px solid var(--color-primary-element);
		}
	}

	&__name {
		font-size: 13px;
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
		padding-right: 6px;
	}

	&__cell {
		min-height: 20px;
		background: var(--color-background-hover);
		border-radius: 2px;

		&.weekend {
			background: var(--color-background-dark);
		}
	}

	&__legend {
		display: flex;
		gap: 14px;
		flex-wrap: wrap;
		margin-top: 8px;
		font-size: 12px;

		i {
			display: inline-block;
			width: 12px;
			height: 12px;
			border-radius: 2px;
			vertical-align: middle;
		}
	}
}
</style>
