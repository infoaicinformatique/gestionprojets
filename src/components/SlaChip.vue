<template>
	<span v-if="info"
		class="gp-sla"
		:class="'gp-sla--' + info.level"
		:title="info.title">
		⏱ {{ info.text }}
	</span>
</template>

<script>
/**
 * Compte à rebours des délais d'un contrat de maintenance (prise en charge puis résolution).
 */
import { translate as t } from '@nextcloud/l10n'

let now = Date.now()
const listeners = new Set()
setInterval(() => {
	now = Date.now()
	listeners.forEach((fn) => fn())
}, 60000)

/** Durée lisible : « 2 h 05 », « 3 j 4 h », « 12 min » */
export const duration = (ms) => {
	const min = Math.round(Math.abs(ms) / 60000)
	if (min < 60) return t('gestionprojets', '{m} min', { m: min })
	const h = Math.floor(min / 60)
	if (h < 24) return t('gestionprojets', '{h} h {m}', { h, m: String(min % 60).padStart(2, '0') })
	return t('gestionprojets', '{d} j {h} h', { d: Math.floor(h / 24), h: h % 24 })
}

const at = (s) => new Date(s * 1000).toLocaleString(undefined, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

/** État des délais d'une tâche, ou null si elle n'est pas sous contrat. */
export const slaInfo = (task, nowMs = Date.now()) => {
	if (!task || !task.slaContractId) return null
	const steps = [
		{ label: t('gestionprojets', 'prise en charge'), due: task.slaResponseDue, done: task.slaRespondedAt },
		{ label: t('gestionprojets', 'résolution'), due: task.slaResolutionDue, done: task.slaResolvedAt },
	].filter((s) => s.due)
	if (!steps.length) return null
	const open = steps.find((s) => !s.done)
	if (!open) {
		const missed = steps.filter((s) => s.done > s.due)
		return missed.length
			? { level: 'missed', text: t('gestionprojets', 'Délai dépassé'), title: t('gestionprojets', 'Délai de {s} non tenu', { s: missed.map((s) => s.label).join(', ') }) }
			: { level: 'met', text: t('gestionprojets', 'Délais tenus'), title: t('gestionprojets', 'Prise en charge et résolution dans les délais du contrat') }
	}
	const left = open.due * 1000 - nowMs
	if (left < 0) {
		return { level: 'breached', text: t('gestionprojets', '{s} : {d} de retard', { s: open.label, d: duration(left) }), title: t('gestionprojets', 'Échéance de {s} : {at}', { s: open.label, at: at(open.due) }) }
	}
	return {
		level: left < 2 * 3600000 ? 'soon' : 'running',
		text: t('gestionprojets', '{s} : {d}', { s: open.label, d: duration(left) }),
		title: t('gestionprojets', 'Échéance de {s} : {at} (heures ouvrées du contrat)', { s: open.label, at: at(open.due) }),
	}
}

export default {
	name: 'SlaChip',
	props: {
		task: { type: Object, required: true },
	},
	data() {
		return { tick: now }
	},
	computed: {
		info() {
			return slaInfo(this.task, this.tick)
		},
	},
	mounted() {
		this.listener = () => { this.tick = now }
		listeners.add(this.listener)
	},
	beforeDestroy() {
		listeners.delete(this.listener)
	},
}
</script>

<style scoped>
.gp-sla {
	display: inline-flex;
	align-items: center;
	gap: 2px;
	padding: 0 6px;
	border-radius: 10px;
	font-size: 0.85em;
	white-space: nowrap;
	background: var(--color-background-dark);
}
.gp-sla--soon { background: #fff1c2; color: #7a5600; }
.gp-sla--breached, .gp-sla--missed { background: var(--color-error); color: #fff; }
.gp-sla--met { background: #d8f3dc; color: #1f6b33; }
</style>
