<template>
	<ol class="gp-activity" :class="{ 'gp-activity--compact': compact }">
		<li v-if="!events.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucune activité') }}
		</li>
		<li v-for="(e, i) in events" :key="e.id" class="gp-activity__item">
			<div v-if="!compact && showDay(i)" class="gp-activity__day">
				{{ dayLabel(e.createdAt) }}
			</div>
			<div class="gp-activity__row">
				<span class="gp-activity__dot">{{ icons[e.action] || '•' }}</span>
				<NcAvatar :user="e.userId" :size="compact ? 20 : 28" :show-user-status="false" />
				<div class="gp-activity__text">
					<strong>{{ e.userDisplayName }}</strong>
					<a v-if="e.taskId && taskExists(e.taskId)" href="#" @click.prevent="openTask(e.taskId)">{{ text(e) }}</a>
					<span v-else>{{ text(e) }}</span>
					<blockquote v-if="!compact && e.action === 'comment_added' && e.details.excerpt">
						{{ e.details.excerpt }}
					</blockquote>
				</div>
				<time class="gp-muted" :title="formatDateTime(e.createdAt)">{{ compact ? relativeTime(e.createdAt) : time(e.createdAt) }}</time>
			</div>
		</li>
	</ol>
</template>

<script>
import { NcAvatar } from '@nextcloud/vue'
import { eventText, EVENT_ICONS } from './eventText.js'
import { formatDateTime, relativeTime } from '../utils/dates.js'
import { getters, actions } from '../store/index.js'

export default {
	name: 'ActivityList',
	components: { NcAvatar },
	props: {
		events: { type: Array, default: () => [] },
		compact: { type: Boolean, default: false },
	},
	data() {
		return { icons: EVENT_ICONS }
	},
	methods: {
		formatDateTime,
		relativeTime,
		text: eventText,
		taskExists(id) {
			return !!getters.taskById(id)
		},
		openTask(id) {
			actions.openTask(id)
		},
		day(ts) {
			return new Date(ts * 1000).toDateString()
		},
		showDay(i) {
			return i === 0 || this.day(this.events[i].createdAt) !== this.day(this.events[i - 1].createdAt)
		},
		dayLabel(ts) {
			return new Date(ts * 1000).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
		},
		time(ts) {
			return new Date(ts * 1000).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
		},
	},
}
</script>

<style scoped lang="scss">
.gp-activity {
	list-style: none;
	margin: 0;
	padding: 0;

	&__day {
		font-weight: bold;
		margin: 16px 0 8px;
		text-transform: capitalize;
		color: var(--color-text-maxcontrast);
	}

	&__row {
		display: flex;
		align-items: flex-start;
		gap: 8px;
		padding: 6px 0;
		position: relative;
	}

	&--compact &__row {
		padding: 4px 0;
		font-size: 13px;
	}

	&__dot {
		width: 22px;
		text-align: center;
		flex-shrink: 0;
	}

	&__text {
		flex: 1 1 auto;
		min-width: 0;

		a {
			color: inherit;

			&:hover {
				text-decoration: underline;
			}
		}

		blockquote {
			margin: 4px 0 0;
			padding: 4px 8px;
			border-left: 3px solid var(--color-border-dark);
			color: var(--color-text-maxcontrast);
			white-space: pre-wrap;
		}
	}

	time {
		white-space: nowrap;
		font-size: 12px;
	}
}
</style>
