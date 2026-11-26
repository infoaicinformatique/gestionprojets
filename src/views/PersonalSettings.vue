<template>
	<NcSettingsSection :name="t('gestionprojets', 'Mes comptes de messagerie')"
		:description="t('gestionprojets', 'Gestion de projets vous ajoute aux salons et canaux de vos projets, et reconnaît vos commandes (statut, tâches…), grâce à ces comptes. Sans compte renseigné, il est recherché d\'après votre identifiant ou votre adresse e-mail.')">
		<div class="gp-chat-accounts">
			<NcTextField v-if="state.services.includes('matrix')"
				:value.sync="accounts.matrix"
				:label="t('gestionprojets', 'Element / Matrix (ex. @prenom.nom:matrix.exemple.fr)')"
				:placeholder="matrixGuess" />
			<NcTextField v-if="state.services.includes('mattermost')"
				:value.sync="accounts.mattermost"
				:label="t('gestionprojets', 'Mattermost : nom d\'utilisateur (sans @)')"
				:placeholder="state.uid.toLowerCase()" />
			<NcTextField v-if="state.services.includes('rocketchat')"
				:value.sync="accounts.rocketchat"
				:label="t('gestionprojets', 'Rocket.Chat : nom d\'utilisateur (sans @)')"
				:placeholder="state.uid" />
			<NcButton type="primary" :disabled="saving" @click="save">
				{{ t('gestionprojets', 'Enregistrer') }}
			</NcButton>
		</div>
	</NcSettingsSection>
</template>

<script>
import { NcButton, NcSettingsSection, NcTextField } from '@nextcloud/vue'
import { loadState } from '@nextcloud/initial-state'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'

export default {
	name: 'PersonalSettings',
	components: { NcButton, NcSettingsSection, NcTextField },
	data() {
		const state = loadState('gestionprojets', 'chat-accounts', { services: [], accounts: {}, uid: '', matrixTemplate: '' })
		return {
			state,
			accounts: { matrix: '', mattermost: '', rocketchat: '', ...state.accounts },
			saving: false,
		}
	},
	computed: {
		matrixGuess() {
			return (this.state.matrixTemplate || '').replace('{uid}', this.state.uid.toLowerCase()).replace('{UID}', this.state.uid)
		},
	},
	methods: {
		async save() {
			this.saving = true
			try {
				const body = {}
				for (const s of this.state.services) body[s] = this.accounts[s] || null
				this.accounts = { matrix: '', mattermost: '', rocketchat: '', ...(await api.saveMyChatAccounts(body)) }
				showSuccess(this.t('gestionprojets', 'Comptes enregistrés'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.gp-chat-accounts {
	display: flex;
	flex-direction: column;
	gap: 10px;
	max-width: 520px;
}
</style>
