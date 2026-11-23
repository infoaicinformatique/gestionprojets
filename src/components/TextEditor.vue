<template>
	<div class="gp-text-editor">
		<div v-show="ready" ref="host" class="gp-text-editor__host" />
		<textarea v-if="!ready && fallback"
			:value="value"
			rows="8"
			class="gp-text-editor__fallback"
			@input="$emit('input', $event.target.value)" />
		<div v-if="!ready && !fallback" class="gp-text-editor__loading">
			<NcLoadingIcon />
		</div>
	</div>
</template>

<script>
import { NcLoadingIcon } from '@nextcloud/vue'

/**
 * Éditeur Markdown riche de l'application Text (window.OCA.Text.createEditor), avec repli sur une zone de
 * texte simple si Text n'est pas disponible. Utilisation : <TextEditor v-model="markdown" />
 */
export default {
	name: 'TextEditor',
	components: { NcLoadingIcon },
	props: {
		value: { type: String, default: '' },
		readOnly: { type: Boolean, default: false },
	},
	data() {
		return { ready: false, fallback: false }
	},
	async mounted() {
		const api = window.OCA?.Text
		if (!api?.createEditor) {
			this.fallback = true
			return
		}
		try {
			this.editor = await api.createEditor({
				el: this.$refs.host,
				content: this.value || '',
				readOnly: this.readOnly,
				autofocus: true,
				onUpdate: ({ markdown }) => {
					this.current = markdown
					this.$emit('input', markdown)
				},
			})
			this.current = this.value
			this.ready = true
		} catch (e) {
			console.error('Éditeur Text indisponible', e)
			this.fallback = true
		}
	},
	beforeDestroy() {
		try {
			this.editor?.destroy()
		} catch (e) {}
	},
}
</script>

<style scoped lang="scss">
.gp-text-editor {
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
	min-height: 160px;
	overflow: hidden;

	&__host {
		max-height: 60vh;
		overflow: auto;
	}

	&__fallback {
		width: 100%;
		min-height: 160px;
		border: none;
		margin: 0;
	}

	&__loading {
		display: flex;
		justify-content: center;
		padding: 24px;
	}
}
</style>
