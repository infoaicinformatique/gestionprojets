<template>
	<div class="gp-assignees">
		<template v-for="a in visible">
			<NcAvatar v-if="a.resource && a.resource.type === 'user' && a.resource.userId"
				:key="a.id"
				:user="a.resource.userId"
				:display-name="a.resource.displayName"
				:size="size"
				:show-user-status="false"
				:title="a.resource.displayName + (a.allocation !== 100 ? ' (' + a.allocation + ' %)' : '')" />
			<span v-else-if="a.resource"
				:key="a.id"
				class="gp-assignees__res"
				:style="{ width: size + 'px', height: size + 'px', background: a.resource.color || '#777', fontSize: Math.round(size / 2.3) + 'px' }"
				:title="a.resource.displayName">
				{{ initials(a.resource.displayName) }}
			</span>
		</template>
		<span v-if="hidden > 0" class="gp-assignees__more" :style="{ height: size + 'px', minWidth: size + 'px' }">+{{ hidden }}</span>
	</div>
</template>

<script>
import { NcAvatar } from '@nextcloud/vue'

export default {
	name: 'AssigneeAvatars',
	components: { NcAvatar },
	props: {
		assignees: { type: Array, default: () => [] },
		size: { type: Number, default: 24 },
		max: { type: Number, default: 3 },
	},
	computed: {
		visible() {
			return this.assignees.slice(0, this.max)
		},
		hidden() {
			return Math.max(0, this.assignees.length - this.max)
		},
	},
	methods: {
		initials(name) {
			return (name || '?').split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase()
		},
	},
}
</script>

<style scoped lang="scss">
.gp-assignees {
	display: inline-flex;
	align-items: center;

	> * + * {
		margin-left: -6px;
	}

	&__res, &__more {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		border-radius: 50%;
		color: #fff;
		font-weight: bold;
		border: 1px solid var(--color-main-background);
	}

	&__more {
		background: var(--color-background-darker);
		color: var(--color-main-text);
		font-size: 11px;
		padding: 0 4px;
		border-radius: 12px;
	}
}
</style>
