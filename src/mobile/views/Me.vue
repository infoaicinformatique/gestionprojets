<template>
	<div class="m-page">
		<div class="m-card m-me">
			<img class="m-me__avatar" :src="avatar" alt="">
			<div>
				<strong>{{ state.config.displayName }}</strong>
				<div class="m-small m-muted">
					{{ state.config.uid }}
				</div>
			</div>
		</div>

		<!-- Installation -->
		<div v-if="!standalone" class="m-card m-install">
			<h3>📲 {{ t('gestionprojets', 'Installer l\'application sur ce téléphone') }}</h3>
			<ol v-if="ios" class="m-small">
				<li>{{ t('gestionprojets', 'Ouvrez cette page dans Safari.') }}</li>
				<li>{{ t('gestionprojets', 'Touchez le bouton Partager (carré avec une flèche).') }}</li>
				<li>{{ t('gestionprojets', 'Choisissez « Sur l\'écran d\'accueil », puis « Ajouter ».') }}</li>
				<li>{{ t('gestionprojets', 'Ouvrez Gestion de projets depuis l\'écran d\'accueil et connectez-vous.') }}</li>
			</ol>
			<template v-else>
				<button v-if="installPrompt" class="m-btn primary wide" @click="install">
					{{ t('gestionprojets', 'Installer') }}
				</button>
				<p v-else class="m-small">
					{{ t('gestionprojets', 'Dans le menu du navigateur, choisissez « Installer l\'application » ou « Ajouter à l\'écran d\'accueil ».') }}
				</p>
			</template>
		</div>

		<!-- Notifications push -->
		<div class="m-card">
			<h3>🔔 {{ t('gestionprojets', 'Notifications sur ce téléphone') }}</h3>
			<p v-if="pushUnavailable" class="m-small m-muted">
				{{ pushUnavailable }}
			</p>
			<template v-else>
				<p class="m-small m-muted">
					{{ t('gestionprojets', 'Affectations, commentaires, échéances, validations demandées… même quand l\'application est fermée.') }}
				</p>
				<div class="m-actions">
					<button v-if="!subscribed" class="m-btn primary" :disabled="pushBusy" @click="enablePush">
						{{ t('gestionprojets', 'Activer les notifications') }}
					</button>
					<template v-else>
						<span class="m-chip ok">✓ {{ t('gestionprojets', 'Activées') }}</span>
						<button class="m-btn" :disabled="pushBusy" @click="testPush">
							{{ t('gestionprojets', 'Envoyer un test') }}
						</button>
						<button class="m-btn" :disabled="pushBusy" @click="disablePush">
							{{ t('gestionprojets', 'Désactiver') }}
						</button>
					</template>
				</div>
			</template>
		</div>

		<!-- Chronomètre -->
		<div v-if="state.timer" class="m-card">
			<h3>⏱ {{ t('gestionprojets', 'Chronomètre en cours') }}</h3>
			<a href="#" @click.prevent="$router.push('/task/' + state.timer.taskId)">{{ state.timer.taskTitle }}</a>
		</div>

		<!-- Feuilles de temps -->
		<div v-if="weeks.length" class="m-card">
			<h3>🕒 {{ t('gestionprojets', 'Mes feuilles de temps') }}</h3>
			<ul class="m-list">
				<li v-for="w in weeks" :key="w.week" class="m-row">
					<div class="m-row__main">
						<span class="m-row__title">{{ t('gestionprojets', 'Semaine {n}', { n: Number(w.week.slice(6)) }) }} · {{ fmtH(w.total) }}<template v-if="w.expected"> / {{ fmtH(w.expected) }}</template></span>
						<span class="m-row__sub" :class="{ 'm-overdue': w.status === 'rejected' }">{{ tsLabel(w.status) }}<template v-if="w.comment && w.status === 'rejected'"> : {{ w.comment }}</template></span>
					</div>
					<button v-if="w.status === 'draft' || w.status === 'rejected'" class="m-btn primary" :disabled="!state.online" @click="submitWeek(w)">
						{{ t('gestionprojets', 'Soumettre') }}
					</button>
				</li>
			</ul>
		</div>

		<!-- Absences -->
		<div class="m-card">
			<h3>🏖 {{ t('gestionprojets', 'Mes absences') }}</h3>
			<div v-if="!absences.length" class="m-small m-muted">
				{{ t('gestionprojets', 'Aucune absence prévue') }}
			</div>
			<ul class="m-list" style="margin-bottom: 10px">
				<li v-for="a in absences" :key="a.id" class="m-row">
					<span>{{ kind(a).icon }}</span>
					<div class="m-row__main">
						<span class="m-row__title">{{ kind(a).label }}</span>
						<span class="m-row__sub">{{ period(a) }}<template v-if="a.note"> · {{ a.note }}</template></span>
					</div>
					<button v-if="a.source === 'manual'" class="m-btn" @click="removeAbsence(a)">
						<DeleteIcon :size="18" />
					</button>
				</li>
			</ul>
			<button v-if="!absenceForm" class="m-btn wide" @click="openAbsence">
				＋ {{ t('gestionprojets', 'Déclarer une absence') }}
			</button>
			<div v-else>
				<div class="m-segment m-wrap" style="margin-bottom: 10px">
					<button v-for="k in kinds"
						:key="k.id"
						:class="{ on: absenceForm.kind === k.id }"
						@click="absenceForm.kind = k.id">
						{{ k.icon }} {{ k.label }}
					</button>
				</div>
				<label class="m-field">
					<span>{{ t('gestionprojets', 'Du') }}</span>
					<input v-model="absenceForm.startDate" type="date">
				</label>
				<label class="m-field">
					<span>{{ t('gestionprojets', 'Au') }}</span>
					<input v-model="absenceForm.endDate" type="date" :min="absenceForm.startDate">
				</label>
				<label class="m-field">
					<span>{{ t('gestionprojets', 'Note (facultatif)') }}</span>
					<input v-model="absenceForm.note" type="text" maxlength="255">
				</label>
				<div class="m-actions">
					<button class="m-btn primary" :disabled="!absenceValid" @click="saveAbsence">
						{{ t('gestionprojets', 'Enregistrer') }}
					</button>
					<button class="m-btn" @click="absenceForm = null">
						{{ t('gestionprojets', 'Annuler') }}
					</button>
				</div>
			</div>
		</div>

		<!-- Synchronisation -->
		<div class="m-card">
			<h3>🔄 {{ t('gestionprojets', 'Synchronisation') }}</h3>
			<p class="m-small">
				{{ state.online ? t('gestionprojets', 'Connecté') : t('gestionprojets', 'Hors connexion') }}
				·
				{{ state.queue.length
					? n('gestionprojets', '{n} modification en attente', '{n} modifications en attente', state.queue.length, { n: state.queue.length })
					: t('gestionprojets', 'Tout est envoyé') }}
			</p>
			<ul v-if="state.queue.length" class="m-small m-queue">
				<li v-for="(q, i) in state.queue" :key="i">
					{{ q.label || q.path }}
				</li>
			</ul>
			<button v-if="state.queue.length" class="m-btn" :disabled="!state.online || state.syncing" @click="flush">
				{{ t('gestionprojets', 'Envoyer maintenant') }}
			</button>
		</div>

		<div class="m-card m-links">
			<a :href="state.config.desktopUrl" class="m-btn wide">{{ t('gestionprojets', 'Ouvrir la version complète') }}</a>
			<a :href="state.config.logoutUrl" class="m-btn wide">{{ t('gestionprojets', 'Se déconnecter') }}</a>
		</div>
		<p class="m-small m-muted" style="text-align: center">
			{{ t('gestionprojets', 'Gestion de projets {v}', { v: state.config.version }) }}
		</p>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { state, get, send, flush, isStandalone, isIos } from '../state.js'
import { ABSENCE_KINDS, kindOf } from '../../utils/absences.js'
import { todayISO, addDays, formatDate, formatHours } from '../../utils/dates.js'
import { errorMessage } from '../../services/api.js'

const b64ToBytes = (b64) => {
	const s = atob(b64.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((b64.length + 3) % 4))
	return Uint8Array.from(s, (c) => c.charCodeAt(0))
}

let deferredInstall = null
window.addEventListener('beforeinstallprompt', (e) => {
	e.preventDefault()
	deferredInstall = e
})

export default {
	name: 'Me',
	components: { DeleteIcon },
	data() {
		return {
			state,
			standalone: isStandalone(),
			ios: isIos(),
			installPrompt: deferredInstall,
			subscribed: false,
			pushBusy: false,
			pushUnavailable: '',
			absences: [],
			weeks: [],
			absenceForm: null,
			kinds: ABSENCE_KINDS,
		}
	},
	computed: {
		avatar() {
			return generateUrl('/avatar/{uid}/128', { uid: state.config.uid })
		},
		absenceValid() {
			const f = this.absenceForm
			return f && f.startDate && f.endDate && f.endDate >= f.startDate
		},
	},
	created() {
		state.title = this.t('gestionprojets', 'Moi')
		this.checkPush()
		this.loadAbsences()
		this.loadWeeks()
	},
	methods: {
		flush,
		async install() {
			this.installPrompt.prompt()
			await this.installPrompt.userChoice
			this.installPrompt = deferredInstall = null
		},
		async registration() {
			return navigator.serviceWorker?.getRegistration(window.location.pathname.replace(/\/?$/, ''))
				|| navigator.serviceWorker?.ready
		},
		async checkPush() {
			if (!state.config.pushSupported) {
				this.pushUnavailable = this.t('gestionprojets', 'Les notifications push ne sont pas disponibles sur ce serveur.')
				return
			}
			if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
				this.pushUnavailable = this.ios && !this.standalone
					? this.t('gestionprojets', 'Sur iPhone, installez d\'abord l\'application sur l\'écran d\'accueil (iOS 16.4 ou plus récent), puis ouvrez-la depuis son icône.')
					: this.t('gestionprojets', 'Ce navigateur ne prend pas en charge les notifications push.')
				return
			}
			if (Notification.permission === 'denied') {
				this.pushUnavailable = this.t('gestionprojets', 'Les notifications sont bloquées pour cette application : autorisez-les dans les réglages du téléphone.')
				return
			}
			try {
				const reg = await this.registration()
				const sub = await reg?.pushManager.getSubscription()
				this.subscribed = !!sub
				if (sub) {
					// renvoie l'abonnement au serveur (il a pu être renouvelé par le navigateur)
					send('POST', '/push/subscribe', { subscription: sub.toJSON() }).catch(() => {})
				}
			} catch (e) {
				this.subscribed = false
			}
		},
		async enablePush() {
			this.pushBusy = true
			try {
				const permission = await Notification.requestPermission()
				if (permission !== 'granted') {
					showError(this.t('gestionprojets', 'Notifications refusées'))
					return
				}
				const reg = await this.registration()
				let sub = await reg.pushManager.getSubscription()
				if (!sub) {
					sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(state.config.vapidKey) })
				}
				await send('POST', '/push/subscribe', { subscription: sub.toJSON() })
				this.subscribed = true
				showSuccess(this.t('gestionprojets', 'Notifications activées sur ce téléphone'))
			} catch (e) {
				showError(errorMessage(e, this.t('gestionprojets', 'Impossible d\'activer les notifications')))
			} finally {
				this.pushBusy = false
			}
		},
		async disablePush() {
			this.pushBusy = true
			try {
				const reg = await this.registration()
				const sub = await reg?.pushManager.getSubscription()
				if (sub) {
					await send('POST', '/push/unsubscribe', { endpoint: sub.endpoint })
					await sub.unsubscribe()
				}
				this.subscribed = false
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.pushBusy = false
			}
		},
		async testPush() {
			this.pushBusy = true
			try {
				const res = await send('POST', '/push/test', {})
				if (res.data?.sent) showSuccess(this.t('gestionprojets', 'Notification de test envoyée'))
				else showError(this.t('gestionprojets', 'La notification n\'a pas pu être envoyée'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.pushBusy = false
			}
		},
		async loadAbsences() {
			try {
				const today = todayISO()
				const list = await get('/absences', { from: today, to: addDays(today, 365), users: state.config.uid })
				this.absences = list.sort((a, b) => a.startDate.localeCompare(b.startDate))
			} catch (e) {
				this.absences = []
			}
		},
		openAbsence() {
			const d = addDays(todayISO(), 1)
			this.absenceForm = { kind: 'leave', startDate: d, endDate: d, note: '' }
		},
		async saveAbsence() {
			try {
				const res = await send('POST', '/absences', { ...this.absenceForm }, this.t('gestionprojets', 'Absence'))
				if (res.queued) {
					this.absences.push({ id: 'q' + Date.now(), source: 'pending', ...this.absenceForm })
				} else {
					showSuccess(this.t('gestionprojets', 'Absence enregistrée'))
					await this.loadAbsences()
				}
				this.absenceForm = null
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async removeAbsence(a) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer cette absence ?'))) return
			try {
				await send('DELETE', '/absences/' + a.id, {}, this.t('gestionprojets', 'Absence'))
				this.absences = this.absences.filter((x) => x !== a)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		fmtH(h) {
			return formatHours(h || 0)
		},
		tsLabel(s) {
			return {
				draft: this.t('gestionprojets', 'Non soumise'),
				submitted: this.t('gestionprojets', 'En attente de validation'),
				approved: this.t('gestionprojets', 'Validée'),
				rejected: this.t('gestionprojets', 'À corriger'),
			}[s] || s
		},
		async loadWeeks() {
			try {
				const list = await get('/timesheets/history')
				const current = await get('/timesheets/week')
				this.weeks = list.slice(0, 2).map((w) => (w.week === current.week ? { ...w, expected: current.expected } : w))
			} catch (e) {
				this.weeks = []
			}
		},
		async submitWeek(w) {
			try {
				await send('POST', '/timesheets/submit', { week: w.week })
				showSuccess(this.t('gestionprojets', 'Semaine soumise à validation'))
				this.loadWeeks()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		kind(a) {
			return kindOf(a.kind)
		},
		period(a) {
			return a.startDate === a.endDate
				? formatDate(a.startDate)
				: this.t('gestionprojets', 'du {from} au {to}', { from: formatDate(a.startDate), to: formatDate(a.endDate) })
		},
	},
}
</script>

<style scoped>
.m-me {
	display: flex;
	align-items: center;
	gap: 14px;
}

.m-me__avatar {
	width: 56px;
	height: 56px;
	border-radius: 50%;
}

.m-install {
	border-color: var(--color-primary-element);
}

.m-install ol {
	padding-left: 20px;
	margin: 0;
}

.m-wrap {
	flex-wrap: wrap;
}

.m-queue {
	padding-left: 18px;
}

.m-links {
	display: flex;
	flex-direction: column;
	gap: 8px;
}
</style>
