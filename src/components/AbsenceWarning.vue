<template>
	<div v-if="items.length" class="gp-absence-warning">
		<div v-for="a in items" :key="a.id">
			⚠ {{ t('gestionprojets', '{name} est absent(e) du {from} au {to} ({kind})', { name: a.displayName, from: formatDate(a.startDate), to: formatDate(a.endDate), kind: kindLabel(a.kind) }) }}
		</div>
		<template v-if="suggest && projectId">
			<NcButton v-if="!suggestions" type="tertiary" :disabled="loading" @click="loadSuggestions">
				{{ t('gestionprojets', 'Proposer un remplaçant') }}
			</NcButton>
			<div v-else class="gp-absence-warning__suggest">
				<span v-if="!suggestions.length" class="gp-muted">{{ t('gestionprojets', 'Personne de l\'équipe n\'est disponible sur cette période.') }}</span>
				<NcButton v-for="p in suggestions"
					:key="p.userId"
					@click="$emit('replace', { from: items[0].userId, to: p.userId })">
					{{ t('gestionprojets', 'Affecter {name} à la place', { name: p.displayName }) }}
					<span class="gp-muted">({{ t('gestionprojets', 'charge {p} %', { p: p.utilization }) }})</span>
				</NcButton>
			</div>
		</template>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { store, actions } from '../store/index.js'
import { api } from '../services/api.js'
import { formatDate } from '../utils/dates.js'
import { conflicts, kindOf } from '../utils/absences.js'

export default {
	name: 'AbsenceWarning',
	components: { NcButton },
	props: {
		userIds: { type: Array, default: () => [] },
		start: { type: String, default: null },
		end: { type: String, default: null },
		projectId: { type: Number, default: null },
		suggest: { type: Boolean, default: false },
	},
	data() {
		return { store, suggestions: null, loading: false }
	},
	computed: {
		items() {
			return conflicts(store.absences, this.userIds, this.start, this.end)
		},
	},
	watch: {
		userIds() {
			this.suggestions = null
		},
	},
	created() {
		actions.loadAbsences()
	},
	methods: {
		formatDate,
		kindLabel(k) {
			return kindOf(k).label.toLowerCase()
		},
		async loadSuggestions() {
			this.loading = true
			try {
				const list = await api.availability(this.projectId, this.start || this.end, this.end || this.start)
				this.suggestions = list.filter((p) => p.available && !this.userIds.includes(p.userId)).slice(0, 3)
			} catch (e) {
				this.suggestions = []
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.gp-absence-warning {
	margin: 4px 0;
	padding: 6px 10px;
	border-radius: var(--border-radius-large);
	background: #fff4e0;
	color: #7a4f00;
	font-size: 13px;
}

.gp-absence-warning__suggest {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin-top: 6px;
}
</style>
