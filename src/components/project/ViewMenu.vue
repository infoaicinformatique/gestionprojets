<template>
	<div class="gp-viewmenu">
		<NcActions :menu-name="current ? current.name : t('gestionprojets', 'Vues')" :force-name="true">
			<template #icon>
				<ViewListIcon :size="20" />
			</template>
			<NcActionCaption v-if="views.length" :name="t('gestionprojets', 'Vues enregistrées')" />
			<NcActionButton v-for="v in views"
				:key="v.id"
				:close-after-click="true"
				@click="$emit('apply', v)">
				<template #icon>
					<AccountGroupIcon v-if="v.shared" :size="20" />
					<AccountIcon v-else :size="20" />
				</template>
				{{ v.name }}
			</NcActionButton>
			<NcActionSeparator v-if="views.length" />
			<NcActionButton :close-after-click="true" @click="openSave(false)">
				<template #icon>
					<ContentSaveIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Enregistrer la vue actuelle…') }}
			</NcActionButton>
			<NcActionButton v-if="current && editable(current)" :close-after-click="true" @click="overwrite">
				<template #icon>
					<ContentSaveEditIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Mettre à jour « {name} »', { name: current.name }) }}
			</NcActionButton>
			<NcActionButton v-if="current && editable(current)" :close-after-click="true" @click="remove(current)">
				<template #icon>
					<DeleteIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Supprimer « {name} »', { name: current.name }) }}
			</NcActionButton>
			<NcActionButton v-if="current" :close-after-click="true" @click="$emit('reset')">
				<template #icon>
					<CloseIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Revenir à la liste complète') }}
			</NcActionButton>
		</NcActions>

		<NcDialog v-if="saving" :name="t('gestionprojets', 'Enregistrer la vue')" @closing="saving = false">
			<form class="gp-modal" @submit.prevent="save">
				<NcTextField :value.sync="name" :label="t('gestionprojets', 'Nom de la vue')" :autofocus="true" />
				<NcCheckboxRadioSwitch v-if="canEdit" :checked.sync="shared">
					{{ t('gestionprojets', 'Partager avec l\'équipe du projet') }}
				</NcCheckboxRadioSwitch>
				<div class="gp-modal__actions">
					<NcButton @click="saving = false">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="!name.trim()">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcDialog>
	</div>
</template>

<script>
import { NcActionButton, NcActionCaption, NcActions, NcActionSeparator, NcButton, NcCheckboxRadioSwitch, NcDialog, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import ViewListIcon from 'vue-material-design-icons/ViewList.vue'
import AccountGroupIcon from 'vue-material-design-icons/AccountGroup.vue'
import AccountIcon from 'vue-material-design-icons/Account.vue'
import ContentSaveIcon from 'vue-material-design-icons/ContentSave.vue'
import ContentSaveEditIcon from 'vue-material-design-icons/ContentSaveEdit.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import { api, errorMessage } from '../../services/api.js'
import { store, getters } from '../../store/index.js'

export default {
	name: 'ViewMenu',
	components: {
		NcActionButton, NcActionCaption, NcActions, NcActionSeparator, NcButton, NcCheckboxRadioSwitch, NcDialog, NcTextField,
		ViewListIcon, AccountGroupIcon, AccountIcon, ContentSaveIcon, ContentSaveEditIcon, DeleteIcon, CloseIcon,
	},
	props: {
		/** Configuration actuelle (filtres + regroupement) */
		config: { type: Object, required: true },
		current: { type: Object, default: null },
	},
	data() {
		return { views: [], saving: false, name: '', shared: false }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
	},
	created() {
		this.load()
	},
	methods: {
		async load() {
			try {
				this.views = await api.listViews(store.project.id)
			} catch (e) {
				this.views = []
			}
		},
		editable(v) {
			return v.userId === getCurrentUser()?.uid || getters.canManage()
		},
		openSave() {
			this.name = ''
			this.shared = false
			this.saving = true
		},
		async save() {
			try {
				const v = await api.createView(store.project.id, { name: this.name.trim(), config: this.config, shared: this.shared })
				this.saving = false
				await this.load()
				this.$emit('apply', v)
				showSuccess(this.t('gestionprojets', 'Vue « {name} » enregistrée', { name: v.name }))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async overwrite() {
			try {
				const v = await api.updateView(this.current.id, { config: this.config })
				await this.load()
				this.$emit('apply', v)
				showSuccess(this.t('gestionprojets', 'Vue « {name} » mise à jour', { name: v.name }))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(v) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer la vue « {name} » ?', { name: v.name }))) return
			try {
				await api.deleteView(v.id)
				await this.load()
				this.$emit('reset')
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>
