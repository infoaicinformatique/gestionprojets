<template>
	<NcModal size="normal" :name="t('gestionprojets', 'Planifier une réunion')" @close="$emit('close')">
		<form class="gp-modal" @submit.prevent="create">
			<h2>{{ t('gestionprojets', 'Planifier une réunion') }}</h2>
			<NcTextField :value.sync="title" :label="t('gestionprojets', 'Objet')" :required="true" />
			<div class="gp-meet-row">
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Date et heure') }}</span>
					<input v-model="start" type="datetime-local" required>
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Durée') }}</span>
					<select v-model.number="duration">
						<option :value="30">30 min</option>
						<option :value="60">1 h</option>
						<option :value="90">1 h 30</option>
						<option :value="120">2 h</option>
						<option :value="240">½ journée</option>
					</select>
				</label>
			</div>
			<NcTextField :value.sync="location" :label="t('gestionprojets', 'Lieu (facultatif)')" />
			<NcCheckboxRadioSwitch v-if="project.talkUrl" :checked.sync="talk">
				{{ t('gestionprojets', 'Réunion en ligne dans la conversation Talk du projet') }}
			</NcCheckboxRadioSwitch>
			<label class="gp-field">
				<span>{{ t('gestionprojets', 'Ordre du jour') }}</span>
				<textarea v-model="agenda" rows="4" />
			</label>
			<fieldset class="gp-meet-people">
				<legend>{{ t('gestionprojets', 'Invités') }}</legend>
				<p v-if="!people.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucune adresse e-mail connue dans l\'équipe ni chez les parties prenantes.') }}
				</p>
				<NcCheckboxRadioSwitch v-for="p in people"
					:key="p.email"
					:checked.sync="p.selected">
					{{ p.name }} <span class="gp-muted">{{ p.kind === 'stakeholder' ? (p.organization || t('gestionprojets', 'partie prenante')) : p.email }}</span>
				</NcCheckboxRadioSwitch>
			</fieldset>
			<p class="gp-muted">
				{{ t('gestionprojets', 'La réunion est enregistrée dans votre agenda et les invitations sont envoyées par Nextcloud.') }}
			</p>
			<div class="gp-modal__actions">
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" native-type="submit" :disabled="!title.trim() || !start || saving">
					{{ t('gestionprojets', 'Planifier et inviter') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcModal, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import { api, errorMessage } from '../../services/api.js'

const pad = (n) => String(n).padStart(2, '0')

export default {
	name: 'MeetingModal',
	components: { NcButton, NcCheckboxRadioSwitch, NcModal, NcTextField },
	props: {
		project: { type: Object, required: true },
	},
	emits: ['close', 'created'],
	data() {
		// Par défaut : prochain jour ouvré à 10 h
		const d = new Date()
		d.setDate(d.getDate() + 1)
		while ([0, 6].includes(d.getDay())) d.setDate(d.getDate() + 1)
		return {
			title: 'Réunion — ' + this.project.name,
			start: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T10:00`,
			duration: 60,
			location: '',
			talk: !!this.project.talkUrl,
			agenda: '',
			people: [],
			saving: false,
		}
	},
	async mounted() {
		try {
			const me = getCurrentUser()
			const list = await api.reportRecipients(this.project.id)
			this.people = list
				.filter((p) => p.email && p.name !== me?.displayName)
				.map((p) => ({ ...p, selected: p.kind === 'member' }))
		} catch (e) {
			this.people = []
		}
	},
	methods: {
		async create() {
			this.saving = true
			try {
				const r = await api.createMeeting(this.project.id, {
					title: this.title.trim(),
					start: this.start,
					duration: this.duration,
					location: this.location.trim(),
					talk: this.talk,
					agenda: this.agenda,
					attendees: this.people.filter((p) => p.selected).map((p) => p.email),
					timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
				})
				if (r.noEmail) {
					showWarning(this.t('gestionprojets', 'Réunion enregistrée dans « {cal} », mais sans invitations : votre compte n\'a pas d\'adresse e-mail.', { cal: r.calendar }))
				} else {
					showSuccess(this.n('gestionprojets', 'Réunion enregistrée dans « {cal} », {n} invitation envoyée', 'Réunion enregistrée dans « {cal} », {n} invitations envoyées', r.invited, { cal: r.calendar, n: r.invited }))
				}
				this.$emit('created', r)
				this.$emit('close')
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Planification impossible')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-meet-row {
	display: flex;
	gap: 12px;
	flex-wrap: wrap;

	.gp-field {
		flex: 1;
		min-width: 180px;
	}
}

.gp-field {
	display: flex;
	flex-direction: column;
	gap: 4px;

	input, select, textarea {
		width: 100%;
		margin: 0;
	}
}

.gp-meet-people {
	max-height: 220px;
	overflow: auto;
	padding: 4px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);

	legend {
		padding: 0 4px;
		font-weight: bold;
	}
}
</style>
