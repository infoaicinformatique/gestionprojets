<template>
	<NcModal size="normal" :name="t('gestionprojets', 'Rapport d\'avancement par e-mail')" @close="$emit('close')">
		<div class="gp-modal">
			<h2>{{ t('gestionprojets', 'Envoyer un rapport d\'avancement') }}</h2>
			<p class="gp-muted">
				{{ t('gestionprojets', 'Le rapport (avancement, retards, échéances, jalons, tâches terminées) est envoyé aux destinataires en copie cachée. Les réponses vous parviennent.') }}
			</p>
			<div v-if="loading" class="gp-center">
				<NcLoadingIcon />
			</div>
			<template v-else>
				<template v-if="accounts.length">
					<h3>{{ t('gestionprojets', 'Expéditeur') }}</h3>
					<NcCheckboxRadioSwitch v-for="a in accounts"
						:key="a.id"
						:checked.sync="accountId"
						:value="a.id"
						name="gp-report-account"
						type="radio">
						{{ a.name || a.label }} <span class="gp-muted">&lt;{{ a.address }}&gt; · {{ t('gestionprojets', 'compte Mail, copie dans vos éléments envoyés') }}</span>
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch :checked.sync="accountId"
						value=""
						name="gp-report-account"
						type="radio">
						{{ t('gestionprojets', 'Serveur de messagerie de Nextcloud') }} <span class="gp-muted">{{ t('gestionprojets', '(adresse générique, réponses à votre adresse)') }}</span>
					</NcCheckboxRadioSwitch>
				</template>
				<h3>{{ t('gestionprojets', 'Équipe') }}</h3>
				<p v-if="!members.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucun membre n\'a d\'adresse e-mail renseignée.') }}
				</p>
				<NcCheckboxRadioSwitch v-for="r in members"
					:key="'m' + r.email"
					:checked="selected.includes(r.email)"
					@update:checked="toggle(r.email, $event)">
					{{ r.name }} <span class="gp-muted">&lt;{{ r.email }}&gt;</span>
				</NcCheckboxRadioSwitch>
				<h3>{{ t('gestionprojets', 'Parties prenantes') }}</h3>
				<p v-if="!stakeholders.length" class="gp-muted">
					{{ t('gestionprojets', 'Ajoutez des parties prenantes dans l\'onglet Équipe.') }}
				</p>
				<NcCheckboxRadioSwitch v-for="r in stakeholders"
					:key="'s' + r.email"
					:checked="selected.includes(r.email)"
					@update:checked="toggle(r.email, $event)">
					{{ r.name }}<template v-if="r.organization"> ({{ r.organization }})</template> <span class="gp-muted">&lt;{{ r.email }}&gt;</span>
				</NcCheckboxRadioSwitch>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Message d\'accompagnement (facultatif)') }}</span>
					<textarea v-model="message" rows="4" />
				</label>
			</template>
			<div class="gp-modal__actions">
				<NcButton @click="$emit('close')">
					{{ t('gestionprojets', 'Annuler') }}
				</NcButton>
				<NcButton type="primary" :disabled="!selected.length || sending" @click="send">
					{{ n('gestionprojets', 'Envoyer à {n} destinataire', 'Envoyer à {n} destinataires', selected.length, { n: selected.length }) }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcLoadingIcon, NcModal } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'
import { store, actions } from '../store/index.js'

export default {
	name: 'ReportModal',
	components: { NcButton, NcCheckboxRadioSwitch, NcLoadingIcon, NcModal },
	data() {
		return { recipients: [], selected: [], message: '', loading: true, sending: false, accounts: [], accountId: '' }
	},
	computed: {
		members() {
			return this.recipients.filter((r) => r.kind === 'member')
		},
		stakeholders() {
			return this.recipients.filter((r) => r.kind === 'stakeholder')
		},
	},
	async created() {
		try {
			const [recipients, accounts] = await Promise.all([
				api.reportRecipients(store.project.id),
				api.mailAccounts().catch(() => []),
			])
			this.recipients = recipients
			this.accounts = accounts
			// Par défaut : le premier compte de l'application Mail, s'il y en a un
			this.accountId = accounts[0]?.id || ''
			this.selected = this.members.map((r) => r.email)
		} catch (e) {
			showError(errorMessage(e))
		} finally {
			this.loading = false
		}
	},
	methods: {
		toggle(email, on) {
			this.selected = on ? [...new Set([...this.selected, email])] : this.selected.filter((e) => e !== email)
		},
		async send() {
			this.sending = true
			try {
				const r = await api.sendReport(store.project.id, this.selected, this.message, this.accountId)
				if (r.failed.length) {
					showError(this.t('gestionprojets', 'Échec pour : {list}', { list: r.failed.join(', ') }))
				}
				showSuccess(this.n('gestionprojets', 'Rapport envoyé à {n} destinataire', 'Rapport envoyé à {n} destinataires', r.sent, { n: r.sent }))
				actions.touch()
				this.$emit('close')
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Envoi impossible : vérifiez la configuration du serveur de messagerie de Nextcloud')))
			} finally {
				this.sending = false
			}
		},
	},
}
</script>

<style scoped>
.gp-center {
	display: flex;
	justify-content: center;
}
</style>
