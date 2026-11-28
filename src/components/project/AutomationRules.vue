<template>
	<div class="gp-rules">
		<div class="gp-toolbar">
			<NcButton v-if="canManage" type="primary" @click="edit(null)">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvelle règle') }}
			</NcButton>
			<p class="gp-muted gp-small">
				{{ t('gestionprojets', 'Les règles agissent toutes seules sur les tâches du projet, au nom de leur auteur. Une règle ne déclenche pas les autres.') }}
			</p>
		</div>

		<div v-if="canManage && !rules.length && !loading" class="gp-rules__templates">
			<h3>{{ t('gestionprojets', 'Pour commencer') }}</h3>
			<div class="gp-rules__tpl-grid">
				<button v-for="tpl in templates" :key="tpl.key" class="gp-card gp-rules__tpl" @click="fromTemplate(tpl)">
					<strong>{{ tpl.name }}</strong>
					<span class="gp-muted gp-small">{{ tpl.description }}</span>
				</button>
			</div>
		</div>

		<ul class="gp-rules__list">
			<li v-for="r in rules" :key="r.id" class="gp-card" :class="{ off: !r.enabled }">
				<RobotIcon :size="22" class="gp-rules__icon" />
				<div class="gp-rules__main">
					<strong>{{ r.name }}</strong>
					<span class="gp-small">{{ describe(r) }}</span>
					<span class="gp-muted gp-small">
						{{ n('gestionprojets', 'Exécutée {n} fois', 'Exécutée {n} fois', r.runCount, { n: r.runCount }) }}<template v-if="r.lastRun">
							· {{ t('gestionprojets', 'dernière fois {date}', { date: relativeTime(r.lastRun) }) }}
						</template>
						· {{ r.createdByName }}
					</span>
				</div>
				<NcCheckboxRadioSwitch v-if="canManage" type="switch" :checked="r.enabled" @update:checked="toggle(r, $event)">
					{{ r.enabled ? t('gestionprojets', 'Active') : t('gestionprojets', 'Inactive') }}
				</NcCheckboxRadioSwitch>
				<NcActions v-if="canManage">
					<NcActionButton :close-after-click="true" @click="edit(r)">
						<template #icon>
							<PencilIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Modifier') }}
					</NcActionButton>
					<NcActionButton :close-after-click="true" @click="remove(r)">
						<template #icon>
							<DeleteIcon :size="20" />
						</template>
						{{ t('gestionprojets', 'Supprimer') }}
					</NcActionButton>
				</NcActions>
			</li>
		</ul>
		<NcButton v-if="canManage && rules.length" type="tertiary" @click="showTemplates = !showTemplates">
			{{ t('gestionprojets', 'Modèles de règles…') }}
		</NcButton>
		<div v-if="showTemplates && rules.length" class="gp-rules__tpl-grid">
			<button v-for="tpl in templates" :key="tpl.key" class="gp-card gp-rules__tpl" @click="fromTemplate(tpl)">
				<strong>{{ tpl.name }}</strong>
				<span class="gp-muted gp-small">{{ tpl.description }}</span>
			</button>
		</div>

		<div v-if="runs.length" class="gp-rules__runs">
			<h3>{{ t('gestionprojets', 'Dernières exécutions') }}</h3>
			<ul>
				<li v-for="(run, i) in runs" :key="i">
					<span class="gp-muted gp-small">{{ relativeTime(run.ranAt) }}</span>
					<strong>{{ ruleName(run.ruleId) }}</strong>
					<a v-if="run.taskTitle" href="#" @click.prevent="openTask(run.taskId)">{{ run.taskTitle }}</a>
					<span class="gp-muted gp-small">{{ run.summary }}</span>
				</li>
			</ul>
		</div>

		<RuleEditor v-if="editing"
			:rule="editing"
			:people="people"
			@close="editing = null"
			@saved="editing = null; load()" />
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import RobotIcon from 'vue-material-design-icons/Robot.vue'
import RuleEditor from './RuleEditor.vue'
import { store, getters, actions } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { relativeTime } from '../../utils/dates.js'
import { summary, TEMPLATES } from '../../utils/rules.js'

export default {
	name: 'AutomationRules',
	components: { NcActionButton, NcActions, NcButton, NcCheckboxRadioSwitch, PlusIcon, PencilIcon, DeleteIcon, RobotIcon, RuleEditor },
	data() {
		return { rules: [], runs: [], loading: true, editing: null, templates: TEMPLATES, showTemplates: false }
	},
	computed: {
		canManage() {
			return getters.canManage()
		},
		people() {
			const p = store.project
			const list = (p?.members || []).filter((m) => m.type === 'user').map((m) => ({ id: m.principal, name: m.displayName }))
			if (p?.ownerId && !list.some((m) => m.id === p.ownerId)) list.unshift({ id: p.ownerId, name: p.ownerDisplayName })
			return list
		},
	},
	created() {
		this.load()
	},
	methods: {
		relativeTime,
		async load() {
			try {
				const res = await api.listRules(store.project.id)
				this.rules = res.rules
				this.runs = res.runs
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		describe(r) {
			return summary(r, { labels: store.project?.labels || [], people: this.people })
		},
		ruleName(id) {
			return this.rules.find((r) => r.id === id)?.name || ''
		},
		edit(r) {
			this.editing = r ? JSON.parse(JSON.stringify(r)) : { name: '', enabled: true, trigger: 'task_created', triggerValue: '', conditions: {}, actions: [] }
		},
		fromTemplate(tpl) {
			this.showTemplates = false
			this.editing = { name: tpl.name, enabled: true, ...JSON.parse(JSON.stringify(tpl.rule)) }
		},
		async toggle(r, enabled) {
			try {
				await api.updateRule(store.project.id, r.id, { enabled })
				r.enabled = enabled
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(r) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer la règle « {name} » ?', { name: r.name }))) return
			try {
				await api.deleteRule(store.project.id, r.id)
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		openTask(id) {
			actions.openTask(id)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-rules {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 1000px;

	&__list {
		list-style: none;
		margin: 0;
		padding: 0;
		display: flex;
		flex-direction: column;
		gap: 8px;

		li {
			display: flex;
			align-items: center;
			gap: 12px;
			padding: 10px 14px;

			&.off {
				opacity: .6;
			}
		}
	}

	&__icon {
		color: var(--color-primary-element);
	}

	&__main {
		flex: 1 1 auto;
		display: flex;
		flex-direction: column;
		gap: 2px;
		min-width: 0;
	}

	&__tpl-grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
		gap: 10px;
	}

	&__tpl {
		display: flex;
		flex-direction: column;
		gap: 4px;
		text-align: left;
		cursor: pointer;
		height: auto;
		white-space: normal;
		font-weight: normal;

		&:hover {
			border-color: var(--color-primary-element);
		}
	}

	&__runs ul {
		list-style: none;
		margin: 0;
		padding: 0;

		li {
			display: flex;
			gap: 8px;
			align-items: baseline;
			flex-wrap: wrap;
			padding: 4px 0;
			border-bottom: 1px solid var(--color-border);
		}
	}
}
</style>
