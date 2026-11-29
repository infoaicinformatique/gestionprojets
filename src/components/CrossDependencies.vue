<template>
	<div class="gp-field gp-xdeps">
		<span>{{ t('gestionprojets', 'Dépendances avec d\'autres projets') }}</span>
		<ul v-if="deps.predecessors.length || deps.successors.length" class="gp-deps">
			<li v-for="d in deps.predecessors" :key="'p' + d.id">
				<span class="gp-muted gp-small">{{ t('gestionprojets', 'attend') }}</span>
				<span class="gp-xdeps__dot" :style="{ background: d.projectColor || '#999' }" />
				<router-link v-if="d.taskId" :to="{ name: 'task', params: { id: d.projectId, taskId: d.taskId } }">
					{{ d.title }}
				</router-link>
				<span v-else>{{ d.title }}</span>
				<span class="gp-muted gp-small">
					{{ d.projectName }}<template v-if="d.endDate"> · {{ t('gestionprojets', 'fin {d}', { d: formatDate(d.endDate) }) }}</template><template v-if="d.lag"> · {{ d.lag > 0 ? '+' : '' }}{{ d.lag }} j</template>
				</span>
				<NcButton v-if="canEdit"
					type="tertiary"
					:aria-label="t('gestionprojets', 'Supprimer')"
					@click="remove(d)">
					✕
				</NcButton>
			</li>
			<li v-for="d in deps.successors" :key="'s' + d.id">
				<span class="gp-muted gp-small">{{ t('gestionprojets', 'bloque') }}</span>
				<span class="gp-xdeps__dot" :style="{ background: d.projectColor || '#999' }" />
				<router-link v-if="d.taskId" :to="{ name: 'task', params: { id: d.projectId, taskId: d.taskId } }">
					{{ d.title }}
				</router-link>
				<span v-else>{{ d.title }}</span>
				<span class="gp-muted gp-small">{{ d.projectName }}<template v-if="d.startDate"> · {{ t('gestionprojets', 'début {d}', { d: formatDate(d.startDate) }) }}</template></span>
			</li>
		</ul>
		<div v-if="canEdit" class="gp-form-row gp-deps__add">
			<NcSelect v-model="picked"
				:options="options"
				label="label"
				:filterable="false"
				:loading="searching"
				:aria-label-combobox="t('gestionprojets', 'Cette tâche attend une tâche d\'un autre projet…')"
				:placeholder="t('gestionprojets', 'Cette tâche attend une tâche d\'un autre projet…')"
				@search="search" />
			<label class="gp-xdeps__lag">
				<span class="gp-small">{{ t('gestionprojets', 'Délai (jours)') }}</span>
				<input v-model.number="lag"
					type="number"
					:title="t('gestionprojets', 'Jours à attendre après la fin de la tâche attendue')">
			</label>
			<NcButton :disabled="!picked" @click="add">
				{{ t('gestionprojets', 'Lier') }}
			</NcButton>
		</div>
		<p v-if="canEdit" class="gp-muted gp-small">
			{{ t('gestionprojets', 'Si la tâche attendue est repoussée, celle-ci (et ce qui en dépend dans ce projet) est décalée d\'autant, et les responsables sont prévenus.') }}
		</p>
	</div>
</template>

<script>
import { NcButton, NcSelect } from '@nextcloud/vue'
import { showError, showInfo } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'
import { actions, store } from '../store/index.js'
import { formatDate } from '../utils/dates.js'

export default {
	name: 'CrossDependencies',
	components: { NcButton, NcSelect },
	props: {
		taskId: { type: Number, required: true },
		canEdit: { type: Boolean, default: false },
	},
	data() {
		return { deps: { predecessors: [], successors: [] }, options: [], picked: null, lag: 0, searching: false }
	},
	watch: {
		taskId: {
			immediate: true,
			handler() {
				this.load()
			},
		},
	},
	methods: {
		formatDate,
		async load() {
			try {
				this.deps = await api.crossDependencies(this.taskId)
			} catch (e) {
				this.deps = { predecessors: [], successors: [] }
			}
		},
		search(q) {
			clearTimeout(this.timer)
			if (!q || q.length < 2) return
			this.timer = setTimeout(async () => {
				this.searching = true
				try {
					const list = await api.searchCrossTasks(this.taskId, q)
					this.options = list.map((x) => ({ ...x, label: x.projectName + ' — ' + x.title + (x.endDate ? ' (' + formatDate(x.endDate) + ')' : '') }))
				} catch (e) {
					this.options = []
				} finally {
					this.searching = false
				}
			}, 250)
		},
		async add() {
			try {
				const res = await api.addCrossDependency(this.taskId, this.picked.id, this.lag || 0)
				this.deps = res
				this.picked = null
				this.lag = 0
				const moved = Object.keys(res.shifted || {}).length
				if (moved) {
					showInfo(this.n('gestionprojets', '{n} tâche repoussée pour respecter la dépendance', '{n} tâches repoussées pour respecter la dépendance', moved, { n: moved }))
					if (store.project) actions.loadTasks(store.project.id).catch(() => {})
				}
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(d) {
			try {
				await api.removeCrossDependency(d.id)
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped>
.gp-xdeps__dot {
	display: inline-block;
	width: 8px;
	height: 8px;
	border-radius: 50%;
}

.gp-xdeps__lag {
	display: flex;
	flex-direction: column;
	width: 90px;
}
</style>
