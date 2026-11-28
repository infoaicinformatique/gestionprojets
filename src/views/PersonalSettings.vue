<template>
	<div>
	<NcSettingsSection :name="t('gestionprojets', 'Gestion de projets sur votre téléphone')"
		:description="t('gestionprojets', 'Installez la web-app sur l\'écran d\'accueil de votre iPhone ou de votre téléphone Android.')">
		<MobileAppCard />
	</NcSettingsSection>
	<NcSettingsSection :name="t('gestionprojets', 'Récapitulatif hebdomadaire')"
		:description="t('gestionprojets', 'Chaque semaine, le jour choisi : vos tâches de la semaine, vos retards, les tâches à valider, les jalons à venir et l\'activité de vos projets.')">
		<div class="gp-chat-accounts">
			<p v-if="!digest.enabled" class="gp-muted">
				{{ t('gestionprojets', 'Le récapitulatif hebdomadaire est désactivé par l\'administrateur.') }}
			</p>
			<label class="gp-digest-field">
				<span>{{ t('gestionprojets', 'Recevoir le récapitulatif') }}</span>
				<select v-model="digest.channel" :disabled="!digest.enabled" @change="saveDigest">
					<option value="email">{{ t('gestionprojets', 'Par e-mail') }}</option>
					<option value="notification">{{ t('gestionprojets', 'Par notification Nextcloud') }}</option>
					<option value="both">{{ t('gestionprojets', 'Par e-mail et notification') }}</option>
					<option value="off">{{ t('gestionprojets', 'Ne pas recevoir') }}</option>
				</select>
			</label>
			<label class="gp-digest-field">
				<span>{{ t('gestionprojets', 'Jour d\'envoi (vers {h} h)', { h: digest.hour }) }}</span>
				<select v-model.number="digest.day" :disabled="!digest.enabled || digest.channel === 'off'" @change="saveDigest">
					<option v-for="(d, i) in days" :key="i" :value="i + 1">{{ d }}</option>
				</select>
			</label>
			<p v-if="!digest.hasEmail && ['email', 'both'].includes(digest.channel)" class="gp-muted">
				{{ t('gestionprojets', 'Aucune adresse e-mail dans votre profil : le récapitulatif vous sera envoyé par notification.') }}
			</p>
			<div>
				<NcButton :disabled="previewing" @click="preview">
					{{ t('gestionprojets', 'M\'envoyer un aperçu maintenant') }}
				</NcButton>
			</div>
		</div>
	</NcSettingsSection>
	<NcSettingsSection :name="t('gestionprojets', 'Mes absences')"
		:description="t('gestionprojets', 'Vos absences réduisent votre capacité dans le plan de charge et sont signalées quand on vous affecte une tâche. Saisissez-les dans Gestion de projets → Absences, ou importez-les de votre agenda.')">
		<div class="gp-chat-accounts">
			<label class="gp-digest-field">
				<span>{{ t('gestionprojets', 'Importer depuis l\'agenda') }}</span>
				<select v-model="absenceCal.calendar" @change="saveAbsenceCalendar">
					<option value="">{{ t('gestionprojets', 'Ne pas importer') }}</option>
					<option value="*keywords*">{{ t('gestionprojets', 'Tous mes agendas : événements « congés », « RTT », « formation », « absent »…') }}</option>
					<option v-for="c in absenceCal.calendars" :key="c.uri" :value="c.uri">{{ t('gestionprojets', 'Tout l\'agenda « {name} »', { name: c.name }) }}</option>
				</select>
			</label>
			<p v-if="absenceCal.lastImport" class="gp-muted">
				{{ t('gestionprojets', 'Dernier import : {date} (mis à jour toutes les 6 heures)', { date: new Date(absenceCal.lastImport * 1000).toLocaleString() }) }}
			</p>
			<div v-if="absenceCal.calendar">
				<NcButton :disabled="importing" @click="importAbsences">
					{{ t('gestionprojets', 'Importer maintenant') }}
				</NcButton>
			</div>
		</div>
	</NcSettingsSection>
	<NcSettingsSection v-if="state.services.length"
		:name="t('gestionprojets', 'Mes comptes de messagerie')"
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
	</div>
</template>

<script>
import { NcButton, NcSettingsSection, NcTextField } from '@nextcloud/vue'
import { loadState } from '@nextcloud/initial-state'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'
import MobileAppCard from '../components/MobileAppCard.vue'

export default {
	name: 'PersonalSettings',
	components: { NcButton, NcSettingsSection, NcTextField, MobileAppCard },
	data() {
		const state = loadState('gestionprojets', 'chat-accounts', { services: [], accounts: {}, uid: '', matrixTemplate: '' })
		return {
			state,
			accounts: { matrix: '', mattermost: '', rocketchat: '', ...state.accounts },
			saving: false,
			digest: { channel: 'email', day: 1, hour: 7, enabled: true, hasEmail: true, ...loadState('gestionprojets', 'digest', {}) },
			days: [
				this.t('gestionprojets', 'Lundi'), this.t('gestionprojets', 'Mardi'), this.t('gestionprojets', 'Mercredi'),
				this.t('gestionprojets', 'Jeudi'), this.t('gestionprojets', 'Vendredi'), this.t('gestionprojets', 'Samedi'),
				this.t('gestionprojets', 'Dimanche'),
			],
			previewing: false,
			absenceCal: { calendar: '', calendars: [], lastImport: null },
			importing: false,
		}
	},
	created() {
		api.absenceCalendar().then((c) => { this.absenceCal = c }).catch(() => {})
	},
	computed: {
		matrixGuess() {
			return (this.state.matrixTemplate || '').replace('{uid}', this.state.uid.toLowerCase()).replace('{UID}', this.state.uid)
		},
	},
	methods: {
		async saveAbsenceCalendar() {
			try {
				this.absenceCal = await api.saveAbsenceCalendar(this.absenceCal.calendar)
				showSuccess(this.t('gestionprojets', 'Préférence enregistrée'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async importAbsences() {
			this.importing = true
			try {
				const res = await api.importAbsences()
				this.absenceCal = res
				showSuccess(this.n('gestionprojets', '{n} absence importée', '{n} absences importées', res.imported, { n: res.imported }))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.importing = false
			}
		},
		async saveDigest() {
			try {
				this.digest = { ...this.digest, ...(await api.saveDigest({ channel: this.digest.channel, day: this.digest.day })) }
				showSuccess(this.t('gestionprojets', 'Préférence enregistrée'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async preview() {
			this.previewing = true
			try {
				const channel = this.digest.channel === 'off' ? 'email' : this.digest.channel
				const { sent } = await api.previewDigest(channel)
				if (sent) showSuccess(this.t('gestionprojets', 'Aperçu envoyé'))
				else showError(this.t('gestionprojets', 'Envoi impossible : vérifiez votre adresse e-mail ou la configuration du serveur de messagerie.'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.previewing = false
			}
		},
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
.gp-digest-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.gp-digest-field select {
	max-width: 320px;
}

.gp-chat-accounts {
	display: flex;
	flex-direction: column;
	gap: 10px;
	max-width: 520px;
}
</style>
