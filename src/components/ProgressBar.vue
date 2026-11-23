<template>
	<div class="gp-progress-wrap" :title="value + ' %'">
		<div class="gp-progress" role="progressbar" :aria-valuenow="value" aria-valuemin="0" aria-valuemax="100">
			<div class="gp-progress__bar" :style="{ width: Math.max(0, Math.min(100, value)) + '%', background: color || undefined }" />
		</div>
		<span v-if="showLabel" class="gp-progress-label">{{ value }} %</span>
	</div>
</template>

<script>
export default {
	name: 'ProgressBar',
	props: {
		value: { type: Number, default: 0 },
		color: { type: String, default: null },
		showLabel: { type: Boolean, default: true },
	},
}
</script>

<style scoped lang="scss">
.gp-progress-wrap {
	display: flex;
	align-items: center;
	gap: 6px;

	.gp-progress {
		flex: 1 1 auto;
	}
}

.gp-progress-label {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	min-width: 36px;
	text-align: right;
}
</style>
