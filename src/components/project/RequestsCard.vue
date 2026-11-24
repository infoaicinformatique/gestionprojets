<template>
	<section class="gp-card gp-requests">
		<h3>
			<FormSelectIcon :size="18" />
			{{ t('gestionprojets', 'Demandes reçues (Formulaire)') }}
			<span class="gp-spacer" />
			<a v-if="formUrl" :href="formUrl" target="_blank" class="gp-small">{{ t('gestionprojets', 'Formulaire') }}</a>
		</h3>
		<div v-if="data === null" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<p v-else-if="!data.total" class="gp-muted">
			{{ t('gestionprojets', 'Aucune demande reçue pour l\'instant. Chaque réponse au formulaire crée une tâche.') }}
		</p>
		<template v-else>
			<div class="gp-requests__counts">
				<span><strong>{{ data.counts.open }}</strong> {{ t('gestionprojets', 'à traiter') }}</span>
				<span><strong>{{ data.counts.in_progress }}</strong> {{ t('gestionprojets', 'en cours') }}</span>
				<span><strong>{{ data.counts.done }}</strong> {{ t('gestionprojets', 'traitées') }}</span>
			</div>
			<ul class="gp-requests__list">
				<li v-for="r in data.requests.slice(0, 6)" :key="r.id">
					<span class="gp-requests__dot" :style="{ background: statusOf(r.status).color }" :title="statusOf(r.status).label" />
					<router-link :to="{ name: 'task', params: { id: projectId, taskId: r.id } }">
						{{ r.title }}
					</router-link>
					<span class="gp-muted gp-small">
						{{ [r.requester, date(r.createdAt)].filter(Boolean).join(' · ') }}
					</span>
				</li>
			</ul>
			<p class="gp-muted gp-small">
				{{ t('gestionprojets', 'La personne qui a fait la demande est prévenue quand elle est prise en charge et traitée.') }}
			</p>
		</template>
	</section>
</template>

<script>
import { NcLoadingIcon } from '@nextcloud/vue'
import FormSelectIcon from 'vue-material-design-icons/FormSelect.vue'
import { api } from '../../services/api.js'
import { statusOf } from '../../utils/constants.js'

export default {
	name: 'RequestsCard',
	components: { NcLoadingIcon, FormSelectIcon },
	props: {
		projectId: { type: Number, required: true },
		formUrl: { type: String, default: null },
	},
	data() {
		return { data: null }
	},
	async created() {
		try {
			this.data = await api.projectRequests(this.projectId)
		} catch (e) {
			this.data = { total: 0, counts: {}, requests: [] }
		}
	},
	methods: {
		statusOf,
		date(ts) {
			return ts ? new Date(ts * 1000).toLocaleDateString() : ''
		},
	},
}
</script>

<style scoped lang="scss">
.gp-requests {
	&__counts {
		display: flex;
		gap: 16px;
		margin-bottom: 8px;
	}

	&__list li {
		display: flex;
		align-items: baseline;
		gap: 8px;
		padding: 4px 0;
		border-bottom: 1px solid var(--color-border);

		a {
			flex: 1;
			min-width: 0;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	}

	&__dot {
		width: 10px;
		height: 10px;
		border-radius: 50%;
		flex-shrink: 0;
	}
}

.gp-small {
	font-size: 12px;
}
</style>
