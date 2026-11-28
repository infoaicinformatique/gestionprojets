<template>
	<div class="gp-bulk" role="toolbar" :aria-label="t('gestionprojets', 'Actions sur la sélection')">
		<strong>{{ n('gestionprojets', '{n} tâche sélectionnée', '{n} tâches sélectionnées', ids.length, { n: ids.length }) }}</strong>

		<NcActions :menu-name="t('gestionprojets', 'Statut')" :force-name="true" :disabled="busy">
			<template #icon>
				<ProgressCheckIcon :size="20" />
			</template>
			<NcActionButton v-for="s in statuses" :key="s.id" :close-after-click="true" @click="run('status', { status: s.id })">
				{{ s.label }}
			</NcActionButton>
		</NcActions>
		<NcActions :menu-name="t('gestionprojets', 'Priorité')" :force-name="true" :disabled="busy">
			<template #icon>
				<FlagIcon :size="20" />
			</template>
			<NcActionButton v-for="p in priorities" :key="p.id" :close-after-click="true" @click="run('priority', { priority: p.id })">
				{{ p.label }}
			</NcActionButton>
		</NcActions>
		<NcButton :disabled="busy" @click="dialog = 'people'">
			<template #icon>
				<AccountMultipleIcon :size="20" />
			</template>
			{{ t('gestionprojets', 'Personnes…') }}
		</NcButton>
		<NcButton v-if="labels.length" :disabled="busy" @click="dialog = 'labels'">
			<template #icon>
				<TagIcon :size="20" />
			</template>
			{{ t('gestionprojets', 'Étiquettes…') }}
		</NcButton>
		<NcButton :disabled="busy" @click="dialog = 'shift'">
			<template #icon>
				<CalendarArrowRightIcon :size="20" />
			</template>
			{{ t('gestionprojets', 'Décaler…') }}
		</NcButton>
		<NcButton :disabled="busy" @click="dialog = 'move'">
			<template #icon>
				<FolderMoveIcon :size="20" />
			</template>
			{{ t('gestionprojets', 'Déplacer…') }}
		</NcButton>
		<NcButton type="error" :disabled="busy" @click="remove">
			<template #icon>
				<DeleteIcon :size="20" />
			</template>
			{{ t('gestionprojets', 'Supprimer') }}
		</NcButton>
		<span class="spacer" />
		<NcButton type="tertiary" @click="$emit('clear')">
			{{ t('gestionprojets', 'Désélectionner') }}
		</NcButton>

		<NcDialog v-if="dialog" :name="dialogTitle" @closing="dialog = null">
			<div class="gp-modal gp-bulk__dialog">
				<template v-if="dialog === 'people'">
					<div class="gp-bulk__modes">
						<NcCheckboxRadioSwitch v-for="m in peopleModes"
							:key="m.id"
							:checked.sync="peopleMode"
							:value="m.id"
							name="gp-bulk-people"
							type="radio">
							{{ m.label }}
						</NcCheckboxRadioSwitch>
					</div>
					<ResourcePicker v-model="people" :label="t('gestionprojets', 'Personnes ou ressources')" />
				</template>
				<template v-else-if="dialog === 'labels'">
					<div class="gp-bulk__modes">
						<NcCheckboxRadioSwitch :checked.sync="labelMode" value="addLabels" name="gp-bulk-labels" type="radio">
							{{ t('gestionprojets', 'Ajouter') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch :checked.sync="labelMode" value="removeLabels" name="gp-bulk-labels" type="radio">
							{{ t('gestionprojets', 'Retirer') }}
						</NcCheckboxRadioSwitch>
					</div>
					<NcSelect v-model="pickedLabels"
						:aria-label-combobox="t('gestionprojets', 'Étiquettes')"
						:options="labels"
						:multiple="true"
						label="name">
						<template #option="option">
							<span class="gp-label-chip" :style="{ background: option.color }">{{ option.name }}</span>
						</template>
					</NcSelect>
				</template>
				<template v-else-if="dialog === 'shift'">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Nombre de jours (négatif pour avancer)') }}</span>
						<input v-model.number="days" type="number" step="1">
					</label>
					<p class="gp-muted gp-small">
						{{ t('gestionprojets', 'Le début et la fin de chaque tâche sont décalés ; les phases suivent leurs sous-tâches et les tâches dépendantes sont replanifiées si besoin.') }}
					</p>
				</template>
				<template v-else-if="dialog === 'move'">
					<NcSelect v-model="target"
						:options="parents"
						label="label"
						:input-label="t('gestionprojets', 'Nouvelle tâche parente / phase')"
						:placeholder="t('gestionprojets', 'Aucune (niveau racine)')" />
				</template>
				<div class="gp-modal__actions">
					<NcButton @click="dialog = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" :disabled="busy || !dialogValid" @click="apply">
						{{ t('gestionprojets', 'Appliquer') }}
					</NcButton>
				</div>
			</div>
		</NcDialog>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, NcDialog, NcSelect } from '@nextcloud/vue'
import { showSuccess, showWarning } from '@nextcloud/dialogs'
import ProgressCheckIcon from 'vue-material-design-icons/ProgressCheck.vue'
import FlagIcon from 'vue-material-design-icons/Flag.vue'
import AccountMultipleIcon from 'vue-material-design-icons/AccountMultiple.vue'
import TagIcon from 'vue-material-design-icons/Tag.vue'
import CalendarArrowRightIcon from 'vue-material-design-icons/CalendarArrowRight.vue'
import FolderMoveIcon from 'vue-material-design-icons/FolderMove.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import ResourcePicker from '../ResourcePicker.vue'
import { TASK_STATUSES, PRIORITIES } from '../../utils/constants.js'
import { store, getters, actions } from '../../store/index.js'

export default {
	name: 'BulkBar',
	components: {
		NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, NcDialog, NcSelect, ResourcePicker,
		ProgressCheckIcon, FlagIcon, AccountMultipleIcon, TagIcon, CalendarArrowRightIcon, FolderMoveIcon, DeleteIcon,
	},
	props: {
		ids: { type: Array, required: true },
	},
	data() {
		return {
			busy: false,
			dialog: null,
			statuses: TASK_STATUSES,
			priorities: PRIORITIES,
			peopleModes: [
				{ id: 'assign', label: this.t('gestionprojets', 'Ajouter') },
				{ id: 'unassign', label: this.t('gestionprojets', 'Retirer') },
				{ id: 'setAssignees', label: this.t('gestionprojets', 'Remplacer') },
			],
			peopleMode: 'assign',
			people: [],
			labelMode: 'addLabels',
			pickedLabels: [],
			days: 7,
			target: null,
		}
	},
	computed: {
		labels() {
			return store.project?.labels || []
		},
		parents() {
			const selected = new Set(this.ids)
			return getters.tree()
				.filter(({ task }) => task.type !== 'milestone' && !selected.has(task.id))
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
		dialogTitle() {
			return {
				people: this.t('gestionprojets', 'Personnes affectées'),
				labels: this.t('gestionprojets', 'Étiquettes'),
				shift: this.t('gestionprojets', 'Décaler les dates'),
				move: this.t('gestionprojets', 'Déplacer sous une phase'),
			}[this.dialog]
		},
		dialogValid() {
			if (this.dialog === 'people') return this.people.length > 0 || this.peopleMode === 'setAssignees'
			if (this.dialog === 'labels') return this.pickedLabels.length > 0
			if (this.dialog === 'shift') return Number.isInteger(this.days) && this.days !== 0
			return true
		},
	},
	methods: {
		async run(action, value = {}) {
			this.busy = true
			try {
				const { updated, errors } = await actions.bulk(this.ids, action, value)
				if (errors.length) {
					showWarning(this.n('gestionprojets', '{n} tâche non modifiée : {details}', '{n} tâches non modifiées : {details}', errors.length, {
						n: errors.length,
						details: errors.slice(0, 3).map((e) => '« ' + e.title + ' » (' + e.error + ')').join(', ') + (errors.length > 3 ? '…' : ''),
					}))
				}
				if (updated) {
					showSuccess(this.n('gestionprojets', '{n} tâche modifiée', '{n} tâches modifiées', updated, { n: updated }))
				}
				if (action === 'delete') this.$emit('clear')
				this.dialog = null
			} catch (e) {
				// erreur affichée par le store
			} finally {
				this.busy = false
			}
		},
		apply() {
			if (this.dialog === 'people') {
				this.run(this.peopleMode, { assignees: this.people.map((p) => ({ resourceId: p.resourceId, userId: p.userId })) })
			} else if (this.dialog === 'labels') {
				this.run(this.labelMode, { labels: this.pickedLabels.map((l) => l.id) })
			} else if (this.dialog === 'shift') {
				this.run('shift', { days: this.days })
			} else if (this.dialog === 'move') {
				this.run('move', { parentId: this.target?.id || null })
			}
		},
		remove() {
			const msg = this.n('gestionprojets', 'Supprimer {n} tâche et ses sous-tâches ?', 'Supprimer {n} tâches et leurs sous-tâches ?', this.ids.length, { n: this.ids.length })
			if (window.confirm(msg)) {
				this.run('delete')
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-bulk {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	padding: 6px 10px;
	margin-bottom: 8px;
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element-light);

	.spacer {
		flex: 1 1 auto;
	}

	&__dialog {
		min-width: min(420px, 90vw);
	}

	&__modes {
		display: flex;
		gap: 16px;
		flex-wrap: wrap;
	}
}
</style>
