<template>
	<div class="gp-timeline">
		<div class="gp-toolbar">
			<NcSelect :aria-label-combobox="t('gestionprojets', 'Type d\'activité')" v-model="type"
				:options="types"
				label="label"
				:reduce="(o) => o.id"
				:clearable="false"
				class="gp-timeline__filter" />
		</div>
		<ActivityList :events="filtered" />
		<div class="gp-timeline__more">
			<NcButton v-if="hasMore" :disabled="loading" @click="loadMore">
				{{ t('gestionprojets', 'Charger plus') }}
			</NcButton>
			<NcLoadingIcon v-if="loading" />
		</div>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import ActivityList from '../ActivityList.vue'
import { api } from '../../services/api.js'
import { store } from '../../store/index.js'

const GROUPS = {
	tasks: ['task_created', 'task_updated', 'task_deleted', 'task_rescheduled', 'dependency_added'],
	status: ['task_status', 'project_status', 'checklist_done'],
	comments: ['comment_added'],
	files: ['attachment_added', 'attachment_removed'],
	team: ['member_added', 'member_removed', 'member_role', 'owner_changed', 'task_assigned'],
	time: ['time_logged'],
}

export default {
	name: 'ActivityTimeline',
	components: { NcButton, NcLoadingIcon, NcSelect, ActivityList },
	data() {
		return {
			events: [],
			loading: false,
			hasMore: true,
			type: 'all',
			types: [
				{ id: 'all', label: this.t('gestionprojets', 'Toute l\'activité') },
				{ id: 'tasks', label: this.t('gestionprojets', 'Tâches et planning') },
				{ id: 'status', label: this.t('gestionprojets', 'Changements de statut') },
				{ id: 'comments', label: this.t('gestionprojets', 'Commentaires') },
				{ id: 'files', label: this.t('gestionprojets', 'Pièces jointes') },
				{ id: 'team', label: this.t('gestionprojets', 'Équipe et affectations') },
				{ id: 'time', label: this.t('gestionprojets', 'Temps saisi') },
			],
		}
	},
	computed: {
		filtered() {
			return this.type === 'all' ? this.events : this.events.filter((e) => GROUPS[this.type].includes(e.action))
		},
	},
	created() {
		this.loadMore()
	},
	methods: {
		async loadMore() {
			this.loading = true
			try {
				const before = this.events.length ? this.events[this.events.length - 1].id : undefined
				const list = await api.projectEvents(store.project.id, { before, limit: 50 })
				this.events.push(...list)
				this.hasMore = list.length === 50
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-timeline {
	max-width: 900px;

	&__filter {
		min-width: 260px;
	}

	&__more {
		display: flex;
		justify-content: center;
		padding: 16px;
	}
}
</style>
