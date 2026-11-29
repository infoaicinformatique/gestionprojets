<template>
	<div class="m-page">
		<p class="m-small m-muted">
			{{ t('gestionprojets', 'Visez le QR code d\'un équipement pour ouvrir sa fiche et signaler une intervention.') }}
		</p>
		<div class="m-scan">
			<video v-show="scanning"
				ref="video"
				playsinline
				muted />
			<div v-if="scanning" class="m-scan__frame" />
			<div v-if="!scanning" class="m-scan__idle">
				<span class="m-empty__icon">📷</span>
				<span v-if="cameraError" class="m-small">{{ cameraError }}</span>
			</div>
			<canvas ref="canvas" style="display: none" />
		</div>
		<div class="m-actions">
			<button v-if="!scanning" class="m-btn primary wide" @click="start">
				{{ t('gestionprojets', 'Activer la caméra') }}
			</button>
			<button v-else class="m-btn wide" @click="stop">
				{{ t('gestionprojets', 'Arrêter la caméra') }}
			</button>
			<label class="m-btn wide m-file">
				{{ t('gestionprojets', 'Prendre une photo du QR code') }}
				<input type="file" accept="image/*" capture="environment" @change="fromPhoto">
			</label>
		</div>
		<div class="m-section-title">
			{{ t('gestionprojets', 'Saisie manuelle') }}
		</div>
		<div class="m-inline">
			<input v-model="manual"
				type="text"
				autocapitalize="off"
				:placeholder="t('gestionprojets', 'Lien ou code du QR code')"
				@keyup.enter="handle(manual)">
			<button class="m-btn" :disabled="!manual.trim()" @click="handle(manual)">
				{{ t('gestionprojets', 'Ouvrir') }}
			</button>
		</div>
		<p v-if="message" class="m-small m-overdue">
			{{ message }}
		</p>
	</div>
</template>

<script>
import jsQR from 'jsqr'
import { state } from '../state.js'

export default {
	name: 'Scan',
	data() {
		return { scanning: false, cameraError: '', manual: '', message: '' }
	},
	created() {
		state.title = this.t('gestionprojets', 'Scanner un QR code')
	},
	mounted() {
		// Démarrage direct si la caméra a déjà été autorisée
		navigator.permissions?.query({ name: 'camera' }).then((p) => {
			if (p.state === 'granted') this.start()
		}).catch(() => {})
	},
	beforeDestroy() {
		this.stop()
	},
	methods: {
		async start() {
			this.message = ''
			this.cameraError = ''
			if (!navigator.mediaDevices?.getUserMedia) {
				this.cameraError = this.t('gestionprojets', 'Caméra indisponible : prenez une photo du QR code.')
				return
			}
			try {
				this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
				const video = this.$refs.video
				video.srcObject = this.stream
				await video.play()
				this.scanning = true
				this.loop()
			} catch (e) {
				this.cameraError = this.t('gestionprojets', 'Accès à la caméra refusé : autorisez-le dans les réglages, ou prenez une photo du QR code.')
			}
		},
		stop() {
			this.scanning = false
			cancelAnimationFrame(this.raf)
			this.stream?.getTracks().forEach((t) => t.stop())
			this.stream = null
		},
		loop() {
			if (!this.scanning) return
			const video = this.$refs.video
			if (video.readyState === video.HAVE_ENOUGH_DATA) {
				const code = this.decode(video, video.videoWidth, video.videoHeight)
				if (code) {
					this.stop()
					navigator.vibrate?.(60)
					this.handle(code)
					return
				}
			}
			this.raf = requestAnimationFrame(() => this.loop())
		},
		decode(source, w, h) {
			if (!w || !h) return null
			const scale = Math.min(1, 800 / Math.max(w, h))
			const canvas = this.$refs.canvas
			canvas.width = Math.round(w * scale)
			canvas.height = Math.round(h * scale)
			const ctx = canvas.getContext('2d', { willReadFrequently: true })
			ctx.drawImage(source, 0, 0, canvas.width, canvas.height)
			const img = ctx.getImageData(0, 0, canvas.width, canvas.height)
			return jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' })?.data || null
		},
		fromPhoto(event) {
			const file = event.target.files?.[0]
			event.target.value = ''
			if (!file) return
			const url = URL.createObjectURL(file)
			const img = new Image()
			img.onload = () => {
				const code = this.decode(img, img.naturalWidth, img.naturalHeight)
				URL.revokeObjectURL(url)
				if (code) this.handle(code)
				else this.message = this.t('gestionprojets', 'Aucun QR code reconnu sur la photo. Approchez-vous et réessayez.')
			}
			img.src = url
		},
		handle(raw) {
			const text = String(raw || '').trim()
			this.message = ''
			let m = text.match(/\/eq\/([A-Za-z0-9_-]+)/)
			if (m) return this.$router.push('/eq/' + m[1])
			m = text.match(/\/projects\/(\d+)\/tasks\/(\d+)/)
			if (m) return this.$router.push('/task/' + m[2])
			m = text.match(/\/projects\/(\d+)/)
			if (m) return this.$router.push('/project/' + m[1])
			if (/^[A-Za-z0-9_-]{16,}$/.test(text)) return this.$router.push('/eq/' + text)
			this.message = this.t('gestionprojets', 'Ce QR code ne correspond pas à un équipement de Gestion de projets.')
		},
	},
}
</script>

<style scoped>
.m-scan {
	position: relative;
	aspect-ratio: 1;
	border-radius: 18px;
	overflow: hidden;
	background: #111;
	margin: 10px 0;
}

.m-scan video {
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.m-scan__frame {
	position: absolute;
	inset: 18%;
	border: 3px solid rgba(255, 255, 255, .9);
	border-radius: 16px;
	box-shadow: 0 0 0 999px rgba(0, 0, 0, .35);
}

.m-scan__idle {
	position: absolute;
	inset: 0;
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 10px;
	color: #ddd;
	text-align: center;
	padding: 20px;
}

.m-file {
	position: relative;
	overflow: hidden;
}

.m-file input {
	position: absolute;
	inset: 0;
	opacity: 0;
}
</style>
