<template>
	<NcSelect v-model="selected"
		:options="results"
		label="displayName"
		track-by="key"
		:input-label="label"
		:placeholder="t('gestionprojets', 'Rechercher un utilisateur ou un groupe…')"
		:loading="loading"
		:filterable="false"
		:user-select="false"
		@search="onSearch"
		@input="$emit('select', $event)">
		<template #option="option">
			<div class="gp-principal">
				<NcAvatar v-if="option.type === 'user'" :user="option.id" :size="28" :show-user-status="false" />
				<span v-else class="gp-principal__group"><AccountMultipleIcon :size="18" /></span>
				<div class="gp-principal__text">
					<strong>{{ option.displayName }}</strong>
					<span class="gp-muted">{{ option.type === 'group' ? t('gestionprojets', 'Groupe') : option.subline }}</span>
				</div>
			</div>
		</template>
		<template #no-options>
			{{ t('gestionprojets', 'Saisissez au moins 2 caractères') }}
		</template>
	</NcSelect>
</template>

<script>
import { NcAvatar, NcSelect } from '@nextcloud/vue'
import AccountMultipleIcon from 'vue-material-design-icons/AccountMultiple.vue'
import { api } from '../services/api.js'

export default {
	name: 'PrincipalPicker',
	components: { NcAvatar, NcSelect, AccountMultipleIcon },
	props: {
		label: { type: String, default: '' },
		groups: { type: Boolean, default: true },
		exclude: { type: Array, default: () => [] },
	},
	data() {
		return { selected: null, results: [], loading: false }
	},
	methods: {
		onSearch(term) {
			clearTimeout(this.timer)
			if (!term || term.trim().length < 2) {
				this.results = []
				return
			}
			this.timer = setTimeout(async () => {
				this.loading = true
				try {
					const list = await api.searchPrincipals(term.trim(), this.groups)
					this.results = list
						.map((p) => ({ ...p, key: p.type + ':' + p.id }))
						.filter((p) => !this.exclude.includes(p.key))
				} finally {
					this.loading = false
				}
			}, 300)
		},
		reset() {
			this.selected = null
			this.results = []
		},
	},
}
</script>

<style scoped lang="scss">
.gp-principal {
	display: flex;
	align-items: center;
	gap: 8px;

	&__group {
		width: 28px;
		height: 28px;
		border-radius: 50%;
		background: var(--color-background-darker);
		display: inline-flex;
		align-items: center;
		justify-content: center;
	}

	&__text {
		display: flex;
		flex-direction: column;
		line-height: 1.2;

		.gp-muted {
			font-size: 12px;
		}
	}
}
</style>
