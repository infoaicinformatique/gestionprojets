<template>
	<section class="gp-card gp-expenses">
		<h3>
			<CashMultipleIcon :size="18" />
			{{ t('gestionprojets', 'Dépenses (Cospend)') }}
			<span class="gp-spacer" />
			<NcButton v-if="canEdit"
				type="tertiary"
				:aria-label="t('gestionprojets', 'Ajouter une dépense')"
				:title="t('gestionprojets', 'Ajouter une dépense')"
				@click="showAdd = true">
				<template #icon>
					<CashPlusIcon :size="20" />
				</template>
			</NcButton>
			<NcButton type="tertiary"
				:href="project.cospendUrl"
				target="_blank"
				:aria-label="t('gestionprojets', 'Ouvrir dans Cospend')"
				:title="t('gestionprojets', 'Ouvrir dans Cospend')">
				<template #icon>
					<OpenInNewIcon :size="20" />
				</template>
			</NcButton>
		</h3>
		<div v-if="loading" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<p v-else-if="!expenses" class="gp-muted">
			{{ t('gestionprojets', 'Dépenses indisponibles (projet Cospend supprimé ou application désactivée).') }}
		</p>
		<template v-else>
			<div class="gp-expenses__total">
				<strong>{{ formatMoney(expenses.total, expenses.currency) }}</strong>
				<span class="gp-muted">
					{{ n('gestionprojets', '{n} dépense', '{n} dépenses', expenses.count, { n: expenses.count }) }}
					<template v-if="expenses.budget">
						· {{ t('gestionprojets', '{p} % du budget', { p: Math.round(expenses.total / expenses.budget * 100) }) }}
					</template>
				</span>
			</div>
			<div v-if="expenses.byCategory.length" class="gp-stack" role="img" :aria-label="t('gestionprojets', 'Répartition par catégorie')">
				<div v-for="c in expenses.byCategory"
					:key="c.id"
					class="gp-stack__seg"
					:style="{ flex: c.amount, background: c.color }"
					:title="c.name + ' : ' + formatMoney(c.amount, expenses.currency)" />
			</div>
			<ul class="gp-legend">
				<li v-for="c in expenses.byCategory" :key="c.id">
					<span class="gp-legend__dot" :style="{ background: c.color }" />
					{{ c.icon }} {{ c.name }} <strong>{{ formatMoney(c.amount, expenses.currency) }}</strong>
				</li>
			</ul>
			<ul class="gp-list gp-expenses__bills">
				<li v-for="b in expenses.bills.slice(0, 6)" :key="b.id">
					<a :href="b.url" target="_blank" class="gp-list__title" :title="b.what">
						{{ b.categoryIcon }} {{ b.what }}
						<span class="gp-muted">· {{ b.payer }}<template v-if="b.taskId && taskTitle(b.taskId)"> · {{ taskTitle(b.taskId) }}</template></span>
					</a>
					<span class="gp-expenses__amount">{{ formatMoney(b.amount, expenses.currency) }}</span>
				</li>
			</ul>
			<p v-if="!expenses.count" class="gp-muted">
				{{ t('gestionprojets', 'Aucune dépense pour le moment.') }}
			</p>
		</template>
		<ExpenseModal v-if="showAdd" @saved="load" @close="showAdd = false" />
	</section>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import CashMultipleIcon from 'vue-material-design-icons/CashMultiple.vue'
import CashPlusIcon from 'vue-material-design-icons/CashPlus.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import { store, getters } from '../../store/index.js'
import { api } from '../../services/api.js'
import { formatMoney } from '../../utils/dates.js'
import ExpenseModal from '../ExpenseModal.vue'

export default {
	name: 'ExpensesCard',
	components: { NcButton, NcLoadingIcon, CashMultipleIcon, CashPlusIcon, OpenInNewIcon, ExpenseModal },
	props: {
		project: { type: Object, required: true },
	},
	emits: ['changed'],
	data() {
		return { expenses: null, loading: true, showAdd: false }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
	},
	watch: {
		'project.cospendProjectId'() {
			this.load()
		},
	},
	mounted() {
		this.load()
	},
	methods: {
		formatMoney,
		async load() {
			this.loading = true
			try {
				const before = this.expenses?.total
				this.expenses = await api.getExpenses(this.project.id)
				if (before !== undefined && before !== this.expenses?.total) this.$emit('changed')
			} catch (e) {
				this.expenses = null
			} finally {
				this.loading = false
			}
		},
		taskTitle(id) {
			return store.tasks.find((t) => t.id === id)?.title
		},
	},
}
</script>

<style scoped lang="scss">
.gp-expenses {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__total {
		display: flex;
		align-items: baseline;
		gap: 8px;
		margin-bottom: 8px;

		strong {
			font-size: 22px;
		}
	}

	&__bills a {
		color: inherit;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__amount {
		font-variant-numeric: tabular-nums;
		white-space: nowrap;
	}
}

.gp-spacer {
	flex: 1;
}

.gp-center {
	display: flex;
	justify-content: center;
	padding: 20px;
}

.gp-stack {
	display: flex;
	height: 14px;
	border-radius: 7px;
	overflow: hidden;
	gap: 2px;
	margin-bottom: 12px;
	background: var(--color-background-darker);
}

.gp-legend {
	display: flex;
	flex-wrap: wrap;
	gap: 6px 16px;
	font-size: 13px;
	margin-bottom: 8px;

	&__dot {
		display: inline-block;
		width: 10px;
		height: 10px;
		border-radius: 50%;
		margin-right: 4px;
	}
}

.gp-list li {
	display: flex;
	justify-content: space-between;
	gap: 8px;
	padding: 6px 4px;
	border-bottom: 1px solid var(--color-border);

	&:hover {
		background: var(--color-background-hover);
	}
}
</style>
