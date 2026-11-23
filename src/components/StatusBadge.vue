<template>
	<span class="gp-badge" :class="{ 'gp-badge--outline': outline }" :style="{ '--gp-badge-color': info.color }">
		{{ info.label }}
	</span>
</template>

<script>
import { statusOf, projectStatusOf, priorityOf } from '../utils/constants.js'

export default {
	name: 'StatusBadge',
	props: {
		status: { type: [String, Number], required: true },
		kind: { type: String, default: 'task' },
		outline: { type: Boolean, default: false },
	},
	computed: {
		info() {
			if (this.kind === 'project') return projectStatusOf(this.status)
			if (this.kind === 'priority') return priorityOf(this.status)
			return statusOf(this.status)
		},
	},
}
</script>
