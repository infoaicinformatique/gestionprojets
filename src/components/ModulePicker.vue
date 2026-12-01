<template>
	<div class="gp-modules">
		<div class="gp-modules__presets">
			<NcButton type="tertiary" @click="$emit('input', [])">
				{{ t('gestionprojets', 'Tout afficher') }}
			</NcButton>
			<NcButton type="tertiary" @click="$emit('input', essential())">
				{{ t('gestionprojets', 'Essentiel') }}
			</NcButton>
			<span class="gp-muted gp-small">{{ t('gestionprojets', 'Synthèse et Tâches restent toujours affichées.') }}</span>
		</div>
		<div class="gp-modules__grid">
			<label v-for="m in modules" :key="m.id" class="gp-modules__item" :class="{ off: value.includes(m.id) }">
				<input type="checkbox"
					:checked="!value.includes(m.id)"
					@change="toggle(m.id, $event.target.checked)">
				<span>
					<strong>{{ m.label }}</strong>
					<span class="gp-muted gp-small">{{ m.hint }}</span>
				</span>
			</label>
		</div>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { MODULES, essentialHidden } from '../utils/modules.js'

/**
 * Choix des modules affichés dans la barre de menu du projet (v-model : modules masqués).
 */
export default {
	name: 'ModulePicker',
	components: { NcButton },
	props: {
		value: { type: Array, default: () => [] },
	},
	data() {
		return { modules: MODULES }
	},
	methods: {
		essential: essentialHidden,
		toggle(id, shown) {
			const hidden = this.value.filter((x) => x !== id)
			if (!shown) hidden.push(id)
			this.$emit('input', hidden)
		},
	},
}
</script>

<style scoped>
.gp-modules__presets {
	display: flex;
	align-items: center;
	gap: 6px;
	flex-wrap: wrap;
	margin-bottom: 6px;
}

.gp-modules__grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
	gap: 6px;
}

.gp-modules__item {
	display: flex;
	align-items: flex-start;
	gap: 8px;
	padding: 6px 8px;
	border-radius: 8px;
	border: 1px solid var(--color-border);
	cursor: pointer;
}

.gp-modules__item > span {
	display: flex;
	flex-direction: column;
}

.gp-modules__item.off {
	opacity: .55;
}

.gp-modules__item input {
	margin-top: 3px;
}
</style>
