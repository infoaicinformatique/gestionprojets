<template>
	<section class="gp-card gp-news">
		<h3>
			<RssIcon :size="18" />
			{{ t('gestionprojets', 'Veille (News)') }}
			<span class="gp-spacer" />
			<NcButton v-if="canManage"
				type="tertiary"
				:aria-label="t('gestionprojets', 'Gérer les flux')"
				:title="t('gestionprojets', 'Gérer les flux')"
				@click="editing = !editing">
				<template #icon>
					<CogIcon :size="20" />
				</template>
			</NcButton>
			<NcButton v-if="folderId"
				type="tertiary"
				:href="newsUrl"
				target="_blank"
				:aria-label="t('gestionprojets', 'Ouvrir dans News')"
				:title="t('gestionprojets', 'Ouvrir dans News')">
				<template #icon>
					<OpenInNewIcon :size="20" />
				</template>
			</NcButton>
		</h3>

		<div v-if="editing" class="gp-news__edit">
			<ul>
				<li v-for="(f, i) in feeds" :key="f.url">
					<span :title="f.url">{{ f.title || f.url }}</span>
					<NcButton type="tertiary" :aria-label="t('gestionprojets', 'Retirer')" @click="removeFeed(i)">
						<template #icon>
							<CloseIcon :size="16" />
						</template>
					</NcButton>
				</li>
			</ul>
			<form class="gp-news__form" @submit.prevent="addFeed">
				<NcTextField :value.sync="newUrl" :label="t('gestionprojets', 'Adresse du flux RSS / Atom')" />
				<NcTextField :value.sync="newTitle" :label="t('gestionprojets', 'Nom (facultatif)')" />
				<NcButton type="primary" native-type="submit" :disabled="!newUrl.trim() || busy">
					{{ t('gestionprojets', 'Ajouter') }}
				</NcButton>
			</form>
		</div>

		<p v-if="!feeds.length" class="gp-muted">
			{{ canManage
				? t('gestionprojets', 'Ajoutez les flux à surveiller pour le projet : blog du client, actualités du secteur, publications techniques…')
				: t('gestionprojets', 'Aucun flux de veille pour ce projet.') }}
		</p>
		<template v-else-if="!folderId">
			<p class="gp-muted">
				{{ n('gestionprojets', '{n} flux de veille. Suivez-le dans votre application News pour lire les articles ici.', '{n} flux de veille. Suivez-les dans votre application News pour lire les articles ici.', feeds.length, { n: feeds.length }) }}
			</p>
			<NcButton type="primary" :disabled="busy || loading" @click="followFeeds">
				<template #icon>
					<RssIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Suivre la veille dans News') }}
			</NcButton>
		</template>
		<template v-else>
			<div v-if="loading" class="gp-center">
				<NcLoadingIcon :size="24" />
			</div>
			<p v-else-if="!items.length" class="gp-muted">
				{{ t('gestionprojets', 'Pas encore d\'article : News récupère les flux en tâche de fond.') }}
			</p>
			<ul class="gp-news__items">
				<li v-for="i in items" :key="i.id" :class="{ unread: i.unread }">
					<div class="gp-news__main">
						<a :href="i.url" target="_blank" rel="noopener noreferrer" @click="read(i)">{{ i.title }}</a>
						<div class="gp-muted">
							{{ i.feedTitle }} · {{ new Date(i.pubDate * 1000).toLocaleDateString('fr-FR') }}
						</div>
					</div>
					<NcButton v-if="canEdit"
						type="tertiary"
						:disabled="busy"
						:aria-label="t('gestionprojets', 'Créer une tâche')"
						:title="t('gestionprojets', 'Créer une tâche à partir de l\'article')"
						@click="toTask(i)">
						<template #icon>
							<CheckboxMarkedCirclePlusOutlineIcon :size="20" />
						</template>
					</NcButton>
				</li>
			</ul>
		</template>
	</section>
</template>

<script>
import { NcButton, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import CheckboxMarkedCirclePlusOutlineIcon from 'vue-material-design-icons/CheckboxMarkedCirclePlusOutline.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import RssIcon from 'vue-material-design-icons/Rss.vue'
import { store, getters, actions } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { formatDate } from '../../utils/dates.js'
import { findFolder, follow, latestItems, markRead, newsAppUrl } from '../../services/news.js'

export default {
	name: 'NewsCard',
	components: { NcButton, NcLoadingIcon, NcTextField, CheckboxMarkedCirclePlusOutlineIcon, CloseIcon, CogIcon, OpenInNewIcon, RssIcon },
	props: {
		project: { type: Object, required: true },
	},
	data() {
		return { folderId: null, items: [], loading: true, busy: false, editing: false, newUrl: '', newTitle: '' }
	},
	computed: {
		feeds() {
			return this.project.newsFeeds || []
		},
		canEdit() {
			return getters.canEdit()
		},
		canManage() {
			return getters.canManage()
		},
		newsUrl() {
			return newsAppUrl(this.folderId)
		},
	},
	mounted() {
		this.load()
	},
	methods: {
		formatDate,
		async load() {
			this.loading = true
			try {
				const folder = await findFolder(this.project)
				this.folderId = folder?.id || null
				if (this.folderId) {
					// Nouveaux flux ajoutés au projet depuis la dernière visite : abonnement automatique
					await follow(this.project)
					this.items = await latestItems(this.folderId)
				}
			} catch (e) {
				this.folderId = null
			} finally {
				this.loading = false
			}
		},
		async followFeeds() {
			this.busy = true
			try {
				const { added, failed } = await follow(this.project)
				if (failed.length) showWarning(this.t('gestionprojets', 'Flux illisibles : {list}', { list: failed.join(', ') }))
				showSuccess(this.n('gestionprojets', '{n} flux suivi dans News', '{n} flux suivis dans News', added, { n: added }))
				await this.load()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Abonnement impossible')))
			} finally {
				this.busy = false
			}
		},
		async saveFeeds(feeds) {
			this.busy = true
			try {
				store.project = await api.setNewsFeeds(this.project.id, feeds)
				return true
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Enregistrement des flux impossible')))
				return false
			} finally {
				this.busy = false
			}
		},
		async addFeed() {
			if (await this.saveFeeds([...this.feeds, { url: this.newUrl.trim(), title: this.newTitle.trim() }])) {
				this.newUrl = ''
				this.newTitle = ''
				if (this.folderId) await this.load()
			}
		},
		async removeFeed(i) {
			const feeds = this.feeds.slice()
			feeds.splice(i, 1)
			await this.saveFeeds(feeds)
		},
		read(i) {
			if (i.unread) {
				i.unread = false
				markRead(i.id)
			}
		},
		async toTask(i) {
			this.busy = true
			try {
				await actions.createTask({
					title: i.title.slice(0, 250),
					description: `Article de veille : [${i.title}](${i.url})` + (i.feedTitle ? ` — ${i.feedTitle}` : ''),
					type: 'task',
					status: 'todo',
				})
				showSuccess(this.t('gestionprojets', 'Tâche créée à partir de l\'article'))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création de la tâche impossible')))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-news {
	h3 {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	&__edit {
		margin-bottom: 12px;
		padding: 8px;
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);

		li {
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 6px;

			span {
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
			}
		}
	}

	&__form {
		display: grid;
		gap: 6px;

		> :last-child {
			justify-self: end;
		}
	}

	&__items li {
		display: flex;
		align-items: center;
		gap: 6px;
		padding: 6px 4px;
		border-bottom: 1px solid var(--color-border);

		&.unread a {
			font-weight: bold;
		}
	}

	&__main {
		flex: 1;
		min-width: 0;

		a {
			display: block;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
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
