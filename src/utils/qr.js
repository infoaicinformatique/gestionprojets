/**
 * QR codes des équipements (SVG) et planche d'étiquettes à imprimer.
 */
import QRCode from 'qrcode'
import { translate as t } from '@nextcloud/l10n'

export const qrSvg = (text) => QRCode.toString(text, { type: 'svg', margin: 1, errorCorrectionLevel: 'M' })

const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c])

/**
 * Ouvre une planche d'étiquettes (3 par ligne, format A4) prête à imprimer.
 *
 * @param {Array<{code?: string, name: string, location?: string, qrUrl: string}>} equipments équipements
 * @param {string} projectName nom du projet
 */
export async function printLabels(equipments, projectName) {
	const labels = await Promise.all(equipments.map(async (e) => `
		<div class="label">
			<div class="qr">${await qrSvg(e.qrUrl)}</div>
			<div class="txt">
				${e.code ? `<div class="code">${esc(e.code)}</div>` : ''}
				<div class="name">${esc(e.name)}</div>
				${e.location ? `<div class="loc">${esc(e.location)}</div>` : ''}
				<div class="hint">${esc(t('gestionprojets', 'Scannez pour la fiche et signaler une intervention'))}</div>
			</div>
		</div>`))
	const w = window.open('', '_blank')
	if (!w) return false
	w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(t('gestionprojets', 'Étiquettes'))} — ${esc(projectName)}</title>
		<style>
			@page { size: A4; margin: 10mm; }
			body { font-family: Arial, sans-serif; margin: 0; }
			.sheet { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4mm; }
			.label { border: 1px dashed #999; border-radius: 3mm; padding: 3mm; display: flex; gap: 3mm; align-items: center; break-inside: avoid; height: 38mm; box-sizing: border-box; }
			.qr { width: 30mm; height: 30mm; flex: 0 0 30mm; }
			.qr svg { width: 100%; height: 100%; }
			.txt { min-width: 0; font-size: 9pt; line-height: 1.25; }
			.code { font-weight: bold; font-size: 12pt; }
			.name { font-weight: bold; }
			.loc { color: #444; }
			.hint { color: #777; font-size: 7pt; margin-top: 2mm; }
		</style></head><body><div class="sheet">${labels.join('')}</div>
		<script>window.onload = () => setTimeout(() => window.print(), 300)<\/script></body></html>`)
	w.document.close()
	return true
}
