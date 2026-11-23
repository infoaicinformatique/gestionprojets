<template>
	<span v-if="items.length" class="gp-labels">
		<span v-for="l in items"
			:key="l.id"
			class="gp-label-chip"
			:style="{ background: l.color }"
			:title="l.name">{{ l.name }}</span>
	</span>
</template>

<script>
import { getters } from '../store/index.js'

export default {
	name: 'LabelChips',
	props: {
		ids: { type: Array, default: () => [] },
	},
	computed: {
		items() {
			return this.ids.map((id) => getters.labelById(id)).filter(Boolean)
		},
	},
}
</script>
