<template>
	<section class="gp-card gp-meetings">
		<h3>
			<CalendarAccountIcon :size="18" />
			{{ t('gestionprojets', 'Réunions (Agenda)') }}
			<span class="gp-spacer" />
			<NcButton v-if="canEdit"
				type="tertiary"
				:aria-label="t('gestionprojets', 'Planifier une réunion')"
				:title="t('gestionprojets', 'Planifier une réunion')"
				@click="showNew = true">
				<template #icon>
					<CalendarPlusIcon :size="20" />
				</template>
			</NcButton>
		</h3>
		<div v-if="meetings === null" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<p v-else-if="!meetings.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucune réunion prévue dans vos agendas pour ce projet.') }}
		</p>
		<ul class="gp-meetings__list">
			<li v-for="m in meetings" :key="m.uid">
				<div class="gp-meetings__date">
					<span>{{ day(m.start) }}</span>
					<strong>{{ hour(m.start) }}</strong>
				</div>
				<div class="gp-meetings__main">
					<a :href="m.url" target="_blank">{{ m.title }}</a>
					<div class="gp-muted">
						{{ n('gestionprojets', '{n} participant', '{n} participants', m.attendees, { n: m.attendees }) }}
						<template v-if="m.location">
							·
							<a v-if="/^https?:/.test(m.location)" :href="m.location" target="_blank">{{ isTalk(m.location) ? t('gestionprojets', 'Talk') : t('gestionprojets', 'lien') }}</a>
							<template v-else>
								{{ m.location }}
							</template>
						</template>
					</div>
				</div>
			</li>
		</ul>
		<MeetingModal v-if="showNew" :project="project" @created="load" @close="showNew = false" />
	</section>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import CalendarAccountIcon from 'vue-material-design-icons/CalendarAccount.vue'
import CalendarPlusIcon from 'vue-material-design-icons/CalendarPlus.vue'
import { getters } from '../../store/index.js'
import { api } from '../../services/api.js'
import MeetingModal from './MeetingModal.vue'

export default {
	name: 'MeetingsCard',
	components: { NcButton, NcLoadingIcon, CalendarAccountIcon, CalendarPlusIcon, MeetingModal },
	props: {
		project: { type: Object, required: true },
	},
	data() {
		return { meetings: null, showNew: false }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
	},
	mounted() {
		this.load()
	},
	methods: {
		async load() {
			try {
				this.meetings = await api.getMeetings(this.project.id)
			} catch (e) {
				this.meetings = []
			}
		},
		day(iso) {
			return new Date(iso).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' })
		},
		hour(iso) {
			return new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
		},
		isTalk(url) {
			return url.includes('/call/')
		},
	},
}
</script>

<style scoped lang="scss">
.gp-meetings {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__list li {
		display: flex;
		gap: 10px;
		align-items: center;
		padding: 8px 4px;
		border-bottom: 1px solid var(--color-border);
	}

	&__date {
		display: flex;
		flex-direction: column;
		align-items: center;
		min-width: 78px;
		padding: 4px 6px;
		border-radius: var(--border-radius-large);
		background: var(--color-primary-element-light);
		font-size: 12px;
		text-transform: capitalize;

		strong {
			font-size: 15px;
		}
	}

	&__main {
		flex: 1;
		min-width: 0;

		> a {
			font-weight: bold;
			display: block;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	}
}

.gp-spacer {
	flex: 1;
}

.gp-center {
	display: flex;
	justify-content: center;
	padding: 20px;
}
</style>
