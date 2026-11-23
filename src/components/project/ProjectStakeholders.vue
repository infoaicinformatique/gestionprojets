<template>
	<section class="gp-card gp-stake">
		<h3>{{ t('gestionprojets', 'Parties prenantes') }}</h3>
		<p class="gp-muted">
			{{ t('gestionprojets', 'Clients, fournisseurs, partenaires… issus de vos carnets d\'adresses Nextcloud (Contacts). Ils peuvent recevoir le rapport d\'avancement par e-mail.') }}
		</p>
		<p v-if="store.config.contactsAddressbook" class="gp-muted">
			📇 {{ t('gestionprojets', 'Ils forment le carnet d\'adresses « Projet : {name} », visible dans Contacts et synchronisé sur vos téléphones et logiciels (CardDAV).', { name: projectName }) }}
		</p>
		<div v-if="canManage" class="gp-stake__add">
			<NcSelect v-model="picked"
				class="gp-stake__picker"
				:options="results"
				label="name"
				:filterable="false"
				:loading="searching"
				:input-label="t('gestionprojets', 'Rechercher dans Contacts')"
				:placeholder="t('gestionprojets', 'Nom, e-mail ou organisation…')"
				@search="onSearch">
				<template #option="o">
					<div class="gp-stake__opt">
						<strong>{{ o.name }}</strong>
						<span class="gp-muted">{{ [o.organization, o.email].filter(Boolean).join(' · ') }}</span>
					</div>
				</template>
				<template #no-options>
					{{ t('gestionprojets', 'Saisissez au moins 2 caractères') }}
				</template>
			</NcSelect>
			<NcSelect v-model="role"
				:options="roles"
				label="label"
				:reduce="(r) => r.id"
				:clearable="false"
				:input-label="t('gestionprojets', 'Rôle')" />
			<NcButton type="primary" :disabled="!picked" @click="add">
				{{ t('gestionprojets', 'Ajouter') }}
			</NcButton>
		</div>
		<p v-if="!items.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucune partie prenante.') }}
		</p>
		<ul class="gp-stake__list">
			<li v-for="s in items" :key="s.id">
				<NcAvatar :display-name="s.name" :is-no-user="true" :size="32" />
				<div class="gp-stake__info">
					<strong>{{ s.name }}</strong>
					<span class="gp-muted">{{ [roleLabel(s.role), s.organization].filter(Boolean).join(' · ') }}</span>
					<span class="gp-muted gp-small">{{ [s.email, s.phone].filter(Boolean).join(' · ') }}</span>
				</div>
				<NcActions>
					<NcActionLink v-if="s.email" :href="composeUrl(s.email, subject)" target="_blank">
						<template #icon>
							<EmailIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Écrire') }}
					</NcActionLink>
					<NcActionLink v-if="s.phone" :href="'tel:' + s.phone">
						<template #icon>
							<PhoneIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Appeler') }}
					</NcActionLink>
					<NcActionLink v-if="s.contactUrl && store.config.contactsEnabled" :href="s.contactUrl" target="_blank">
						<template #icon>
							<CardAccountDetailsIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Ouvrir dans Contacts') }}
					</NcActionLink>
					<NcActionButton v-if="canManage" :close-after-click="true" @click="remove(s)">
						<template #icon>
							<DeleteIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Retirer') }}
					</NcActionButton>
				</NcActions>
			</li>
		</ul>
	</section>
</template>

<script>
import { NcActionButton, NcActionLink, NcActions, NcAvatar, NcButton, NcSelect } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import EmailIcon from 'vue-material-design-icons/Email.vue'
import PhoneIcon from 'vue-material-design-icons/Phone.vue'
import CardAccountDetailsIcon from 'vue-material-design-icons/CardAccountDetails.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { api, errorMessage } from '../../services/api.js'
import { composeUrl, projectSubject } from '../../services/mail.js'
import { store, getters, actions } from '../../store/index.js'

export const STAKEHOLDER_ROLES = [
	{ id: 'client', label: 'Client' },
	{ id: 'supplier', label: 'Fournisseur' },
	{ id: 'partner', label: 'Partenaire' },
	{ id: 'sponsor', label: 'Commanditaire' },
	{ id: 'user', label: 'Utilisateur final' },
	{ id: 'other', label: 'Autre' },
]

export default {
	name: 'ProjectStakeholders',
	components: { NcActionButton, NcActionLink, NcActions, NcAvatar, NcButton, NcSelect, EmailIcon, PhoneIcon, CardAccountDetailsIcon, DeleteIcon },
	data() {
		return { store, items: [], results: [], picked: null, searching: false, role: 'client', roles: STAKEHOLDER_ROLES }
	},
	computed: {
		canManage() {
			return getters.canManage()
		},
		subject() {
			return projectSubject(store.project)
		},
		projectName() {
			return store.project?.name || ''
		},
	},
	created() {
		this.load()
	},
	methods: {
		composeUrl,
		roleLabel(id) {
			return STAKEHOLDER_ROLES.find((r) => r.id === id)?.label || ''
		},
		async load() {
			this.items = await api.listStakeholders(store.project.id)
		},
		onSearch(term) {
			clearTimeout(this.timer)
			if (!term || term.trim().length < 2) {
				this.results = []
				return
			}
			this.timer = setTimeout(async () => {
				this.searching = true
				try {
					const found = await api.searchContacts(term.trim())
					this.results = found.map((c, i) => ({ ...c, key: i }))
				} finally {
					this.searching = false
				}
			}, 300)
		},
		async add() {
			try {
				const s = await api.addStakeholder(store.project.id, { ...this.picked, role: this.role })
				this.items.push(s)
				this.items.sort((a, b) => a.name.localeCompare(b.name))
				this.picked = null
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(s) {
			if (!window.confirm(this.t('gestionprojets', 'Retirer {name} des parties prenantes ?', { name: s.name }))) return
			await api.deleteStakeholder(s.id)
			this.items = this.items.filter((x) => x.id !== s.id)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-stake {
	&__add {
		display: flex;
		gap: 8px;
		align-items: flex-end;
		flex-wrap: wrap;
		margin-bottom: 12px;
	}

	&__picker {
		flex: 1 1 240px;
	}

	&__opt {
		display: flex;
		flex-direction: column;
		line-height: 1.3;

		.gp-muted {
			font-size: 12px;
		}
	}

	&__list li {
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 6px 0;
		border-bottom: 1px solid var(--color-border);
	}

	&__info {
		flex: 1;
		min-width: 0;
		display: flex;
		flex-direction: column;
		line-height: 1.3;
	}
}

.gp-small {
	font-size: 12px;
}
</style>
