<template>
	<NcModal size="normal" :name="t('gestionprojets', 'Nouveau sondage')" @close="$emit('close')">
		<form class="gp-modal" @submit.prevent="create">
			<h2>{{ t('gestionprojets', 'Nouveau sondage') }}</h2>
			<div class="gp-poll-type" role="radiogroup">
				<NcCheckboxRadioSwitch :checked.sync="type" value="date" name="gp-poll-type" type="radio">
					{{ t('gestionprojets', 'Trouver une date (réunion, atelier…)') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch :checked.sync="type" value="text" name="gp-poll-type" type="radio">
					{{ t('gestionprojets', 'Prendre une décision') }}
				</NcCheckboxRadioSwitch>
			</div>
			<NcTextField :value.sync="title"
				:label="type === 'date' ? t('gestionprojets', 'Objet (ex. : Réunion de lancement)') : t('gestionprojets', 'Question (ex. : Quel prestataire retenir ?)')"
				:required="true" />
			<NcTextField :value.sync="description" :label="t('gestionprojets', 'Précisions (facultatif)')" />

			<div class="gp-poll-options">
				<span class="gp-poll-options__label">{{ type === 'date' ? t('gestionprojets', 'Créneaux proposés') : t('gestionprojets', 'Choix proposés') }}</span>
				<div v-for="(o, i) in options" :key="i" class="gp-poll-options__row">
					<input v-if="type === 'date'"
						v-model="options[i]"
						type="datetime-local"
						:aria-label="t('gestionprojets', 'Créneau {n}', { n: i + 1 })">
					<input v-else
						v-model="options[i]"
						type="text"
						:placeholder="t('gestionprojets', 'Choix {n}', { n: i + 1 })"
						:aria-label="t('gestionprojets', 'Choix {n}', { n: i + 1 })">
					<NcButton v-if="options.length > 2"
						type="tertiary"
						:aria-label="t('gestionprojets', 'Retirer')"
						@click="options.splice(i, 1)">
						<template #icon>
							<CloseIcon :size="18" />
						</template>
					</NcButton>
				</div>
				<NcButton type="tertiary" @click="options.push('')">
					<template #icon>
						<PlusIcon :size="18" />
					</template>
					{{ type === 'date' ? t('gestionprojets', 'Ajouter un créneau') : t('gestionprojets', 'Ajouter un choix') }}
				</NcButton>
			</div>

			<div class="gp-poll-row">
				<label v-if="type === 'date'" class="gp-field">
					<span>{{ t('gestionprojets', 'Durée') }}</span>
					<select v-model.number="duration">
						<option :value="1800">30 min</option>
						<option :value="3600">1 h</option>
						<option :value="7200">2 h</option>
						<option :value="14400">½ journée</option>
						<option :value="86400">{{ t('gestionprojets', 'Journée entière') }}</option>
					</select>
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Clôture des votes (facultatif)') }}</span>
					<input v-model="deadline" type="date">
				</label>
			</div>
			<p class="gp-muted">
				{{ t('gestionprojets', 'Le sondage est créé dans Polls, partagé avec l\'équipe (qui reçoit une invitation) et rattaché au projet.') }}
			</p>
			<div class="gp-modal__actions">
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" native-type="submit" :disabled="!valid || saving">
					{{ t('gestionprojets', 'Créer et partager') }}
				</NcButton>
			</div>
		</form>
	</NcModal>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcModal, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import { store } from '../../store/index.js'
import { errorMessage } from '../../services/api.js'
import { createProjectPoll } from '../../services/polls.js'

export default {
	name: 'PollModal',
	components: { NcButton, NcCheckboxRadioSwitch, NcModal, NcTextField, CloseIcon, PlusIcon },
	data() {
		return { type: 'date', title: '', description: '', options: ['', ''], duration: 3600, deadline: '', saving: false }
	},
	computed: {
		filled() {
			return this.options.map((o) => String(o).trim()).filter(Boolean)
		},
		valid() {
			return this.title.trim() && this.filled.length >= 2
		},
	},
	watch: {
		type() {
			this.options = ['', '']
		},
	},
	methods: {
		async create() {
			this.saving = true
			try {
				const options = this.type === 'date'
					? this.filled.map((v) => {
						const d = new Date(v)
						if (this.duration === 86400) d.setHours(0, 0, 0, 0)
						return Math.floor(d.getTime() / 1000)
					})
					: this.filled
				const expire = this.deadline ? Math.floor(new Date(this.deadline + 'T23:59:59').getTime() / 1000) : 0
				const res = await createProjectPoll({ ...store.project, myUid: getCurrentUser()?.uid }, {
					type: this.type, title: this.title.trim(), description: this.description, options, duration: this.duration, expire,
				})
				showSuccess(this.n('gestionprojets', 'Sondage créé et partagé ({n} invitation)', 'Sondage créé et partagé ({n} invitations)', res.invited, { n: res.invited }))
				this.$emit('created', res)
				this.$emit('close')
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création du sondage impossible')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-poll-type {
	display: flex;
	gap: 16px;
	flex-wrap: wrap;
}

.gp-poll-options {
	display: flex;
	flex-direction: column;
	gap: 6px;

	&__label {
		font-weight: bold;
	}

	&__row {
		display: flex;
		gap: 6px;
		align-items: center;

		input {
			flex: 1;
			margin: 0;
		}
	}
}

.gp-poll-row {
	display: flex;
	gap: 16px;
	flex-wrap: wrap;
}

.gp-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}
</style>
