<template>
	<div class="gp-comments">
		<form class="gp-comments__form" @submit.prevent="send">
			<NcAvatar :user="currentUser" :size="32" :show-user-status="false" />
			<div class="gp-comments__input">
				<textarea v-model="message"
					rows="3"
					:placeholder="t('gestionprojets', 'Écrire un commentaire… (@identifiant pour mentionner)')"
					@keydown.ctrl.enter="send"
					@keydown.meta.enter="send" />
				<NcButton type="primary" native-type="submit" :disabled="!message.trim() || sending">
					{{ t('gestionprojets', 'Envoyer') }}
				</NcButton>
			</div>
		</form>
		<div v-if="loading" class="gp-center">
			<NcLoadingIcon />
		</div>
		<p v-else-if="!comments.length" class="gp-muted">
			{{ t('gestionprojets', 'Aucun commentaire. Lancez la discussion !') }}
		</p>
		<ul>
			<li v-for="c in comments" :key="c.id" class="gp-comment">
				<NcAvatar v-if="!c.actorType || c.actorType === 'users'" :user="c.actorId" :size="32" :show-user-status="false" />
				<NcAvatar v-else :display-name="c.actorDisplayName" :is-no-user="true" :size="32" />
				<div class="gp-comment__body">
					<div class="gp-comment__head">
						<strong>{{ c.actorDisplayName }}</strong>
						<span class="gp-muted" :title="formatDateTime(c.creationDateTime)">{{ relativeTime(c.creationDateTime) }}</span>
						<span class="spacer" />
						<NcActions v-if="c.actorId === currentUser">
							<NcActionButton :close-after-click="true" @click="edit(c)">
								<template #icon>
									<PencilIcon :size="18" />
								</template>
								{{ t('gestionprojets', 'Modifier') }}
							</NcActionButton>
							<NcActionButton :close-after-click="true" @click="remove(c)">
								<template #icon>
									<DeleteIcon :size="18" />
								</template>
								{{ t('gestionprojets', 'Supprimer') }}
							</NcActionButton>
						</NcActions>
					</div>
					<template v-if="editing === c.id">
						<textarea v-model="editDraft" rows="3" />
						<div class="gp-comment__edit">
							<NcButton @click="editing = null">
								{{ t('gestionprojets', 'Annuler') }}
							</NcButton>
							<NcButton type="primary" @click="saveEdit(c)">
								{{ t('gestionprojets', 'Enregistrer') }}
							</NcButton>
						</div>
					</template>
					<NcRichText v-else :text="c.message" :use-markdown="true" :autolink="true" />
				</div>
			</li>
		</ul>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcAvatar, NcButton, NcLoadingIcon, NcRichText } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import { getCurrentUser } from '@nextcloud/auth'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { api, errorMessage } from '../services/api.js'
import { getters, actions } from '../store/index.js'
import { relativeTime, formatDateTime } from '../utils/dates.js'

export default {
	name: 'TaskComments',
	components: { NcActionButton, NcActions, NcAvatar, NcButton, NcLoadingIcon, NcRichText, PencilIcon, DeleteIcon },
	props: {
		taskId: { type: Number, required: true },
	},
	data() {
		return { comments: [], loading: true, message: '', sending: false, editing: null, editDraft: '', currentUser: getCurrentUser()?.uid }
	},
	watch: {
		taskId() {
			this.load()
		},
	},
	created() {
		this.load()
	},
	methods: {
		relativeTime,
		formatDateTime,
		async load() {
			this.loading = true
			try {
				this.comments = await api.listComments(this.taskId)
			} finally {
				this.loading = false
			}
		},
		async send() {
			if (!this.message.trim()) return
			this.sending = true
			try {
				const c = await api.addComment(this.taskId, this.message)
				this.comments.unshift(c)
				this.message = ''
				this.updateCount()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.sending = false
			}
		},
		edit(c) {
			this.editing = c.id
			this.editDraft = c.message
		},
		async saveEdit(c) {
			try {
				const updated = await api.updateComment(this.taskId, c.id, this.editDraft)
				Object.assign(c, updated)
				this.editing = null
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(c) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer ce commentaire ?'))) return
			await api.deleteComment(this.taskId, c.id)
			this.comments = this.comments.filter((x) => x.id !== c.id)
			this.updateCount()
		},
		updateCount() {
			const task = getters.taskById(this.taskId)
			if (task) task.commentCount = this.comments.length
			actions.touch()
		},
	},
}
</script>

<style scoped lang="scss">
.gp-comments {
	&__form {
		display: flex;
		gap: 8px;
		margin-bottom: 16px;
	}

	&__input {
		flex: 1;
		display: flex;
		flex-direction: column;
		gap: 6px;
		align-items: flex-end;

		textarea {
			width: 100%;
			margin: 0;
			resize: vertical;
		}
	}
}

.gp-comment {
	display: flex;
	gap: 8px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);

	&__body {
		flex: 1;
		min-width: 0;

		textarea {
			width: 100%;
		}
	}

	&__head {
		display: flex;
		align-items: center;
		gap: 8px;

		.spacer {
			flex: 1;
		}

		.gp-muted {
			font-size: 12px;
		}
	}

	&__edit {
		display: flex;
		justify-content: flex-end;
		gap: 6px;
	}
}

.gp-center {
	display: flex;
	justify-content: center;
}
</style>
