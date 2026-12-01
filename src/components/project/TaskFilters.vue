<template>
	<div class="gp-filters">
		<NcTextField :value="value.search"
			:label="t('gestionprojets', 'Rechercher')"
			trailing-button-icon="close"
			:show-trailing-button="!!value.search"
			class="gp-filters__search"
			@update:value="update('search', $event)"
			@trailing-button-click="update('search', '')">
			<MagnifyIcon :size="16" />
		</NcTextField>
		<NcSelect :aria-label-combobox="t('gestionprojets', 'Filtrer par statut')" :value="value.statuses"
			:options="statuses"
			:multiple="true"
			label="label"
			:reduce="(s) => s.id"
			:placeholder="t('gestionprojets', 'Tous les statuts')"
			class="gp-filters__select"
			@input="update('statuses', $event)" />
		<NcSelect :aria-label-combobox="t('gestionprojets', 'Filtrer par personne')" :value="value.assignee"
			:options="assigneeOptions"
			label="label"
			:reduce="(s) => s.id"
			:placeholder="t('gestionprojets', 'Toutes les personnes')"
			class="gp-filters__select"
			@input="update('assignee', $event)" />
		<NcSelect :aria-label-combobox="t('gestionprojets', 'Filtrer par étiquette')" v-if="labels.length"
			:value="value.label"
			:options="labels"
			label="name"
			:reduce="(l) => l.id"
			:placeholder="t('gestionprojets', 'Étiquette')"
			class="gp-filters__select"
			@input="update('label', $event)" />
		<NcSelect v-if="showCompletion"
			:value="value.completion || 'open'"
			:options="completionOptions"
			label="label"
			:reduce="(o) => o.id"
			:clearable="false"
			:searchable="false"
			:aria-label-combobox="t('gestionprojets', 'Tâches affichées')"
			class="gp-filters__completion"
			@input="update('completion', $event)" />
		<NcCheckboxRadioSwitch :checked="value.mine" @update:checked="update('mine', $event)">
			{{ t('gestionprojets', 'Mes tâches') }}
		</NcCheckboxRadioSwitch>
	</div>
</template>

<script>
import { NcCheckboxRadioSwitch, NcSelect, NcTextField } from '@nextcloud/vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import { getCurrentUser } from '@nextcloud/auth'
import { TASK_STATUSES } from '../../utils/constants.js'
import { store } from '../../store/index.js'

export const emptyFilters = () => ({ search: '', statuses: [], assignee: null, label: null, completion: 'open', mine: false })

export const isFinished = (task) => task.status === 'done' || task.status === 'cancelled'

/** Filtre « terminées » : open (non terminées, par défaut), done (terminées ou annulées) ou all */
export const matchCompletion = (task, completion) => (completion === 'done' ? isFinished(task) : completion === 'all' ? true : !isFinished(task))

/** Filtres d'une vue enregistrée avant l'apparition du choix « terminées » (case « Masquer terminées ») */
export function normalizeFilters(f) {
	const out = { ...emptyFilters(), ...f }
	if (!('completion' in (f || {})) && 'hideDone' in (f || {})) {
		out.completion = f.hideDone ? 'open' : 'all'
	}
	delete out.hideDone
	return out
}

/**
 * Applique les filtres à une tâche.
 */
export function matchTask(task, f) {
	if (f.search) {
		const s = f.search.toLowerCase()
		if (!task.title.toLowerCase().includes(s) && !(task.description || '').toLowerCase().includes(s) && String(task.id) !== s.replace('#', '')) {
			return false
		}
	}
	if (f.statuses?.length && !f.statuses.includes(task.status)) return false
	if (!matchCompletion(task, f.completion || 'open')) return false
	if (f.assignee && !task.assignees.some((a) => a.resourceId === f.assignee)) return false
	if (f.label && !task.labels.includes(f.label)) return false
	if (f.mine) {
		const uid = getCurrentUser()?.uid
		if (!task.assignees.some((a) => a.resource?.userId === uid)) return false
	}
	return true
}

/** Filtres qui mettent la liste à plat (le choix « terminées » garde l'arborescence) */
export const isFiltering = (f) => !!(f.search || f.statuses?.length || f.assignee || f.label || f.mine)

export default {
	name: 'TaskFilters',
	components: { NcCheckboxRadioSwitch, NcSelect, NcTextField, MagnifyIcon },
	props: {
		value: { type: Object, required: true },
		/** Liste : choix des tâches terminées ou non (le Kanban a sa colonne « Terminée ») */
		showCompletion: { type: Boolean, default: true },
	},
	data() {
		return { statuses: TASK_STATUSES }
	},
	computed: {
		completionOptions() {
			const tasks = (store.tasks || []).filter((t) => t.type !== 'phase')
			const done = tasks.filter(isFinished).length
			return [
				{ id: 'open', label: this.t('gestionprojets', 'Non terminées ({n})', { n: tasks.length - done }) },
				{ id: 'done', label: this.t('gestionprojets', 'Terminées ({n})', { n: done }) },
				{ id: 'all', label: this.t('gestionprojets', 'Toutes les tâches ({n})', { n: tasks.length }) },
			]
		},
		labels() {
			return store.project?.labels || []
		},
		assigneeOptions() {
			const map = new Map()
			for (const t of store.tasks) {
				for (const a of t.assignees) {
					if (a.resource) map.set(a.resourceId, { id: a.resourceId, label: a.resource.displayName })
				}
			}
			return [...map.values()].sort((a, b) => a.label.localeCompare(b.label))
		},
	},
	methods: {
		update(key, val) {
			this.$emit('input', { ...this.value, [key]: val })
		},
	},
}
</script>

<style scoped lang="scss">
.gp-filters {
	display: flex;
	gap: 8px;
	align-items: center;
	flex-wrap: wrap;

	&__search {
		max-width: 220px;
	}

	&__select {
		min-width: 170px;
		max-width: 240px;
	}

	&__completion {
		min-width: 210px;
		max-width: 260px;
		flex: 0 0 auto;
	}
}
</style>
