<template>
	<div class="gp-members">
		<section class="gp-card">
			<h3>{{ t('gestionprojets', 'Équipe du projet') }}</h3>
			<p class="gp-muted">
				{{ t('gestionprojets', 'Ajoutez des utilisateurs ou des groupes Nextcloud (annuaire LDAP/AD compris). Les membres d\'un groupe héritent de son rôle. Le dossier du projet leur est partagé automatiquement.') }}
			</p>
			<div v-if="canManage" class="gp-members__add">
				<PrincipalPicker ref="picker"
					class="gp-members__picker"
					:exclude="existing"
					:label="t('gestionprojets', 'Ajouter un membre')"
					@select="selected = $event" />
				<NcSelect v-model="role"
					:options="roles"
					label="label"
					:reduce="(r) => r.id"
					:clearable="false"
					:input-label="t('gestionprojets', 'Rôle')" />
				<NcButton type="primary" :disabled="!selected" @click="add">
					{{ t('gestionprojets', 'Ajouter') }}
				</NcButton>
			</div>
			<table class="gp-table">
				<thead>
					<tr>
						<th>{{ t('gestionprojets', 'Membre') }}</th>
						<th>{{ t('gestionprojets', 'Type') }}</th>
						<th>{{ t('gestionprojets', 'Rôle') }}</th>
						<th />
					</tr>
				</thead>
				<tbody>
					<tr v-for="m in project.members" :key="m.id">
						<td>
							<div class="gp-members__who">
								<NcAvatar v-if="m.type === 'user'" :user="m.principal" :size="32" :show-user-status="false" />
								<span v-else class="gp-members__group"><AccountMultipleIcon :size="20" /></span>
								<div>
									<strong>{{ m.displayName }}</strong>
									<span v-if="m.principal === project.ownerId" class="gp-badge" style="--gp-badge-color: #9b59b6">{{ t('gestionprojets', 'Propriétaire') }}</span>
								</div>
							</div>
						</td>
						<td class="gp-muted">
							{{ m.type === 'group' ? t('gestionprojets', 'Groupe') : t('gestionprojets', 'Utilisateur') }}
						</td>
						<td>
							<NcSelect :aria-label-combobox="t('gestionprojets', 'Rôle')" v-if="canManage && m.principal !== project.ownerId"
								:value="m.role"
								:options="roles"
								label="label"
								:reduce="(r) => r.id"
								:clearable="false"
								@input="updateRole(m, $event)" />
							<span v-else>{{ roleLabel(m.role) }}</span>
						</td>
						<td>
							<NcActions v-if="canManage && m.principal !== project.ownerId">
								<NcActionButton v-if="isOwner && m.type === 'user'" :close-after-click="true" @click="transfer(m)">
									<template #icon>
										<CrownIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Transférer la propriété') }}
								</NcActionButton>
								<NcActionButton :close-after-click="true" @click="remove(m)">
									<template #icon>
										<DeleteIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Retirer du projet') }}
								</NcActionButton>
							</NcActions>
						</td>
					</tr>
				</tbody>
			</table>
			<details class="gp-members__help">
				<summary>{{ t('gestionprojets', 'À propos des rôles') }}</summary>
				<ul>
					<li><strong>{{ t('gestionprojets', 'Gestionnaire') }}</strong> : {{ t('gestionprojets', 'gère le projet, l\'équipe, les étiquettes et peut tout modifier.') }}</li>
					<li><strong>{{ t('gestionprojets', 'Membre') }}</strong> : {{ t('gestionprojets', 'crée et modifie les tâches, joint des fichiers, saisit du temps.') }}</li>
					<li><strong>{{ t('gestionprojets', 'Lecteur') }}</strong> : {{ t('gestionprojets', 'consulte le projet et peut commenter.') }}</li>
				</ul>
			</details>
		</section>

		<ProjectStakeholders />

		<section class="gp-card">
			<h3>{{ t('gestionprojets', 'Étiquettes') }}</h3>
			<div class="gp-labels-edit">
				<div v-for="l in project.labels" :key="l.id" class="gp-labels-edit__row">
					<NcColorPicker :value="l.color" @submit="updateLabel(l, { color: $event })">
						<button class="gp-color" :style="{ background: l.color }" :aria-label="t('gestionprojets', 'Couleur')" />
					</NcColorPicker>
					<input :value="l.name"
						type="text"
						:disabled="!canEdit"
						@change="updateLabel(l, { name: $event.target.value })">
					<NcButton v-if="canManage"
						type="tertiary"
						:aria-label="t('gestionprojets', 'Supprimer')"
						@click="deleteLabel(l)">
						<template #icon>
							<DeleteIcon :size="18" />
						</template>
					</NcButton>
				</div>
				<form v-if="canEdit" class="gp-labels-edit__row" @submit.prevent="addLabel">
					<NcColorPicker v-model="newLabel.color">
						<button type="button" class="gp-color" :style="{ background: newLabel.color }" :aria-label="t('gestionprojets', 'Couleur')" />
					</NcColorPicker>
					<input v-model="newLabel.name" type="text" :placeholder="t('gestionprojets', 'Nouvelle étiquette')">
					<NcButton native-type="submit" :disabled="!newLabel.name.trim()">
						{{ t('gestionprojets', 'Ajouter') }}
					</NcButton>
				</form>
			</div>
		</section>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcAvatar, NcButton, NcColorPicker, NcSelect } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import AccountMultipleIcon from 'vue-material-design-icons/AccountMultiple.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import CrownIcon from 'vue-material-design-icons/Crown.vue'
import PrincipalPicker from '../PrincipalPicker.vue'
import ProjectStakeholders from './ProjectStakeholders.vue'
import { api, errorMessage } from '../../services/api.js'
import { store, getters, actions } from '../../store/index.js'
import { ROLES, COLORS } from '../../utils/constants.js'
import { syncParticipants } from '../../services/talk.js'
import { shareWithMembers } from '../../services/forms.js'
import { listCollectives, addMembers } from '../../services/collectives.js'

export default {
	name: 'ProjectMembers',
	components: { NcActionButton, NcActions, NcAvatar, NcButton, NcColorPicker, NcSelect, PrincipalPicker, ProjectStakeholders, AccountMultipleIcon, DeleteIcon, CrownIcon },
	data() {
		return {
			roles: ROLES,
			role: 'member',
			selected: null,
			newLabel: { name: '', color: COLORS[1] },
		}
	},
	computed: {
		project() {
			return store.project
		},
		canManage() {
			return getters.canManage()
		},
		canEdit() {
			return getters.canEdit()
		},
		isOwner() {
			return this.project.ownerId === getCurrentUser()?.uid
		},
		existing() {
			return this.project.members.map((m) => m.type + ':' + m.principal)
		},
	},
	methods: {
		roleLabel(id) {
			return ROLES.find((r) => r.id === id)?.label || id
		},
		async run(fn) {
			try {
				await fn()
				await actions.refreshProject()
				actions.touch()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		add() {
			const s = this.selected
			return this.run(async () => {
				const member = await api.addMember(this.project.id, s.type, s.id, this.role)
				await this.propagateMember(member)
				this.selected = null
				this.$refs.picker?.reset()
				showSuccess(this.t('gestionprojets', '{name} a été ajouté au projet', { name: s.displayName }))
			})
		},
		/**
		 * Ajoute le nouveau membre à la conversation Talk et au collectif du projet.
		 */
		async propagateMember(member) {
			const token = (this.project.talkUrl || '').split('/call/')[1]
			if (token && this.project.role === 'manager') {
				await syncParticipants(token, [member]).catch(() => {})
			}
			if (this.project.formId && store.config.formsEnabled) {
				await shareWithMembers(this.project.formId, [member]).catch(() => {})
			}
			if (this.project.collectiveId && store.config.collectivesEnabled) {
				const c = (await listCollectives().catch(() => [])).find((x) => x.id === this.project.collectiveId)
				if (c && c.circleId) await addMembers(c.circleId, [member]).catch(() => {})
			}
		},
		updateRole(m, role) {
			return this.run(() => api.updateMember(this.project.id, m.id, role))
		},
		remove(m) {
			if (!window.confirm(this.t('gestionprojets', 'Retirer {name} du projet ?', { name: m.displayName }))) return
			return this.run(() => api.removeMember(this.project.id, m.id))
		},
		transfer(m) {
			if (!window.confirm(this.t('gestionprojets', 'Transférer la propriété du projet à {name} ?', { name: m.displayName }))) return
			return this.run(() => api.transferProject(this.project.id, m.principal))
		},
		addLabel() {
			return this.run(async () => {
				await api.createLabel(this.project.id, this.newLabel.name.trim(), this.newLabel.color)
				this.newLabel = { name: '', color: COLORS[Math.floor(Math.random() * COLORS.length)] }
			})
		},
		updateLabel(l, data) {
			return this.run(() => api.updateLabel(l.id, data))
		},
		deleteLabel(l) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer l\'étiquette « {name} » ?', { name: l.name }))) return
			return this.run(() => api.deleteLabel(l.id))
		},
	},
}
</script>

<style scoped lang="scss">
.gp-members {
	display: grid;
	gap: 16px;
	grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
	align-items: start;

	@media (max-width: 1100px) {
		grid-template-columns: 1fr;
	}

	&__add {
		display: flex;
		gap: 8px;
		align-items: flex-end;
		flex-wrap: wrap;
		margin-bottom: 12px;
	}

	&__picker {
		flex: 1 1 280px;
	}

	&__who {
		display: flex;
		align-items: center;
		gap: 8px;
	}

	&__group {
		width: 32px;
		height: 32px;
		border-radius: 50%;
		background: var(--color-background-darker);
		display: inline-flex;
		align-items: center;
		justify-content: center;
	}

	&__help {
		margin-top: 12px;
		font-size: 13px;

		ul {
			margin: 8px 0 0 16px;
			list-style: disc;
		}
	}
}

.gp-labels-edit__row {
	display: flex;
	gap: 8px;
	align-items: center;
	margin-bottom: 6px;

	input {
		flex: 1;
		margin: 0;
	}
}
</style>
