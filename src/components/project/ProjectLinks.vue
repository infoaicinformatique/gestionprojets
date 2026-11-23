<template>
	<div class="gp-links">
		<!-- Signets (Bookmarks) -->
		<section v-if="store.config.bookmarksEnabled" class="gp-card">
			<h3 class="gp-links__title">
				<BookmarkMultipleIcon :size="20" />
				{{ t('gestionprojets', 'Liens du projet (Bookmarks)') }}
				<span class="gp-spacer" />
				<NcButton v-if="canManage && project.bookmarksFolderId"
					type="tertiary"
					:disabled="busy"
					:aria-label="t('gestionprojets', 'Partager avec l\'équipe')"
					:title="t('gestionprojets', 'Partager avec l\'équipe')"
					@click="syncBookmarkShares">
					<template #icon>
						<AccountSyncIcon :size="20" />
					</template>
				</NcButton>
				<NcButton v-if="project.bookmarksUrl"
					type="tertiary"
					:href="project.bookmarksUrl"
					target="_blank"
					:aria-label="t('gestionprojets', 'Ouvrir dans Bookmarks')"
					:title="t('gestionprojets', 'Ouvrir dans Bookmarks')">
					<template #icon>
						<OpenInNewIcon :size="20" />
					</template>
				</NcButton>
			</h3>
			<template v-if="!project.bookmarksFolderId">
				<p class="gp-muted">
					{{ t('gestionprojets', 'Rassemblez les liens utiles du projet (maquettes, environnements, documentation externe…) dans un dossier de signets partagé avec l\'équipe.') }}
				</p>
				<NcButton v-if="canManage" type="primary" :disabled="busy" @click="createBookmarks">
					<template #icon>
						<BookmarkPlusIcon :size="20" />
					</template>
					{{ t('gestionprojets', 'Créer le dossier de signets') }}
				</NcButton>
			</template>
			<template v-else>
				<form v-if="canEdit" class="gp-links__form" @submit.prevent="addLink">
					<NcTextField :value.sync="linkForm.link"
						inputmode="url"
						:label="t('gestionprojets', 'Adresse (https://…)')" />
					<NcTextField :value.sync="linkForm.title" :label="t('gestionprojets', 'Titre (facultatif)')" />
					<NcButton type="primary" native-type="submit" :disabled="!linkForm.link.trim() || busy">
						{{ t('gestionprojets', 'Ajouter') }}
					</NcButton>
				</form>
				<div v-if="bookmarksLoading" class="gp-center">
					<NcLoadingIcon :size="24" />
				</div>
				<p v-else-if="bookmarksError" class="gp-muted">
					{{ bookmarksError }}
				</p>
				<p v-else-if="!bookmarks.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucun lien pour le moment.') }}
				</p>
				<ul class="gp-links__list">
					<li v-for="b in bookmarks" :key="b.id">
						<img :src="favicon(b.id)" alt="" class="gp-links__favicon" @error="(e) => e.target.style.visibility = 'hidden'">
						<div class="gp-links__main">
							<a :href="b.url" target="_blank" rel="noopener noreferrer">{{ b.title || b.url }}</a>
							<div class="gp-muted">
								{{ hostname(b.url) }}<template v-if="b.description">
									· {{ b.description }}
								</template>
							</div>
						</div>
						<NcButton v-if="canEdit"
							type="tertiary"
							:aria-label="t('gestionprojets', 'Retirer')"
							:title="t('gestionprojets', 'Retirer')"
							@click="removeLink(b)">
							<template #icon>
								<DeleteIcon :size="18" />
							</template>
						</NcButton>
					</li>
				</ul>
			</template>
		</section>

		<!-- Accès (Passwords) -->
		<section v-if="store.config.passwordsEnabled" class="gp-card">
			<h3 class="gp-links__title">
				<KeyChainIcon :size="20" />
				{{ t('gestionprojets', 'Accès du projet (Passwords)') }}
			</h3>
			<p class="gp-muted">
				{{ t('gestionprojets', 'Identifiants des outils et environnements du projet, rangés dans Passwords et partagés en lecture avec l\'équipe. Les mots de passe ne transitent jamais par Gestion de projets.') }}
			</p>
			<p v-if="!secure" class="gp-warning">
				{{ t('gestionprojets', 'Passwords n\'est utilisable qu\'en HTTPS.') }}
			</p>
			<template v-else>
				<NcButton v-if="canEdit && !showCredForm" @click="openCredForm">
					<template #icon>
						<KeyPlusIcon :size="20" />
					</template>
					{{ t('gestionprojets', 'Ajouter un accès') }}
				</NcButton>
				<form v-if="showCredForm" class="gp-links__cred-form" @submit.prevent="addCredential">
					<NcTextField :value.sync="cred.label" :label="t('gestionprojets', 'Libellé (ex. : Back-office recette)')" :required="true" />
					<NcTextField :value.sync="cred.link" inputmode="url" :label="t('gestionprojets', 'Adresse')" />
					<NcTextField :value.sync="cred.username" :label="t('gestionprojets', 'Identifiant')" autocomplete="off" />
					<div class="gp-links__pwd">
						<NcPasswordField :value.sync="cred.password"
							:label="t('gestionprojets', 'Mot de passe')"
							autocomplete="new-password"
							:required="true" />
						<NcButton :title="t('gestionprojets', 'Générer')" :aria-label="t('gestionprojets', 'Générer un mot de passe')" @click="generate">
							<template #icon>
								<DiceIcon :size="20" />
							</template>
						</NcButton>
					</div>
					<p class="gp-muted">
						{{ n('gestionprojets', 'Il sera partagé en lecture avec {n} personne de l\'équipe.', 'Il sera partagé en lecture avec {n} personnes de l\'équipe.', recipients.length, { n: recipients.length }) }}
					</p>
					<div class="gp-modal__actions">
						<NcButton @click="showCredForm = false">
							{{ t('gestionprojets', 'Annuler') }}
						</NcButton>
						<NcButton type="primary" native-type="submit" :disabled="!cred.label.trim() || !cred.password || busy">
							{{ t('gestionprojets', 'Enregistrer dans Passwords et partager') }}
						</NcButton>
					</div>
				</form>
				<p v-if="!credentials.length && !showCredForm" class="gp-muted">
					{{ t('gestionprojets', 'Aucun accès enregistré.') }}
				</p>
				<ul class="gp-links__list">
					<li v-for="c in credentials" :key="c.id">
						<KeyIcon :size="20" class="gp-links__key" />
						<div class="gp-links__main">
							<strong>{{ c.label }}</strong>
							<div class="gp-muted">
								<a v-if="c.url" :href="c.url" target="_blank" rel="noopener noreferrer">{{ hostname(c.url) }}</a>
								<template v-if="c.url">
									·
								</template>
								{{ t('gestionprojets', 'par {name}', { name: c.ownerDisplayName }) }}
								<template v-if="!c.isOwner && !c.myShareId">
									· {{ t('gestionprojets', 'pas encore partagé avec vous') }}
								</template>
							</div>
						</div>
<div class="gp-links__actions">
							<NcButton v-if="c.isOwner || c.myShareId" type="secondary" :disabled="busy" @click="copy(c, 'username')">
								<template #icon>
									<AccountIcon :size="18" />
								</template>
								{{ t('gestionprojets', 'Identifiant') }}
							</NcButton>
							<NcButton v-if="c.isOwner || c.myShareId" type="primary" :disabled="busy" @click="copy(c, 'password')">
								<template #icon>
									<ContentCopyIcon :size="18" />
								</template>
								{{ t('gestionprojets', 'Mot de passe') }}
							</NcButton>
							<NcActions>
								<NcActionLink :href="searchUrl(c)" target="_blank">
									<template #icon>
										<OpenInNewIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Ouvrir dans Passwords') }}
								</NcActionLink>
								<NcActionButton v-if="c.isOwner" :close-after-click="true" @click="shareNew(c)">
									<template #icon>
										<AccountSyncIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Partager avec les nouveaux membres') }}
								</NcActionButton>
								<NcActionButton v-if="c.canDelete" :close-after-click="true" @click="removeCredential(c)">
									<template #icon>
										<DeleteIcon :size="20" />
									</template>
									{{ t('gestionprojets', 'Retirer du projet') }}
								</NcActionButton>
							</NcActions>
						</div>
					</li>
				</ul>
			</template>
		</section>
	</div>
</template>

<script>
import { NcActionButton, NcActionLink, NcActions, NcButton, NcLoadingIcon, NcPasswordField, NcTextField } from '@nextcloud/vue'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import AccountIcon from 'vue-material-design-icons/Account.vue'
import AccountSyncIcon from 'vue-material-design-icons/AccountSync.vue'
import BookmarkMultipleIcon from 'vue-material-design-icons/BookmarkMultiple.vue'
import BookmarkPlusIcon from 'vue-material-design-icons/BookmarkPlus.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import DiceIcon from 'vue-material-design-icons/DiceMultiple.vue'
import KeyIcon from 'vue-material-design-icons/Key.vue'
import KeyChainIcon from 'vue-material-design-icons/KeyChain.vue'
import KeyPlusIcon from 'vue-material-design-icons/KeyPlus.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import { store, getters, actions } from '../../store/index.js'
import { api, errorMessage } from '../../services/api.js'
import { createFolder, shareWithTeam, listBookmarks, addBookmark, removeBookmark, faviconUrl } from '../../services/bookmarks.js'
import { createPassword, shareWith, generatePassword, myPasswordId, showPassword, passwordsSearchUrl, isSecureContext } from '../../services/passwords.js'

const emptyCred = () => ({ label: '', link: '', username: '', password: '' })

export default {
	name: 'ProjectLinks',
	components: {
		NcActionButton, NcActionLink, NcActions, NcButton, NcLoadingIcon, NcPasswordField, NcTextField,
		AccountIcon, AccountSyncIcon, BookmarkMultipleIcon, BookmarkPlusIcon, ContentCopyIcon, DeleteIcon, DiceIcon,
		KeyIcon, KeyChainIcon, KeyPlusIcon, OpenInNewIcon,
	},
	data() {
		return {
			store,
			busy: false,
			bookmarks: [],
			bookmarksLoading: false,
			bookmarksError: null,
			linkForm: { link: '', title: '' },
			credentials: [],
			team: [],
			showCredForm: false,
			cred: emptyCred(),
			secure: isSecureContext(),
		}
	},
	computed: {
		project() {
			return store.project
		},
		canEdit() {
			return getters.canEdit()
		},
		canManage() {
			return getters.canManage()
		},
		recipients() {
			const me = getCurrentUser()?.uid
			return this.team.filter((u) => u.userId !== me)
		},
	},
	watch: {
		'project.bookmarksFolderId'() {
			this.loadBookmarks()
		},
	},
	mounted() {
		this.loadBookmarks()
		this.loadCredentials()
	},
	methods: {
		hostname(link) {
			try {
				return new URL(link).hostname
			} catch (e) {
				return link
			}
		},
		favicon: faviconUrl,
		searchUrl(c) {
			return passwordsSearchUrl(c.label)
		},

		// --- Signets ---
		async loadBookmarks() {
			if (!store.config.bookmarksEnabled || !this.project.bookmarksFolderId) return
			this.bookmarksLoading = true
			this.bookmarksError = null
			try {
				this.bookmarks = await listBookmarks(this.project.bookmarksFolderId)
			} catch (e) {
				this.bookmarks = []
				this.bookmarksError = this.t('gestionprojets', 'Dossier de signets inaccessible : demandez à un gestionnaire de le partager avec vous.')
			} finally {
				this.bookmarksLoading = false
			}
		},
		async createBookmarks() {
			this.busy = true
			try {
				const id = await createFolder(this.project)
				const shared = await shareWithTeam(id, this.project.members)
				store.project = await api.setBookmarks(this.project.id, id)
				showSuccess(this.n('gestionprojets', 'Dossier de signets créé et partagé ({n} partage)', 'Dossier de signets créé et partagé ({n} partages)', shared, { n: shared }))
				actions.touch()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Création du dossier de signets impossible')))
			} finally {
				this.busy = false
			}
		},
		async syncBookmarkShares() {
			this.busy = true
			try {
				const added = await shareWithTeam(this.project.bookmarksFolderId, this.project.members)
				showSuccess(added
					? this.n('gestionprojets', '{n} partage ajouté', '{n} partages ajoutés', added, { n: added })
					: this.t('gestionprojets', 'Le dossier est déjà partagé avec toute l\'équipe'))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Partage du dossier impossible')))
			} finally {
				this.busy = false
			}
		},
		async addLink() {
			this.busy = true
			let link = this.linkForm.link.trim()
			if (!/^[a-z]+:\/\//i.test(link)) link = 'https://' + link
			try {
				await addBookmark(this.project.bookmarksFolderId, { link, title: this.linkForm.title.trim() })
				this.linkForm = { link: '', title: '' }
				await this.loadBookmarks()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Ajout du lien impossible')))
			} finally {
				this.busy = false
			}
		},
		async removeLink(b) {
			if (!window.confirm(this.t('gestionprojets', 'Retirer « {t} » des liens du projet ?', { t: b.title || b.url }))) return
			try {
				await removeBookmark(this.project.bookmarksFolderId, b.id)
				this.bookmarks = this.bookmarks.filter((x) => x.id !== b.id)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Suppression impossible')))
			}
		},

		// --- Accès ---
		async loadCredentials() {
			if (!store.config.passwordsEnabled) return
			this.credentials = await api.listCredentials(this.project.id)
		},
		async openCredForm() {
			this.cred = emptyCred()
			this.showCredForm = true
			this.team = await api.getTeam(this.project.id)
		},
		async generate() {
			try {
				this.cred.password = await generatePassword()
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Génération impossible')))
			}
		},
		async addCredential() {
			this.busy = true
			try {
				let link = this.cred.link.trim()
				if (link && !/^[a-z]+:\/\//i.test(link)) link = 'https://' + link
				const passwordId = await createPassword({ ...this.cred, link })
				const { shares, failed } = await shareWith(passwordId, this.recipients.map((u) => u.userId))
				const created = await api.createCredential(this.project.id, { passwordId, label: this.cred.label.trim(), url: link, shares })
				this.credentials = [...this.credentials, created].sort((a, b) => a.label.localeCompare(b.label))
				this.showCredForm = false
				this.cred = emptyCred()
				this.reportShares(Object.keys(shares).length, failed)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Enregistrement dans Passwords impossible')))
			} finally {
				this.busy = false
			}
		},
		reportShares(ok, failed) {
			if (failed.length) {
				const names = failed.map((uid) => this.team.find((u) => u.userId === uid)?.displayName || uid).join(', ')
				showWarning(this.t('gestionprojets', 'Partage impossible avec : {names} (Passwords non activé pour ces personnes ?)', { names }))
			} else {
				showSuccess(this.n('gestionprojets', 'Accès enregistré dans Passwords et partagé avec {n} personne', 'Accès enregistré dans Passwords et partagé avec {n} personnes', ok, { n: ok }))
			}
		},
		async shareNew(c) {
			this.busy = true
			try {
				this.team = await api.getTeam(this.project.id)
				const missing = this.recipients.map((u) => u.userId).filter((uid) => !c.shares[uid])
				if (!missing.length) {
					showSuccess(this.t('gestionprojets', 'Déjà partagé avec toute l\'équipe'))
					return
				}
				const { shares, failed } = await shareWith(c.passwordId, missing)
				const updated = await api.addCredentialShares(c.id, shares)
				this.credentials = this.credentials.map((x) => (x.id === c.id ? updated : x))
				this.reportShares(Object.keys(shares).length, failed)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Partage impossible')))
			} finally {
				this.busy = false
			}
		},
		async copy(c, field) {
			this.busy = true
			try {
				const id = await myPasswordId(c)
				if (!id) {
					showWarning(this.t('gestionprojets', 'Le partage n\'est pas encore arrivé dans votre coffre Passwords : réessayez dans quelques minutes.'))
					return
				}
				const p = await showPassword(id)
				await navigator.clipboard.writeText(p[field] || '')
				showSuccess(field === 'password'
					? this.t('gestionprojets', 'Mot de passe copié')
					: this.t('gestionprojets', 'Identifiant copié'))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Lecture dans Passwords impossible')))
			} finally {
				this.busy = false
			}
		},
		async removeCredential(c) {
			if (!window.confirm(this.t('gestionprojets', 'Retirer l\'accès « {l} » du projet ? Le mot de passe reste dans Passwords.', { l: c.label }))) return
			try {
				await api.deleteCredential(c.id)
				this.credentials = this.credentials.filter((x) => x.id !== c.id)
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Suppression impossible')))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-links {
	display: grid;
	gap: 16px;
	grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));
	align-items: start;

	&__title {
		display: flex;
		align-items: center;
		gap: 6px;
		flex-wrap: wrap;
	}

	&__form {
		display: grid;
		grid-template-columns: 2fr 1.5fr auto;
		gap: 8px;
		align-items: end;
		margin-bottom: 12px;
	}

	&__cred-form {
		display: flex;
		flex-direction: column;
		gap: 8px;
		margin: 8px 0 16px;
		padding: 12px;
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__pwd {
		display: flex;
		gap: 8px;
		align-items: end;

		> :first-child {
			flex: 1;
		}
	}

	&__list li {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px;
		padding: 8px 4px;
		border-bottom: 1px solid var(--color-border);
	}

	&__main {
		flex: 1;
		min-width: 180px;

		> a, > strong {
			display: block;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}

		.gp-muted a {
			color: inherit;
			text-decoration: underline;
		}
	}

	&__actions {
		display: flex;
		gap: 4px;
		margin-left: auto;
	}

	&__favicon {
		width: 20px;
		height: 20px;
		flex-shrink: 0;
	}

	&__key {
		color: var(--color-warning-text);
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

.gp-warning {
	color: var(--color-warning-text);
}
</style>
