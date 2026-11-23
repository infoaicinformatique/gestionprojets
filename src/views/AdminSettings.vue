<template>
	<NcSettingsSection :name="t('gestionprojets', 'Gestion de projets')"
		:description="t('gestionprojets', 'Configuration globale de l\'application de gestion de projets.')">
		<div class="gp-admin">
			<h3>{{ t('gestionprojets', 'Droits') }}</h3>
			<NcSelect v-model="settings.creator_groups"
				:options="groups"
				:multiple="true"
				label="displayName"
				:reduce="(g) => g.id"
				:input-label="t('gestionprojets', 'Groupes autorisés à créer des projets et à gérer les ressources')"
				:placeholder="t('gestionprojets', 'Tous les utilisateurs')" />
			<p class="gp-hint">
				{{ t('gestionprojets', 'Laisser vide pour autoriser tous les utilisateurs. Les groupes LDAP/AD apparaissent ici comme les autres groupes.') }}
			</p>

			<h3>{{ t('gestionprojets', 'Fichiers') }}</h3>
			<NcCheckboxRadioSwitch :checked.sync="settings.create_folder">
				{{ t('gestionprojets', 'Créer automatiquement un dossier pour chaque projet') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.share_folder" :disabled="!settings.create_folder">
				{{ t('gestionprojets', 'Partager automatiquement le dossier avec les membres du projet') }}
			</NcCheckboxRadioSwitch>
			<NcTextField :value.sync="settings.folder_root"
				:label="t('gestionprojets', 'Dossier racine des projets (dans l\'espace du créateur)')"
				:disabled="!settings.create_folder" />

			<h3>{{ t('gestionprojets', 'Planification') }}</h3>
			<div class="gp-admin__row">
				<label>
					{{ t('gestionprojets', 'Heures de travail par jour') }}
					<input v-model.number="settings.hours_per_day"
						type="number"
						min="1"
						max="24"
						step="0.5">
				</label>
				<label>
					{{ t('gestionprojets', 'Rappel d\'échéance (jours avant)') }}
					<input v-model.number="settings.reminder_days"
						type="number"
						min="0"
						max="30">
				</label>
				<label>
					{{ t('gestionprojets', 'Devise') }}
					<input v-model="settings.currency" type="text" maxlength="3">
				</label>
			</div>
			<p>{{ t('gestionprojets', 'Jours ouvrés') }}</p>
			<div class="gp-admin__days">
				<NcCheckboxRadioSwitch v-for="d in days"
					:key="d.id"
					:checked="settings.working_days.includes(d.id)"
					@update:checked="toggleDay(d.id, $event)">
					{{ d.label }}
				</NcCheckboxRadioSwitch>
			</div>

			<h3>{{ t('gestionprojets', 'Intégrations') }}</h3>
			<NcCheckboxRadioSwitch :checked.sync="settings.enable_talk">
				{{ t('gestionprojets', 'Permettre la création d\'une conversation Talk par projet') }}
			</NcCheckboxRadioSwitch>

			<NcButton type="primary" :disabled="saving" @click="save">
				{{ t('gestionprojets', 'Enregistrer') }}
			</NcButton>
		</div>
	</NcSettingsSection>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcSelect, NcSettingsSection, NcTextField } from '@nextcloud/vue'
import { loadState } from '@nextcloud/initial-state'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'

export default {
	name: 'AdminSettings',
	components: { NcButton, NcCheckboxRadioSwitch, NcSelect, NcSettingsSection, NcTextField },
	data() {
		return {
			settings: loadState('gestionprojets', 'admin-settings'),
			groups: loadState('gestionprojets', 'groups', []),
			saving: false,
			days: [
				{ id: 1, label: 'Lundi' }, { id: 2, label: 'Mardi' }, { id: 3, label: 'Mercredi' }, { id: 4, label: 'Jeudi' },
				{ id: 5, label: 'Vendredi' }, { id: 6, label: 'Samedi' }, { id: 0, label: 'Dimanche' },
			],
		}
	},
	methods: {
		toggleDay(id, on) {
			const set = new Set(this.settings.working_days)
			if (on) set.add(id)
			else set.delete(id)
			this.settings.working_days = [...set]
		},
		async save() {
			this.saving = true
			try {
				this.settings = await api.saveAdminSettings(this.settings)
				showSuccess(this.t('gestionprojets', 'Paramètres enregistrés'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-admin {
	max-width: 700px;
	display: flex;
	flex-direction: column;
	gap: 8px;

	h3 {
		margin-top: 16px;
		font-weight: bold;
	}

	&__row {
		display: flex;
		gap: 16px;
		flex-wrap: wrap;

		label {
			display: flex;
			flex-direction: column;
		}
	}

	&__days {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 16px;
	}

	> button {
		align-self: flex-start;
		margin-top: 16px;
	}
}

.gp-hint {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
