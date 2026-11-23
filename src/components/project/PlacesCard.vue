<template>
	<section class="gp-card gp-places">
		<h3>
			<MapMarkerMultipleIcon :size="18" />
			{{ t('gestionprojets', 'Lieux du projet (Maps)') }}
			<span class="gp-spacer" />
			<NcButton type="tertiary"
				:href="project.mapUrl"
				target="_blank"
				:aria-label="t('gestionprojets', 'Ouvrir la carte dans Maps')"
				:title="t('gestionprojets', 'Ouvrir la carte dans Maps')">
				<template #icon>
					<OpenInNewIcon :size="20" />
				</template>
			</NcButton>
		</h3>
		<form v-if="canEdit" class="gp-places__form" @submit.prevent="add">
			<NcTextField :value.sync="form.name" :label="t('gestionprojets', 'Nom du lieu')" />
			<NcTextField :value.sync="form.where" :label="t('gestionprojets', 'Adresse ou « latitude, longitude »')" />
			<NcButton type="primary" native-type="submit" :disabled="!form.name.trim() || !form.where.trim() || busy">
				{{ t('gestionprojets', 'Ajouter') }}
			</NcButton>
		</form>
		<div v-if="places === null" class="gp-center">
			<NcLoadingIcon :size="24" />
		</div>
		<p v-else-if="!places.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucun lieu : ajoutez les sites, bureaux ou lieux de rendez-vous du projet.') }}
		</p>
		<ul class="gp-places__list">
			<li v-for="p in places" :key="p.id">
				<MapMarkerIcon :size="20" class="gp-places__pin" />
				<div class="gp-places__main">
					<a :href="p.url" target="_blank">{{ p.name || t('gestionprojets', 'Lieu sans nom') }}</a>
					<div class="gp-muted">
						<template v-if="p.comment">
							{{ p.comment }} ·
						</template>
						{{ p.lat.toFixed(5) }}, {{ p.lng.toFixed(5) }}
					</div>
				</div>
				<NcButton v-if="canEdit"
					type="tertiary"
					:aria-label="t('gestionprojets', 'Supprimer')"
					:title="t('gestionprojets', 'Supprimer')"
					@click="remove(p)">
					<template #icon>
						<DeleteIcon :size="18" />
					</template>
				</NcButton>
			</li>
		</ul>
	</section>
</template>

<script>
import { NcButton, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarker.vue'
import MapMarkerMultipleIcon from 'vue-material-design-icons/MapMarkerMultiple.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import { getters } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { addPlace, deletePlace, locate } from '../../services/maps.js'

export default {
	name: 'PlacesCard',
	components: { NcButton, NcLoadingIcon, NcTextField, DeleteIcon, MapMarkerIcon, MapMarkerMultipleIcon, OpenInNewIcon },
	props: {
		project: { type: Object, required: true },
	},
	data() {
		return { places: null, busy: false, form: { name: '', where: '' } }
	},
	computed: {
		canEdit() {
			return getters.canEdit()
		},
	},
	mounted() {
		this.load()
	},
	methods: {
		async load() {
			try {
				this.places = (await api.getPlaces(this.project.id)) || []
			} catch (e) {
				this.places = []
			}
		},
		async add() {
			this.busy = true
			try {
				let spot
				try {
					spot = await locate(this.form.where)
				} catch (e) {
					showError(this.t('gestionprojets', 'Recherche d\'adresse indisponible : saisissez les coordonnées (latitude, longitude).'))
					return
				}
				if (!spot) {
					showError(this.t('gestionprojets', 'Adresse introuvable'))
					return
				}
				await addPlace(this.project.mapFolderId, {
					name: this.form.name.trim(),
					lat: spot.lat,
					lng: spot.lng,
					// Adresse trouvée (ou saisie) en commentaire ; rien si l'on a donné des coordonnées
					comment: spot.label || (spot.fromCoordinates ? '' : this.form.where.trim()),
				})
				this.form = { name: '', where: '' }
				showSuccess(this.t('gestionprojets', 'Lieu ajouté à la carte du projet'))
				await this.load()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Ajout du lieu impossible')))
			} finally {
				this.busy = false
			}
		},
		async remove(p) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer le lieu « {n} » de la carte ?', { n: p.name }))) return
			try {
				await deletePlace(this.project.mapFolderId, p.id)
				await this.load()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Suppression impossible')))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-places {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__form {
		display: grid;
		grid-template-columns: 1fr;
		gap: 6px;
		margin-bottom: 8px;

		> :last-child {
			justify-self: end;
		}
	}

	&__list li {
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 6px 4px;
		border-bottom: 1px solid var(--color-border);
	}

	&__main {
		flex: 1;
		min-width: 0;

		a {
			font-weight: bold;
		}

		.gp-muted {
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	}

	&__pin {
		color: #e9322d;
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
</style>
