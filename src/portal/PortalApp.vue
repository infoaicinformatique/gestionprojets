<template>
	<div class="portal" :style="{ '--accent': (data.project && data.project.color) || '#0082c9' }">
		<div v-if="data.error" class="portal__card portal__error">
			<h1>{{ t('gestionprojets', 'Espace client indisponible') }}</h1>
			<p>{{ data.error }}</p>
			<p class="muted">
				{{ t('gestionprojets', 'Demandez un nouveau lien à votre interlocuteur.') }}
			</p>
		</div>
		<template v-else>
			<header class="portal__header">
				<span class="portal__bar" />
				<div>
					<div class="muted small">
						{{ data.company }} · {{ t('gestionprojets', 'Espace client') }}<template v-if="data.label">
							— {{ data.label }}
						</template>
					</div>
					<h1>{{ data.project.name }}<span v-if="data.project.code" class="muted"> ({{ data.project.code }})</span></h1>
					<div class="muted small">
						{{ statusLabel(data.project.status) }}<template v-if="data.project.startDate || data.project.endDate">
							· {{ dateRange(data.project.startDate, data.project.endDate) }}
						</template>
					</div>
				</div>
			</header>
			<p v-if="data.project.description" class="portal__desc">
				{{ data.project.description }}
			</p>

			<!-- Avancement -->
			<section v-if="data.progress" class="portal__card">
				<h2>{{ t('gestionprojets', 'Avancement') }}</h2>
				<div class="portal__progress">
					<i :style="{ width: data.progress.percent + '%' }" />
				</div>
				<p class="small">
					<strong>{{ data.progress.percent }} %</strong> —
					{{ t('gestionprojets', '{done} tâches terminées sur {total}', { done: data.progress.done, total: data.progress.total }) }}
				</p>
			</section>

			<!-- Livrables à valider -->
			<section v-if="data.approvals && data.approvals.length" class="portal__card portal__approvals">
				<h2>{{ t('gestionprojets', 'À valider') }}</h2>
				<div v-for="a in data.approvals" :key="a.id" class="portal__approval">
					<strong>{{ a.title }}</strong>
					<p v-if="a.description" class="small portal__pre">
						{{ a.description }}
					</p>
					<textarea v-model="comments[a.id]" rows="2" :placeholder="t('gestionprojets', 'Commentaire (obligatoire en cas de refus)')" />
					<div class="portal__actions">
						<button class="primary" :disabled="busy" @click="decide(a, 'approve')">
							✔ {{ t('gestionprojets', 'Valider') }}
						</button>
						<button :disabled="busy" @click="decide(a, 'reject')">
							✘ {{ t('gestionprojets', 'Refuser') }}
						</button>
					</div>
				</div>
			</section>

			<!-- Jalons -->
			<section v-if="data.milestones && data.milestones.length" class="portal__card">
				<h2>{{ t('gestionprojets', 'Jalons') }}</h2>
				<ul class="portal__list">
					<li v-for="(m, i) in data.milestones" :key="i" :class="{ done: m.done }">
						<span>{{ m.done ? '✔' : '◆' }} {{ m.title }}</span>
						<span class="muted">{{ formatDate(m.date) }}</span>
					</li>
				</ul>
			</section>

			<!-- Tâches en cours -->
			<section v-if="data.tasks && data.tasks.length" class="portal__card">
				<h2>{{ t('gestionprojets', 'En cours') }}</h2>
				<ul class="portal__list">
					<li v-for="(tk, i) in data.tasks" :key="i">
						<span>{{ tk.title }}</span>
						<span class="muted">{{ statusLabel(tk.status) }}<template v-if="tk.progress"> · {{ tk.progress }} %</template><template v-if="tk.endDate"> · {{ formatDate(tk.endDate) }}</template></span>
					</li>
				</ul>
			</section>

			<!-- Rapports signés -->
			<section v-if="data.reports && data.reports.length" class="portal__card">
				<h2>{{ t('gestionprojets', 'Rapports d\'intervention') }}</h2>
				<ul class="portal__list">
					<li v-for="r in data.reports" :key="r.id">
						<a :href="reportUrl(r)" target="_blank" rel="noopener">📄 {{ r.number }}<template v-if="r.task"> — {{ r.task }}</template></a>
						<span class="muted">{{ formatDate(r.date) }}<template v-if="r.signedBy"> · {{ t('gestionprojets', 'signé par {n}', { n: r.signedBy }) }}</template></span>
					</li>
				</ul>
			</section>

			<!-- Dépôt de documents -->
			<section v-if="data.canUpload" class="portal__card">
				<h2>{{ t('gestionprojets', 'Envoyer un document') }}</h2>
				<form class="portal__upload" @submit.prevent="upload">
					<input ref="file" type="file" required>
					<button class="primary" :disabled="busy">
						{{ t('gestionprojets', 'Envoyer') }}
					</button>
				</form>
				<p class="muted small">
					{{ t('gestionprojets', '20 Mo au plus par fichier.') }}
				</p>
			</section>

			<!-- Messages -->
			<section v-if="data.options.messages" class="portal__card">
				<h2>{{ t('gestionprojets', 'Messages') }}</h2>
				<div class="portal__thread">
					<p v-if="!data.messages.length" class="muted small">
						{{ t('gestionprojets', 'Aucun message pour l\'instant. Posez-nous vos questions ici.') }}
					</p>
					<div v-for="m in data.messages" :key="m.id" class="portal__msg" :class="{ mine: m.fromClient }">
						<div class="small muted">
							{{ m.author }} · {{ formatStamp(m.createdAt) }}
						</div>
						<div class="portal__pre">
							{{ m.message }}
						</div>
					</div>
				</div>
				<form class="portal__form" @submit.prevent="send">
					<textarea v-model="message" rows="3" required :placeholder="t('gestionprojets', 'Votre message')" />
					<button class="primary" :disabled="busy || !message.trim()">
						{{ t('gestionprojets', 'Envoyer') }}
					</button>
				</form>
			</section>

			<section class="portal__card portal__who">
				<label>
					{{ t('gestionprojets', 'Votre nom (apparaît dans vos messages et validations)') }}
					<input v-model="name" maxlength="120" @change="remember">
				</label>
			</section>
			<p v-if="notice" class="portal__notice" :class="{ error: noticeError }">
				{{ notice }}
			</p>
		</template>
	</div>
</template>

<script>
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { getRequestToken } from '@nextcloud/auth'

const STATUS = {
	planned: 'Planifié', active: 'En cours', on_hold: 'En pause', completed: 'Terminé', cancelled: 'Annulé',
	todo: 'À faire', in_progress: 'En cours', review: 'En revue', blocked: 'Bloquée', done: 'Terminée',
}

export default {
	name: 'PortalApp',
	data() {
		const data = loadState('gestionprojets', 'portal', { error: 'Lien invalide' })
		let name = ''
		try {
			name = window.localStorage.getItem('gp-portal-name') || ''
		} catch (e) {}
		return { data, token: data.token, name, message: '', comments: {}, busy: false, notice: '', noticeError: false }
	},
	methods: {
		statusLabel(s) {
			return this.t('gestionprojets', STATUS[s] || s)
		},
		formatDate(d) {
			if (!d) return ''
			const [y, m, j] = String(d).split('-')
			return j + '/' + m + '/' + y
		},
		formatStamp(ts) {
			return new Date(ts * 1000).toLocaleString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
		},
		dateRange(a, b) {
			return [a && this.formatDate(a), b && this.formatDate(b)].filter(Boolean).join(' → ')
		},
		url(path) {
			return generateUrl('/apps/gestionprojets/portal/{token}' + path, { token: this.token })
		},
		reportUrl(r) {
			return this.url('/reports/' + r.id)
		},
		remember() {
			try {
				window.localStorage.setItem('gp-portal-name', this.name)
			} catch (e) {}
		},
		say(text, error = false) {
			this.notice = text
			this.noticeError = error
			setTimeout(() => { if (this.notice === text) this.notice = '' }, 6000)
		},
		async call(path, body) {
			const isForm = body instanceof FormData
			const res = await fetch(this.url(path), {
				method: 'POST',
				headers: { requesttoken: getRequestToken() || '', ...(isForm ? {} : { 'Content-Type': 'application/json' }) },
				body: isForm ? body : JSON.stringify(body),
			})
			const json = await res.json().catch(() => ({}))
			if (!res.ok) throw new Error(json.message || this.t('gestionprojets', 'Erreur {s}', { s: res.status }))
			return json
		},
		async refresh() {
			const res = await fetch(this.url('/data'))
			if (res.ok) this.data = { ...(await res.json()), token: this.token }
		},
		async run(fn, ok) {
			this.busy = true
			try {
				await fn()
				await this.refresh()
				if (ok) this.say(ok)
			} catch (e) {
				this.say(e.message, true)
			} finally {
				this.busy = false
			}
		},
		send() {
			return this.run(async () => {
				await this.call('/messages', { message: this.message, name: this.name })
				this.message = ''
			}, this.t('gestionprojets', 'Message envoyé'))
		},
		decide(a, decision) {
			return this.run(() => this.call('/tasks/' + a.id + '/decision', { decision, comment: this.comments[a.id] || '', name: this.name }),
				decision === 'approve' ? this.t('gestionprojets', 'Merci, le livrable est validé.') : this.t('gestionprojets', 'Votre demande de correction a été transmise.'))
		},
		upload() {
			const file = this.$refs.file.files[0]
			if (!file) return
			const form = new FormData()
			form.append('file', file)
			form.append('name', this.name)
			return this.run(async () => {
				await this.call('/upload', form)
				this.$refs.file.value = ''
			}, this.t('gestionprojets', 'Document envoyé'))
		},
	},
}
</script>

<style>
/* Page publique : défilement normal (la mise en page de base de Nextcloud fixe la hauteur) */
html, body { height: auto !important; min-height: 100%; overflow: auto !important; position: static !important; background: #f4f5f7 !important; }
#content.app-public { position: static !important; overflow: visible !important; height: auto !important; width: auto !important; inset: auto !important; margin: 0 !important; border-radius: 0 !important; background: transparent !important; }
</style>

<style scoped>
.portal { max-width: 760px; margin: 0 auto; padding: 16px; font-size: 15px; color: #222; line-height: 1.45; }
.portal__header { display: flex; gap: 12px; align-items: stretch; margin: 8px 0 12px; }
.portal__bar { width: 6px; border-radius: 3px; background: var(--accent); }
.portal h1 { font-size: 22px; margin: 2px 0; }
.portal h2 { font-size: 16px; margin: 0 0 8px; }
.portal__desc { white-space: pre-line; }
.portal__card { background: #fff; border: 1px solid #e3e3e3; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; }
.portal__error { text-align: center; margin-top: 60px; }
.portal__progress { height: 10px; background: #e6e6e6; border-radius: 5px; overflow: hidden; }
.portal__progress i { display: block; height: 100%; background: var(--accent); }
.portal__list { list-style: none; margin: 0; padding: 0; }
.portal__list li { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-top: 1px solid #eee; flex-wrap: wrap; }
.portal__list li:first-child { border-top: none; }
.portal__list li.done span:first-child { color: #2d8a46; }
.portal__list a { color: inherit; }
.portal__approvals { border-color: var(--accent); }
.portal__approval { padding: 8px 0; border-top: 1px solid #eee; display: flex; flex-direction: column; gap: 6px; }
.portal__approval:first-of-type { border-top: none; }
.portal__actions { display: flex; gap: 8px; }
.portal__thread { display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px; max-height: 420px; overflow-y: auto; }
.portal__msg { background: #f0f2f5; border-radius: 10px; padding: 6px 10px; max-width: 85%; }
.portal__msg.mine { align-self: flex-end; background: #e3f0fb; }
.portal__pre { white-space: pre-line; }
.portal__form, .portal__upload { display: flex; flex-direction: column; gap: 8px; }
.portal__who label { display: flex; flex-direction: column; gap: 4px; font-size: 13px; }
.portal textarea, .portal input:not([type=file]) { width: 100%; box-sizing: border-box; padding: 8px; border: 1px solid #ccc; border-radius: 8px; font: inherit; }
.portal button { padding: 8px 16px; border-radius: 18px; border: 1px solid #ccc; background: #fff; cursor: pointer; font: inherit; font-weight: 600; }
.portal button.primary { background: var(--accent); border-color: var(--accent); color: #fff; }
.portal button:disabled { opacity: .5; cursor: default; }
.portal__notice { position: fixed; bottom: 16px; left: 50%; transform: translateX(-50%); background: #2d8a46; color: #fff; padding: 10px 18px; border-radius: 20px; box-shadow: 0 2px 8px rgba(0,0,0,.2); }
.portal__notice.error { background: #d6342c; }
.muted { color: #6b6b6b; }
.small { font-size: 13px; }
</style>
