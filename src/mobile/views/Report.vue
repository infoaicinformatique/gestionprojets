<template>
	<div class="m-page">
		<div v-if="!task" class="m-empty">
			{{ error || '…' }}
		</div>
		<template v-else-if="done">
			<div class="m-card m-report-done">
				<span class="m-empty__icon">✅</span>
				<h3>{{ done.queued ? t('gestionprojets', 'Rapport enregistré sur le téléphone') : t('gestionprojets', 'Rapport {n} signé', { n: done.number }) }}</h3>
				<p v-if="done.queued" class="m-small">
					{{ t('gestionprojets', 'Il sera envoyé, avec son PDF, dès le retour du réseau.') }}
				</p>
				<p v-else-if="done.sentTo" class="m-small">
					{{ t('gestionprojets', 'Envoyé à {email}', { email: done.sentTo }) }}
				</p>
				<p v-else-if="done.sendError" class="m-small m-overdue">
					{{ t('gestionprojets', 'Le rapport n\'a pas pu être envoyé au client : {e}', { e: done.sendError }) }}
				</p>
				<div class="m-actions" style="justify-content: center">
					<a v-if="done.pdfUrl" class="m-btn primary" :href="done.pdfUrl" target="_blank" rel="noopener">📄 {{ t('gestionprojets', 'Ouvrir le PDF') }}</a>
					<button class="m-btn" @click="$router.replace('/task/' + id)">
						{{ t('gestionprojets', 'Retour à la tâche') }}
					</button>
				</div>
			</div>
		</template>
		<template v-else>
			<div class="m-card m-small">
				<strong>{{ task.title }}</strong>
				<div v-if="equipment" class="m-muted">
					🔧 {{ [equipment.name, equipment.code, equipment.location].filter(Boolean).join(' · ') }}
				</div>
			</div>

			<label class="m-field">
				<span>{{ t('gestionprojets', 'Travaux réalisés') }} *</span>
				<textarea v-model="form.workDone" rows="5" :placeholder="t('gestionprojets', 'Constat, opérations effectuées, réglages, recommandations…')" />
			</label>

			<div class="m-field">
				<span>{{ t('gestionprojets', 'Pièces et fournitures') }}</span>
				<div v-for="(p, i) in form.parts" :key="i" class="m-inline m-part">
					<input v-model="p.label"
						type="text"
						list="gp-stock-items"
						:placeholder="t('gestionprojets', 'Désignation')"
						@input="linkStock(p)">
					<input v-model="p.qty"
						type="text"
						class="m-part__qty"
						inputmode="decimal"
						:placeholder="t('gestionprojets', 'Qté')">
					<button class="m-btn" :aria-label="t('gestionprojets', 'Retirer')" @click="form.parts.splice(i, 1)">
						✕
					</button>
				</div>
				<datalist id="gp-stock-items">
					<option v-for="it in stockItems" :key="it.id" :value="stockLabel(it)" />
				</datalist>
				<span v-if="stockItems.length" class="m-small m-muted">{{ t('gestionprojets', 'Les pièces choisies dans la liste sont déduites du stock.') }}</span>
				<button class="m-btn" @click="form.parts.push({ label: '', qty: '1', itemId: null })">
					＋ {{ t('gestionprojets', 'Ajouter une pièce') }}
				</button>
			</div>

			<label class="m-field">
				<span>{{ t('gestionprojets', 'Durée de l\'intervention (heures)') }}</span>
				<input v-model="form.hours" type="text" inputmode="decimal" :placeholder="t('gestionprojets', 'ex. 1,5')">
			</label>

			<div v-for="kind in ['photosBefore', 'photosAfter']" :key="kind" class="m-field">
				<span>{{ kind === 'photosBefore' ? t('gestionprojets', 'Photos avant') : t('gestionprojets', 'Photos après') }}</span>
				<div class="m-photos">
					<label class="m-photo-add">
						<span>{{ uploading === kind ? t('gestionprojets', 'Envoi…') : '＋ ' + t('gestionprojets', 'Photo') }}</span>
						<input type="file"
							accept="image/*"
							multiple
							:disabled="!!uploading || !state.online"
							@change="upload(kind, $event)">
					</label>
					<a v-for="ph in photos[kind]" :key="ph.id" href="#" @click.prevent="removePhoto(kind, ph)">
						<img :src="ph.previewUrl || ph.downloadUrl" alt="">
					</a>
				</div>
				<span v-if="!state.online" class="m-small m-muted">{{ t('gestionprojets', 'L\'envoi de photos nécessite une connexion.') }}</span>
			</div>

			<div class="m-section-title">
				{{ t('gestionprojets', 'Client') }}
			</div>
			<label class="m-field">
				<span>{{ t('gestionprojets', 'Nom du signataire') }}{{ form.clientAbsent ? '' : ' *' }}</span>
				<input v-model="form.clientName" type="text" autocomplete="name">
			</label>
			<label class="m-field">
				<span>{{ t('gestionprojets', 'E-mail du client (pour lui envoyer le rapport)') }}</span>
				<input v-model="form.clientEmail"
					type="email"
					autocomplete="email"
					autocapitalize="off">
			</label>
			<label class="m-switch">
				<input v-model="form.clientAbsent" type="checkbox">
				<span>{{ t('gestionprojets', 'Client absent (rapport sans signature)') }}</span>
			</label>

			<div v-if="!form.clientAbsent" class="m-field">
				<span>{{ t('gestionprojets', 'Signature du client') }} *</span>
				<div class="m-sign">
					<canvas ref="pad"
						@pointerdown="startDraw"
						@pointermove="draw"
						@pointerup="endDraw"
						@pointercancel="endDraw"
						@pointerleave="endDraw" />
					<span v-if="!signed" class="m-sign__hint">{{ t('gestionprojets', 'Signez ici avec le doigt') }}</span>
				</div>
				<button class="m-btn" :disabled="!signed" @click="clearPad">
					{{ t('gestionprojets', 'Effacer la signature') }}
				</button>
			</div>

			<div class="m-section-title">
				{{ t('gestionprojets', 'À la signature') }}
			</div>
			<label class="m-switch">
				<input v-model="form.logTime" type="checkbox" :disabled="!validHours">
				<span>{{ t('gestionprojets', 'Enregistrer la durée dans mes temps') }}</span>
			</label>
			<label class="m-switch">
				<input v-model="form.markDone" type="checkbox">
				<span>{{ t('gestionprojets', 'Marquer la tâche comme terminée') }}</span>
			</label>
			<label class="m-switch">
				<input v-model="form.sendToClient" type="checkbox" :disabled="!form.clientEmail">
				<span>{{ t('gestionprojets', 'Envoyer le PDF au client par e-mail') }}</span>
			</label>

			<p v-if="problem" class="m-small m-overdue">
				{{ problem }}
			</p>
			<button class="m-btn primary wide" :disabled="!!problem || saving" @click="submit">
				✍️ {{ saving ? t('gestionprojets', 'Enregistrement…') : t('gestionprojets', 'Valider et générer le rapport') }}
			</button>
		</template>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import axios from '@nextcloud/axios'
import { state, get, send, api } from '../state.js'
import { errorMessage } from '../../services/api.js'

const draftKey = (id) => 'gp-report-draft-' + id

export default {
	name: 'Report',
	props: {
		id: { type: Number, required: true },
	},
	data() {
		return {
			state,
			task: null,
			equipment: null,
			error: '',
			form: {
				workDone: '',
				parts: [],
				hours: '',
				clientName: '',
				clientEmail: '',
				clientAbsent: false,
				logTime: true,
				markDone: true,
				sendToClient: true,
			},
			photos: { photosBefore: [], photosAfter: [] },
			uploading: '',
			stockItems: [],
			signed: false,
			saving: false,
			done: null,
		}
	},
	computed: {
		validHours() {
			const h = Number(String(this.form.hours).replace(',', '.'))
			return this.form.hours !== '' && h > 0 && h <= 24
		},
		problem() {
			if (!this.form.workDone.trim()) return this.t('gestionprojets', 'Décrivez les travaux réalisés.')
			if (this.form.hours !== '' && !this.validHours) return this.t('gestionprojets', 'Durée invalide (0 à 24 h).')
			if (!this.form.clientAbsent && !this.form.clientName.trim()) return this.t('gestionprojets', 'Indiquez le nom du signataire.')
			if (!this.form.clientAbsent && !this.signed) return this.t('gestionprojets', 'La signature du client est nécessaire.')
			return ''
		},
	},
	watch: {
		form: {
			deep: true,
			handler() {
				this.saveDraft()
			},
		},
		'form.clientAbsent'(absent) {
			if (!absent) this.$nextTick(() => this.setupPad())
		},
	},
	async created() {
		state.title = this.t('gestionprojets', 'Rapport d\'intervention')
		this.restoreDraft()
		try {
			this.task = await get('/tasks/' + this.id)
			if (this.task.equipmentId) {
				this.equipment = await get('/equipments/' + this.task.equipmentId).catch(() => null)
			}
			if (this.form.hours === '' && state.timer?.taskId === this.id) {
				const elapsed = (Math.floor(Date.now() / 1000) - state.timerOffset - state.timer.startedAt) / 3600
				if (elapsed > 0.05) this.form.hours = String(Math.round(elapsed * 4) / 4).replace('.', ',')
			}
			this.$nextTick(() => this.setupPad())
			get('/stock').then((res) => { this.stockItems = res.items || [] }).catch(() => {})
		} catch (e) {
			this.error = errorMessage(e, this.t('gestionprojets', 'Tâche introuvable ou hors connexion'))
		}
	},
	beforeDestroy() {
		window.removeEventListener('resize', this.onResize)
	},
	methods: {
		saveDraft() {
			try {
				localStorage.setItem(draftKey(this.id), JSON.stringify({ form: this.form, photos: this.photos }))
			} catch (e) {
				// stockage indisponible
			}
		},
		restoreDraft() {
			try {
				const d = JSON.parse(localStorage.getItem(draftKey(this.id)) || 'null')
				if (d?.form) Object.assign(this.form, d.form)
				if (d?.photos) this.photos = { photosBefore: d.photos.photosBefore || [], photosAfter: d.photos.photosAfter || [] }
			} catch (e) {
				// brouillon illisible : ignoré
			}
		},
		stockLabel(it) {
			return (it.reference ? it.reference + ' — ' : '') + it.name
		},
		/** Désignation choisie dans le catalogue : pièce du stock (déduite à la signature) */
		linkStock(p) {
			const it = this.stockItems.find((x) => this.stockLabel(x) === p.label.trim())
			this.$set(p, 'itemId', it ? it.id : null)
		},
		// Pavé de signature (doigt, stylet ou souris)
		setupPad() {
			const canvas = this.$refs.pad
			if (!canvas) return
			const ratio = window.devicePixelRatio || 1
			const rect = canvas.getBoundingClientRect()
			canvas.width = Math.round(rect.width * ratio)
			canvas.height = Math.round(rect.height * ratio)
			const ctx = canvas.getContext('2d')
			ctx.scale(ratio, ratio)
			ctx.lineWidth = 2.4
			ctx.lineCap = 'round'
			ctx.lineJoin = 'round'
			ctx.strokeStyle = '#1a237e'
			this.ctx = ctx
			this.signed = false
			window.removeEventListener('resize', this.onResize)
			window.addEventListener('resize', this.onResize)
		},
		onResize() {
			// Redimensionner efface le dessin : on ne le fait que si rien n'est signé
			if (!this.signed) this.setupPad()
		},
		point(e) {
			const rect = this.$refs.pad.getBoundingClientRect()
			return [e.clientX - rect.left, e.clientY - rect.top]
		},
		startDraw(e) {
			e.preventDefault()
			this.$refs.pad.setPointerCapture?.(e.pointerId)
			this.drawing = true
			const [x, y] = this.point(e)
			this.ctx.beginPath()
			this.ctx.moveTo(x, y)
			this.ctx.lineTo(x + 0.1, y + 0.1)
			this.ctx.stroke()
		},
		draw(e) {
			if (!this.drawing) return
			e.preventDefault()
			const [x, y] = this.point(e)
			this.ctx.lineTo(x, y)
			this.ctx.stroke()
			this.signed = true
		},
		endDraw() {
			this.drawing = false
		},
		clearPad() {
			const c = this.$refs.pad
			this.ctx.save()
			this.ctx.setTransform(1, 0, 0, 1, 0, 0)
			this.ctx.clearRect(0, 0, c.width, c.height)
			this.ctx.restore()
			this.signed = false
		},
		async upload(kind, event) {
			const files = Array.from(event.target.files || [])
			event.target.value = ''
			if (!files.length) return
			const form = new FormData()
			for (const f of files) form.append('file[]', f)
			this.uploading = kind
			try {
				const res = await axios.post(api('/projects/' + this.task.projectId + '/attachments/upload') + '?taskId=' + this.id, form, { headers: { 'Content-Type': 'multipart/form-data' } })
				this.photos[kind].push(...res.data.map((a) => ({ id: a.id, previewUrl: a.previewUrl, downloadUrl: a.downloadUrl })))
				this.saveDraft()
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.uploading = ''
			}
		},
		removePhoto(kind, ph) {
			if (!window.confirm(this.t('gestionprojets', 'Retirer cette photo du rapport ?'))) return
			this.photos[kind] = this.photos[kind].filter((x) => x !== ph)
			this.saveDraft()
		},
		async submit() {
			if (this.problem) return
			this.saving = true
			const payload = {
				...this.form,
				parts: this.form.parts.filter((p) => p.label.trim()),
				hours: this.form.hours === '' ? null : Number(String(this.form.hours).replace(',', '.')),
				logTime: this.form.logTime && this.validHours,
				sendToClient: this.form.sendToClient && !!this.form.clientEmail,
				photosBefore: this.photos.photosBefore.map((p) => p.id),
				photosAfter: this.photos.photosAfter.map((p) => p.id),
				signature: this.form.clientAbsent ? null : this.$refs.pad.toDataURL('image/png'),
				signedAt: Math.floor(Date.now() / 1000),
			}
			try {
				const res = await send('POST', '/tasks/' + this.id + '/reports', payload, this.t('gestionprojets', 'Rapport d\'intervention'))
				localStorage.removeItem(draftKey(this.id))
				this.done = res.queued ? { queued: true } : res.data
				window.scrollTo(0, 0)
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.m-part__qty {
	flex: 0 0 64px !important;
	width: 64px !important;
}

.m-part {
	margin-bottom: 6px;
}

.m-sign {
	position: relative;
	height: 180px;
	border: 2px dashed var(--color-border-dark);
	border-radius: 12px;
	background: #fff;
	margin-bottom: 8px;
	touch-action: none;
}

.m-sign canvas {
	width: 100%;
	height: 100%;
	display: block;
	touch-action: none;
}

.m-sign__hint {
	position: absolute;
	inset: 0;
	display: flex;
	align-items: center;
	justify-content: center;
	color: #999;
	pointer-events: none;
}

.m-switch {
	display: flex;
	align-items: center;
	gap: 10px;
	margin-bottom: 8px;
	min-height: 40px;
}

.m-switch input {
	width: 24px !important;
	min-height: 24px !important;
	flex: 0 0 24px;
}

.m-report-done {
	text-align: center;
}
</style>
