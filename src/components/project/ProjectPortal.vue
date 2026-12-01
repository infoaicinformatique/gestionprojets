<template>
	<div class="gp-portal">
		<div v-if="!info" class="gp-loading">
			<NcLoadingIcon :size="28" />
		</div>
		<template v-else>
			<section v-if="info.canEdit" class="gp-card">
				<div class="gp-portal__head">
					<h3>{{ t('gestionprojets', 'Liens d\'accès du client') }}</h3>
					<NcButton type="primary" @click="edit(null)">
						{{ t('gestionprojets', 'Nouveau lien') }}
					</NcButton>
				</div>
				<p class="gp-muted gp-small">
					{{ t('gestionprojets', 'Le client ouvre son espace par un lien secret, sans compte : avancement, jalons, rapports signés, livrables à valider, dépôt de documents et messages, selon les options de chaque lien.') }}
				</p>
				<p v-if="!info.links.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucun lien pour l\'instant.') }}
				</p>
				<div v-for="l in info.links" :key="l.id" class="gp-portal__link" :class="{ 'is-off': l.revoked }">
					<div class="gp-portal__link-main">
						<strong>{{ l.label }}</strong>
						<span v-if="l.email" class="gp-muted"> — {{ l.email }}</span>
						<span v-if="l.revoked" class="gp-overdue"> ({{ t('gestionprojets', 'révoqué') }})</span>
						<div class="gp-portal__url">
							<input :value="l.url" readonly @focus="$event.target.select()">
							<NcButton @click="copy(l.url)">
								{{ t('gestionprojets', 'Copier') }}
							</NcButton>
						</div>
						<div class="gp-small gp-muted">
							{{ optionsText(l.options) }}
							<template v-if="l.expiresAt"> · {{ t('gestionprojets', 'expire le {d}', { d: formatDate(l.expiresAt) }) }}</template>
							· {{ l.lastAccess ? t('gestionprojets', 'dernière visite : {d}', { d: stamp(l.lastAccess) }) : t('gestionprojets', 'jamais ouvert') }}
						</div>
					</div>
					<div class="gp-portal__actions">
						<NcButton @click="edit(l)">
							{{ t('gestionprojets', 'Options') }}
						</NcButton>
						<NcButton v-if="l.email && !l.revoked" @click="resend(l)">
							{{ t('gestionprojets', 'Envoyer par e-mail') }}
						</NcButton>
						<NcButton @click="toggleRevoke(l)">
							{{ l.revoked ? t('gestionprojets', 'Réactiver') : t('gestionprojets', 'Révoquer') }}
						</NcButton>
					</div>
				</div>
			</section>

			<section class="gp-card">
				<h3>{{ t('gestionprojets', 'Messages et retours du client') }}</h3>
				<div class="gp-portal__thread">
					<p v-if="!info.messages.length" class="gp-muted">
						{{ t('gestionprojets', 'Aucun message.') }}
					</p>
					<div v-for="m in info.messages" :key="m.id" class="gp-portal__msg" :class="['is-' + m.kind, { mine: !m.fromClient }]">
						<div class="gp-small gp-muted">
							{{ m.author }}<template v-if="m.fromClient && linkLabel(m.linkId)"> ({{ linkLabel(m.linkId) }})</template> · {{ stamp(m.createdAt) }}
							<a v-if="m.taskId" href="#" @click.prevent="openTask(m.taskId)">{{ t('gestionprojets', 'voir la tâche') }}</a>
						</div>
						<div class="gp-portal__pre">
							{{ m.message }}
						</div>
					</div>
				</div>
				<form class="gp-portal__reply" @submit.prevent="reply">
					<textarea v-model="message" rows="2" :placeholder="t('gestionprojets', 'Répondre au client…')" />
					<div class="gp-portal__reply-bar">
						<select v-if="info.links.length > 1" v-model="replyLink">
							<option :value="null">
								{{ t('gestionprojets', 'Tous les liens') }}
							</option>
							<option v-for="l in info.links" :key="l.id" :value="l.id">
								{{ l.label }}
							</option>
						</select>
						<NcButton type="primary" native-type="submit" :disabled="!message.trim() || sending">
							{{ t('gestionprojets', 'Envoyer') }}
						</NcButton>
					</div>
				</form>
				<p class="gp-muted gp-small">
					{{ t('gestionprojets', 'Pour faire valider un livrable : dans la tâche, cochez « Validation par le client » puis passez-la « En revue ».') }}
				</p>
			</section>
		</template>

		<NcModal v-if="form" size="normal" @close="form = null">
			<form class="gp-modal" @submit.prevent="save">
				<h2>{{ form.id ? t('gestionprojets', 'Options du lien') : t('gestionprojets', 'Nouveau lien client') }}</h2>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Nom (client ou contact)') }}</span>
					<input v-model="form.label" required>
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'E-mail du client (facultatif : envoi du lien et copie des réponses)') }}</span>
					<input v-model="form.email" type="email">
				</label>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Expiration (facultatif)') }}</span>
					<input v-model="form.expiresAt" type="date">
				</label>
				<fieldset class="gp-portal__opts">
					<legend>{{ t('gestionprojets', 'Le client peut') }}</legend>
					<label v-for="o in optionList" :key="o.id" class="gp-check">
						<input v-model="form.options[o.id]" type="checkbox">
						{{ o.label }}
					</label>
				</fieldset>
				<label v-if="form.email" class="gp-check">
					<input v-model="form.send" type="checkbox">
					{{ t('gestionprojets', 'Envoyer le lien par e-mail') }}
				</label>
				<div class="gp-modal__actions">
					<NcButton v-if="form.id" type="error" @click="remove">
						{{ t('gestionprojets', 'Supprimer') }}
					</NcButton>
					<NcButton @click="form = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcModal>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcModal } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../../services/api.js'
import { store } from '../../store/index.js'
import { formatDate } from '../../utils/dates.js'

export default {
	name: 'ProjectPortal',
	components: { NcButton, NcLoadingIcon, NcModal },
	data() {
		return { info: null, form: null, message: '', replyLink: null, sending: false }
	},
	computed: {
		projectId() {
			return store.project.id
		},
		optionList() {
			return [
				{ id: 'progress', label: this.t('gestionprojets', 'voir l\'avancement et les dates') },
				{ id: 'milestones', label: this.t('gestionprojets', 'voir les jalons') },
				{ id: 'tasks', label: this.t('gestionprojets', 'voir les tâches en cours') },
				{ id: 'reports', label: this.t('gestionprojets', 'télécharger les rapports d\'intervention signés') },
				{ id: 'approvals', label: this.t('gestionprojets', 'valider ou refuser les livrables') },
				{ id: 'upload', label: this.t('gestionprojets', 'déposer des documents (dossier du projet › Documents du client)') },
				{ id: 'messages', label: this.t('gestionprojets', 'échanger des messages avec l\'équipe') },
			]
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDate,
		async load() {
			try {
				this.info = await api.portal(this.projectId)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		stamp(ts) {
			return new Date(ts * 1000).toLocaleString(undefined, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })
		},
		linkLabel(id) {
			return this.info.links.find((l) => l.id === id)?.label || ''
		},
		optionsText(o) {
			return this.optionList.filter((x) => o[x.id]).map((x) => x.label).join(', ')
		},
		copy(url) {
			navigator.clipboard?.writeText(url).then(() => showSuccess(this.t('gestionprojets', 'Lien copié')))
		},
		edit(l) {
			this.form = l
				? { id: l.id, label: l.label, email: l.email || '', expiresAt: l.expiresAt || '', options: { ...l.options }, send: false }
				: { id: null, label: '', email: '', expiresAt: '', options: { ...this.info.defaults }, send: true }
		},
		async save() {
			try {
				const data = { label: this.form.label, email: this.form.email, expiresAt: this.form.expiresAt || null, options: this.form.options, send: this.form.send && !!this.form.email }
				if (this.form.id) await api.updatePortalLink(this.projectId, this.form.id, data)
				else await api.createPortalLink(this.projectId, data)
				if (data.send) showSuccess(this.t('gestionprojets', 'Lien envoyé à {e}', { e: data.email }))
				this.form = null
				this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove() {
			if (!confirm(this.t('gestionprojets', 'Supprimer ce lien ? Le client ne pourra plus ouvrir son espace avec.'))) return
			await api.deletePortalLink(this.projectId, this.form.id).catch((e) => showError(errorMessage(e)))
			this.form = null
			this.load()
		},
		async toggleRevoke(l) {
			await api.updatePortalLink(this.projectId, l.id, { revoked: !l.revoked }).catch((e) => showError(errorMessage(e)))
			this.load()
		},
		async resend(l) {
			try {
				await api.updatePortalLink(this.projectId, l.id, { send: true })
				showSuccess(this.t('gestionprojets', 'Lien envoyé à {e}', { e: l.email }))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async reply() {
			this.sending = true
			try {
				await api.portalReply(this.projectId, { message: this.message, linkId: this.replyLink })
				this.message = ''
				this.load()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.sending = false
			}
		},
		openTask(taskId) {
			this.$router.push({ name: 'task', params: { id: this.projectId, taskId } }).catch(() => {})
		},
	},
}
</script>

<style scoped>
.gp-portal { display: flex; flex-direction: column; gap: 16px; padding: 8px 0; }
.gp-portal__head { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.gp-portal__link { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--color-border); flex-wrap: wrap; }
.gp-portal__link.is-off { opacity: .6; }
.gp-portal__link-main { flex: 1; min-width: 260px; }
.gp-portal__url { display: flex; gap: 6px; margin: 4px 0; }
.gp-portal__url input { flex: 1; font-family: monospace; font-size: .85em; }
.gp-portal__actions { display: flex; gap: 6px; flex-wrap: wrap; align-items: flex-start; }
.gp-portal__thread { display: flex; flex-direction: column; gap: 8px; max-height: 480px; overflow-y: auto; margin: 8px 0; }
.gp-portal__msg { background: var(--color-background-dark); border-radius: 10px; padding: 6px 10px; max-width: 85%; }
.gp-portal__msg.mine { align-self: flex-end; background: var(--color-primary-element-light); }
.gp-portal__msg.is-approval { border-left: 4px solid #2d8a46; }
.gp-portal__msg.is-refusal { border-left: 4px solid var(--color-error); }
.gp-portal__pre { white-space: pre-line; }
.gp-portal__reply { display: flex; flex-direction: column; gap: 6px; }
.gp-portal__reply textarea { width: 100%; }
.gp-portal__reply-bar { display: flex; gap: 8px; justify-content: flex-end; }
.gp-portal__opts { border: 1px solid var(--color-border); border-radius: var(--border-radius-large); padding: 8px 12px; }
.gp-check { display: flex; gap: 6px; align-items: flex-start; }
</style>
