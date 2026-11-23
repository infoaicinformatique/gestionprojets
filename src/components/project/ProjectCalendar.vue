<template>
	<div class="gp-cal">
		<div class="gp-toolbar">
			<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Mois précédent')" @click="shift(-1)">
				<template #icon>
					<ChevronLeftIcon :size="20" />
				</template>
			</NcButton>
			<strong class="gp-cal__title">{{ title }}</strong>
			<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Mois suivant')" @click="shift(1)">
				<template #icon>
					<ChevronRightIcon :size="20" />
				</template>
			</NcButton>
			<NcButton type="tertiary" @click="month = todayMonth()">
				{{ t('gestionprojets', 'Aujourd\'hui') }}
			</NcButton>
			<span class="spacer" />
			<span v-if="store.config.calendarEnabled" class="gp-muted gp-cal__hint">
				{{ t('gestionprojets', 'Ce projet apparaît automatiquement dans l\'application Agenda et dans vos clients CalDAV (« Projet : {name} ») ; déplacer un événement y replanifie la tâche.', { name: store.project.name }) }}
			</span>
		</div>
		<div class="gp-cal__grid">
			<div v-for="d in weekdays" :key="d" class="gp-cal__wd">
				{{ d }}
			</div>
			<div v-for="cell in cells"
				:key="cell.date"
				class="gp-cal__cell"
				:class="{ out: !cell.inMonth, today: cell.date === today, weekend: cell.weekend }"
				@dblclick="create(cell.date)">
				<div class="gp-cal__day">
					{{ cell.day }}
				</div>
				<button v-for="task in cell.tasks.slice(0, 4)"
					:key="task.id"
					class="gp-cal__task"
					:class="{ done: task.status === 'done', start: task.startDate === cell.date, milestone: task.type === 'milestone' }"
					:style="{ '--c': task.color || store.project.color }"
					:title="task.title"
					@click="open(task)">
					{{ task.type === 'milestone' ? '◆ ' : '' }}{{ task.title }}
				</button>
				<span v-if="cell.tasks.length > 4" class="gp-muted gp-cal__more">+{{ cell.tasks.length - 4 }}</span>
			</div>
		</div>
		<TaskFormModal v-if="newDate" :defaults="{ startDate: newDate, endDate: newDate }" @close="newDate = null" />
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import ChevronLeftIcon from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import TaskFormModal from '../TaskFormModal.vue'
import { store, getters, actions } from '../../store/index.js'
import { todayISO, addDays, startOfWeek, parseDate } from '../../utils/dates.js'

export default {
	name: 'ProjectCalendar',
	components: { NcButton, ChevronLeftIcon, ChevronRightIcon, TaskFormModal },
	data() {
		return {
			store,
			month: this.todayMonth(),
			today: todayISO(),
			newDate: null,
			weekdays: ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'],
		}
	},
	computed: {
		title() {
			return parseDate(this.month + '-01').toLocaleDateString('fr-FR', { month: 'long', year: 'numeric', timeZone: 'UTC' })
		},
		cells() {
			const first = this.month + '-01'
			let d = startOfWeek(first)
			const out = []
			const tasks = store.tasks.filter((t) => t.startDate && t.endDate && !getters.hasChildren(t.id))
			for (let i = 0; i < 42; i++) {
				const wd = parseDate(d).getUTCDay()
				out.push({
					date: d,
					day: Number(d.slice(8)),
					inMonth: d.slice(0, 7) === this.month,
					weekend: !store.config.workingDays.includes(wd),
					tasks: tasks.filter((t) => t.startDate <= d && t.endDate >= d)
						.sort((a, b) => a.startDate.localeCompare(b.startDate) || a.id - b.id),
				})
				d = addDays(d, 1)
				if (i === 34 && d.slice(0, 7) !== this.month) break
			}
			return out
		},
	},
	methods: {
		todayMonth() {
			return todayISO().slice(0, 7)
		},
		shift(n) {
			const [y, m] = this.month.split('-').map(Number)
			const date = new Date(Date.UTC(y, m - 1 + n, 1))
			this.month = date.toISOString().slice(0, 7)
		},
		open(task) {
			actions.openTask(task.id)
		},
		create(date) {
			if (getters.canEdit()) this.newDate = date
		},
	},
}
</script>

<style scoped lang="scss">
.gp-cal {
	&__title {
		font-size: 18px;
		text-transform: capitalize;
		min-width: 160px;
		text-align: center;
	}

	&__hint {
		font-size: 12px;
	}

	&__grid {
		display: grid;
		grid-template-columns: repeat(7, minmax(0, 1fr));
		border-left: 1px solid var(--color-border);
		border-top: 1px solid var(--color-border);
	}

	&__wd {
		padding: 4px 6px;
		font-size: 12px;
		color: var(--color-text-maxcontrast);
		border-right: 1px solid var(--color-border);
		border-bottom: 1px solid var(--color-border);
		text-transform: capitalize;
	}

	&__cell {
		min-height: 110px;
		padding: 2px 3px;
		border-right: 1px solid var(--color-border);
		border-bottom: 1px solid var(--color-border);
		display: flex;
		flex-direction: column;
		gap: 2px;
		overflow: hidden;

		&.out {
			background: var(--color-background-dark);
			opacity: .7;
		}

		&.weekend {
			background: var(--color-background-hover);
		}

		&.today .gp-cal__day {
			background: var(--color-primary-element);
			color: var(--color-primary-element-text);
			border-radius: 50%;
		}
	}

	&__day {
		font-size: 12px;
		width: 22px;
		height: 22px;
		line-height: 22px;
		text-align: center;
	}

	&__task {
		display: block;
		width: 100%;
		min-height: 0;
		height: 20px;
		margin: 0;
		padding: 0 4px;
		border: none;
		border-radius: 3px;
		font-size: 11px;
		text-align: left;
		background: color-mix(in srgb, var(--c) 25%, var(--color-main-background));
		border-left: 3px solid var(--c);
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		cursor: pointer;

		&.done {
			text-decoration: line-through;
			opacity: .6;
		}

		&.milestone {
			font-weight: bold;
		}
	}

	&__more {
		font-size: 11px;
	}
}
</style>
