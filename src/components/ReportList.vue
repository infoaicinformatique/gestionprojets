<template>
	<div v-if="list.length" class="gp-reports">
		<h3 class="gp-side__title">
			{{ t('gestionprojets', 'Rapports d\'intervention') }}
		</h3>
		<ul>
			<li v-for="r in list" :key="r.id" class="gp-reports__item">
				<a :href="r.pdfUrl || '#'" target="_blank" rel="noopener" class="gp-reports__link">📄 {{ r.number }}</a>
				<span class="gp-muted">
					{{ formatDateTime(r.signedAt) }} · {{ r.authorName }} ·
					{{ r.clientAbsent ? t('gestionprojets', 'client absent') : t('gestionprojets', 'signé par {name}', { name: r.clientName }) }}
					<template v-if="r.sentTo"> · {{ t('gestionprojets', 'envoyé à {email}', { email: r.sentTo }) }}</template>
				</span>
				<span class="gp-reports__actions">
					<NcButton type="tertiary" @click="resend(r)">
						{{ t('gestionprojets', 'Envoyer par e-mail') }}
					</NcButton>
					<NcButton v-if="canDelete" type="tertiary" @click="remove(r)">
						{{ t('gestionprojets', 'Supprimer') }}
					</NcButton>
				</span>
			</li>
		</ul>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'
import { formatDateTime } from '../utils/dates.js'

export default {
	name: 'ReportList',
	components: { NcButton },
	props: {
		taskId: { type: Number, default: null },
		reports: { type: Array, default: null },
		canDelete: { type: Boolean, default: false },
	},
	data() {
		return { loaded: [] }
	},
	computed: {
		list() {
			return this.reports || this.loaded
		},
	},
	watch: {
		taskId: {
			immediate: true,
			handler() {
				this.load()
			},
		},
	},
	methods: {
		formatDateTime,
		async load() {
			if (!this.taskId || this.reports) return
			try {
				this.loaded = await api.taskReports(this.taskId)
			} catch (e) {
				this.loaded = []
			}
		},
		async resend(r) {
			const email = window.prompt(this.t('gestionprojets', 'Adresse e-mail du destinataire :'), r.clientEmail || '')
			if (!email) return
			try {
				const updated = await api.sendReport(r.id, email)
				Object.assign(r, updated)
				showSuccess(this.t('gestionprojets', 'Rapport envoyé'))
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async remove(r) {
			if (!window.confirm(this.t('gestionprojets', 'Supprimer le rapport {n} ? Le PDF reste dans les fichiers du projet.', { n: r.number }))) return
			try {
				await api.deleteReport(r.id)
				if (this.reports) this.$emit('deleted', r)
				else this.loaded = this.loaded.filter((x) => x !== r)
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped>
.gp-reports {
	margin-bottom: 16px;
}

.gp-reports ul {
	list-style: none;
	margin: 0;
	padding: 0;
}

.gp-reports__item {
	display: flex;
	flex-direction: column;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
}

.gp-reports__link {
	font-weight: bold;
}

.gp-reports__actions {
	display: flex;
	gap: 4px;
}
</style>
