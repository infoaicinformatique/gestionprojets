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
		<NcCheckboxRadioSwitch :checked="value.hideDone" @update:checked="update('hideDone', $event)">
			{{ t('gestionprojets', 'Masquer terminées') }}
		</NcCheckboxRadioSwitch>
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

export const emptyFilters = () => ({ search: '', statuses: [], assignee: null, label: null, hideDone: false, mine: false })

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
	if (f.hideDone && (task.status === 'done' || task.status === 'cancelled')) return false
	if (f.assignee && !task.assignees.some((a) => a.resourceId === f.assignee)) return false
	if (f.label && !task.labels.includes(f.label)) return false
	if (f.mine) {
		const uid = getCurrentUser()?.uid
		if (!task.assignees.some((a) => a.resource?.userId === uid)) return false
	}
	return true
}

export const isFiltering = (f) => !!(f.search || f.statuses?.length || f.assignee || f.label || f.hideDone || f.mine)

export default {
	name: 'TaskFilters',
	components: { NcCheckboxRadioSwitch, NcSelect, NcTextField, MagnifyIcon },
	props: {
		value: { type: Object, required: true },
	},
	data() {
		return { statuses: TASK_STATUSES }
	},
	computed: {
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
}
</style>
