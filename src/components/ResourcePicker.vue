<template>
	<NcSelect :value="value"
		:options="options"
		:multiple="true"
		:close-on-select="false"
		label="label"
		track-by="key"
		:input-label="label || undefined"
		:aria-label-combobox="label ? undefined : t('gestionprojets', 'Ressources affectées')"
		:placeholder="t('gestionprojets', 'Personnes ou ressources…')"
		:loading="loading"
		:filterable="true"
		@search="onSearch"
		@input="$emit('input', $event)">
		<template #option="option">
			<div class="gp-res-option">
				<NcAvatar v-if="option.userId" :user="option.userId" :size="24" :show-user-status="false" />
				<span v-else class="gp-res-option__icon" :style="{ background: option.color || '#777' }" />
				<span>{{ option.label }}</span>
				<span v-if="option.hint" class="gp-muted">{{ option.hint }}</span>
			</div>
		</template>
	</NcSelect>
</template>

<script>
import { NcAvatar, NcSelect } from '@nextcloud/vue'
import { api } from '../services/api.js'
import { store, actions } from '../store/index.js'

const TYPE_HINT = { material: 'Matériel', external: 'Externe' }

export default {
	name: 'ResourcePicker',
	components: { NcAvatar, NcSelect },
	props: {
		value: { type: Array, default: () => [] },
		label: { type: String, default: '' },
	},
	data() {
		return {
			loading: false,
			searchResults: [],
		}
	},
	computed: {
		options() {
			const map = new Map()
			// Ressources existantes
			for (const r of store.resources) {
				if (r.active === false) continue
				const key = r.userId ? 'u:' + r.userId : 'r:' + r.id
				map.set(key, { key, label: r.displayName, resourceId: r.id, userId: r.userId || null, color: r.color, hint: TYPE_HINT[r.type] || '' })
			}
			// Membres utilisateurs du projet
			for (const m of store.project?.members || []) {
				if (m.type !== 'user') continue
				const key = 'u:' + m.principal
				if (!map.has(key)) map.set(key, { key, label: m.displayName, resourceId: null, userId: m.principal })
			}
			// Résultats de recherche (annuaire Nextcloud / LDAP)
			for (const u of this.searchResults) {
				const key = 'u:' + u.id
				if (!map.has(key)) map.set(key, { key, label: u.displayName, resourceId: null, userId: u.id, hint: u.subline })
			}
			return [...map.values()]
		},
	},
	created() {
		if (!store.resources.length) {
			actions.loadResources().catch(() => {})
		}
	},
	methods: {
		onSearch(term) {
			clearTimeout(this.timer)
			if (!term || term.length < 2) {
				this.searchResults = []
				return
			}
			this.timer = setTimeout(async () => {
				this.loading = true
				try {
					this.searchResults = await api.searchPrincipals(term, false)
				} finally {
					this.loading = false
				}
			}, 300)
		},
	},
}
</script>

<style scoped lang="scss">
.gp-res-option {
	display: flex;
	align-items: center;
	gap: 8px;

	&__icon {
		width: 24px;
		height: 24px;
		border-radius: 6px;
		display: inline-block;
	}

	.gp-muted {
		font-size: 12px;
	}
}
</style>
