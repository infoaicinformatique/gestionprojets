<template>
	<div class="gp-mobile-card">
		<!-- eslint-disable-next-line vue/no-v-html -->
		<div class="gp-mobile-card__qr" v-html="qr" />
		<div class="gp-mobile-card__text">
			<p>{{ t('gestionprojets', 'Scannez ce QR code avec l\'appareil photo du téléphone, ou ouvrez cette adresse :') }}</p>
			<p><a :href="url" target="_blank" rel="noopener"><strong>{{ url }}</strong></a></p>
			<p><strong>{{ t('gestionprojets', 'Sur iPhone') }}</strong></p>
			<ol>
				<li>{{ t('gestionprojets', 'Ouvrez le lien dans Safari et connectez-vous.') }}</li>
				<li>{{ t('gestionprojets', 'Touchez le bouton Partager (carré avec une flèche).') }}</li>
				<li>{{ t('gestionprojets', 'Choisissez « Sur l\'écran d\'accueil », puis « Ajouter ».') }}</li>
				<li>{{ t('gestionprojets', 'Ouvrez l\'application depuis son icône, puis activez les notifications dans l\'onglet « Moi » (iOS 16.4 ou plus récent).') }}</li>
			</ol>
			<p><strong>{{ t('gestionprojets', 'Sur Android') }}</strong></p>
			<p>{{ t('gestionprojets', 'Ouvrez le lien dans Chrome, puis menu ⋮ → « Installer l\'application ».') }}</p>
			<p class="gp-muted">
				{{ t('gestionprojets', 'Vos tâches du jour, le chronomètre, les photos de chantier, le scan des QR codes d\'équipement et les validations, même hors connexion.') }}
			</p>
		</div>
	</div>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import { qrSvg } from '../utils/qr.js'

export default {
	name: 'MobileAppCard',
	data() {
		return {
			url: window.location.origin + generateUrl('/apps/gestionprojets/m'),
			qr: '',
		}
	},
	async created() {
		this.qr = await qrSvg(this.url)
	},
}
</script>

<style scoped>
.gp-mobile-card {
	display: flex;
	gap: 24px;
	align-items: flex-start;
	flex-wrap: wrap;
}

.gp-mobile-card__qr {
	width: 180px;
	height: 180px;
	flex: 0 0 180px;
	background: #fff;
	padding: 8px;
	border-radius: 12px;
	border: 1px solid var(--color-border);
}

.gp-mobile-card__qr :deep(svg) {
	width: 100%;
	height: 100%;
}

.gp-mobile-card__text {
	flex: 1 1 280px;
	min-width: 0;
}

.gp-mobile-card__text p {
	margin: 0 0 8px;
	overflow-wrap: anywhere;
}

.gp-mobile-card__text ol {
	padding-left: 20px;
	margin: 0 0 10px;
	list-style: decimal;
}
</style>
