<template>
	<section class="gp-card gp-polls">
		<h3>
			<PollIcon :size="18" />
			{{ t('gestionprojets', 'Sondages (Polls)') }}
			<span class="gp-spacer" />
			<NcButton v-if="canEdit"
				type="tertiary"
				:aria-label="t('gestionprojets', 'Nouveau sondage')"
				:title="t('gestionprojets', 'Nouveau sondage')"
				@click="showNew = true">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
			</NcButton>
		</h3>
		<div v-if="polls === null" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<p v-else-if="!polls.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucun sondage : trouvez une date de réunion ou faites trancher une décision par l\'équipe.') }}
		</p>
		<ul class="gp-polls__list">
			<li v-for="p in polls" :key="p.id">
				<div class="gp-polls__head">
					<component :is="p.type === 'date' ? 'CalendarQuestionIcon' : 'FormatListChecksIcon'" :size="20" />
					<a :href="p.url" target="_blank" class="gp-polls__title">{{ p.title }}</a>
					<span class="gp-polls__badge" :class="{ closed: p.closed }">
						{{ p.closed ? t('gestionprojets', 'Clos') : t('gestionprojets', 'Ouvert') }}
					</span>
				</div>
				<div class="gp-muted">
					{{ n('gestionprojets', '{n} participant', '{n} participants', p.participants, { n: p.participants }) }}
					· {{ t('gestionprojets', 'par {name}', { name: p.ownerDisplayName }) }}
					<template v-if="p.expire && !p.closed">
						· {{ t('gestionprojets', 'clôture le {d}', { d: new Date(p.expire * 1000).toLocaleDateString('fr-FR') }) }}
					</template>
				</div>
				<div v-if="p.leader" class="gp-polls__leader">
					<span>{{ p.leader.confirmed ? '✅' : '🏆' }} {{ optionLabel(p, p.leader) }}</span>
					<span class="gp-muted">{{ t('gestionprojets', '{y} oui · {m} peut-être', { y: p.leader.yes, m: p.leader.maybe }) }}</span>
				</div>
				<div class="gp-polls__actions">
					<NcButton type="secondary" :href="p.url" target="_blank">
						{{ t('gestionprojets', 'Voter') }}
					</NcButton>
					<NcButton v-if="canEdit && p.leader" type="tertiary" :disabled="busy" @click="toTask(p)">
						<template #icon>
							<CalendarCheckIcon v-if="p.type === 'date'" :size="18" />
							<CheckboxMarkedCircleOutlineIcon v-else :size="18" />
						</template>
						{{ p.type === 'date' ? t('gestionprojets', 'Planifier un jalon') : t('gestionprojets', 'Créer une tâche') }}
					</NcButton>
				</div>
			</li>
		</ul>
		<PollModal v-if="showNew" @created="load" @close="showNew = false" />
	</section>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import CalendarCheckIcon from 'vue-material-design-icons/CalendarCheck.vue'
import CalendarQuestionIcon from 'vue-material-design-icons/CalendarQuestion.vue'
import CheckboxMarkedCircleOutlineIcon from 'vue-material-design-icons/CheckboxMarkedCircleOutline.vue'
import FormatListChecksIcon from 'vue-material-design-icons/FormatListChecks.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import PollIcon from 'vue-material-design-icons/Poll.vue'
import { getters, actions } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { formatDate } from '../../utils/dates.js'
import PollModal from './PollModal.vue'

const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

export default {
	name: 'PollsCard',
	components: {
		NcButton, NcLoadingIcon, CalendarCheckIcon, CalendarQuestionIcon, CheckboxMarkedCircleOutlineIcon,
		FormatListChecksIcon, PlusIcon, PollIcon, PollModal,
	},
	props: {
		project: { type: Object, required: true },
	},
	data() {
		return { polls: null, showNew: false, busy: false }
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
		formatDate,
		async load() {
			try {
				this.polls = await api.getPolls(this.project.id)
			} catch (e) {
				this.polls = []
			}
		},
		optionLabel(p, o) {
			if (p.type !== 'date' || !o.timestamp) return o.text
			const d = new Date(o.timestamp * 1000)
			const day = d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
			return o.duration % 86400 === 0 && o.duration > 0
				? day
				: day + ' ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
		},
		/**
		 * Sondage de dates : jalon à la date retenue ; sondage de texte : tâche reprenant la décision.
		 */
		async toTask(p) {
			this.busy = true
			try {
				const description = `Issu du sondage [${p.title}](${p.url}) : ${this.optionLabel(p, p.leader)} (${p.leader.yes} oui, ${p.leader.maybe} peut-être).`
				if (p.type === 'date') {
					const day = iso(new Date(p.leader.timestamp * 1000))
					await actions.createTask({ title: p.title, description, type: 'milestone', startDate: day, endDate: day, status: 'todo' })
					showSuccess(this.t('gestionprojets', 'Jalon « {t} » planifié le {d}', { t: p.title, d: formatDate(day) }))
				} else {
					await actions.createTask({ title: `${p.title} : ${p.leader.text}`, description, type: 'task', status: 'todo' })
					showSuccess(this.t('gestionprojets', 'Tâche créée à partir de la décision'))
				}
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création impossible')))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-polls {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__list li {
		padding: 8px 4px;
		border-bottom: 1px solid var(--color-border);
	}

	&__head {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__title {
		flex: 1;
		font-weight: bold;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__badge {
		padding: 1px 8px;
		border-radius: 10px;
		font-size: 12px;
		color: #fff;
		background: #2d7b41;

		&.closed {
			background: #6b6b6b;
		}
	}

	&__leader {
		display: flex;
		justify-content: space-between;
		gap: 8px;
		margin: 4px 0;
	}

	&__actions {
		display: flex;
		gap: 6px;
		margin-top: 4px;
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
