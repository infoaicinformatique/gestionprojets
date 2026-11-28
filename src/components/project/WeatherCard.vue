<template>
	<section class="gp-card gp-weather">
		<h3>{{ t('gestionprojets', 'Météo de la semaine') }}</h3>
		<div v-if="data">
			<div class="gp-weather__choices">
				<button v-for="w in weathers"
					:key="w.id"
					class="gp-weather__btn"
					:class="{ selected: choice === w.id }"
					:style="{ '--wc': w.color }"
					:disabled="!data.canEdit"
					:title="w.label"
					@click="choice = w.id; dirty = true">
					<span class="gp-weather__icon">{{ w.icon }}</span>
					<span class="gp-small">{{ w.label }}</span>
				</button>
			</div>
			<textarea v-if="data.canEdit"
				v-model="comment"
				rows="2"
				:placeholder="t('gestionprojets', 'En une phrase : ce qui va, ce qui bloque, ce qu\'il faut décider…')"
				@input="dirty = true" />
			<p v-else-if="data.current && data.current.comment" class="gp-weather__comment">
				« {{ data.current.comment }} »
			</p>
			<div class="gp-weather__foot">
				<span v-if="data.current" class="gp-muted gp-small">
					{{ t('gestionprojets', 'Donnée par {name}', { name: data.current.by }) }}
				</span>
				<span v-else class="gp-muted gp-small">{{ t('gestionprojets', 'Pas encore de météo cette semaine.') }}</span>
				<NcButton v-if="data.canEdit" type="primary" :disabled="!choice || !dirty || saving" @click="save">
					{{ t('gestionprojets', 'Enregistrer') }}
				</NcButton>
			</div>
			<div v-if="data.history.length > 1" class="gp-weather__history" :title="t('gestionprojets', 'Semaines précédentes')">
				<span v-for="h in [...data.history].reverse()" :key="h.week" :title="h.week + (h.comment ? ' — ' + h.comment : '')">
					{{ icon(h.weather) }}
				</span>
			</div>
		</div>
	</section>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../../services/api.js'
import { WEATHERS, weatherOf } from '../../utils/weather.js'

export default {
	name: 'WeatherCard',
	components: { NcButton },
	props: {
		projectId: { type: Number, required: true },
	},
	data() {
		return { data: null, choice: null, comment: '', dirty: false, saving: false, weathers: WEATHERS }
	},
	created() {
		this.load()
	},
	methods: {
		icon(id) {
			return weatherOf(id)?.icon || '❔'
		},
		apply(d) {
			this.data = d
			this.choice = d.current?.weather || null
			this.comment = d.current?.comment || ''
			this.dirty = false
		},
		async load() {
			try {
				this.apply(await api.projectWeather(this.projectId))
			} catch (e) {
				// carte facultative
			}
		},
		async save() {
			this.saving = true
			try {
				this.apply(await api.setWeather(this.projectId, this.choice, this.comment))
				showSuccess(this.t('gestionprojets', 'Météo enregistrée'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-weather {
	&__choices {
		display: grid;
		grid-template-columns: repeat(4, 1fr);
		gap: 6px;
		margin-bottom: 8px;
	}

	&__btn {
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: 2px;
		padding: 6px 2px;
		height: auto;
		min-height: 0;
		border: 2px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background: var(--color-main-background);
		cursor: pointer;
		font-weight: normal;

		&.selected {
			border-color: var(--wc);
			background: color-mix(in srgb, var(--wc) 12%, transparent);
		}

		&:disabled {
			cursor: default;
			opacity: .85;
		}
	}

	&__icon {
		font-size: 26px;
		line-height: 1.1;
	}

	textarea {
		width: 100%;
		margin: 0 0 6px;
	}

	&__comment {
		font-style: italic;
	}

	&__foot {
		display: flex;
		justify-content: space-between;
		align-items: center;
		gap: 8px;
	}

	&__history {
		margin-top: 8px;
		font-size: 18px;
		letter-spacing: 4px;
	}
}
</style>
