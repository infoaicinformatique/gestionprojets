/**
 * Absences : libellés et conflits avec les dates d'une tâche.
 */
import { translate as t } from '@nextcloud/l10n'

export const ABSENCE_KINDS = [
	{ id: 'leave', label: t('gestionprojets', 'Congés'), icon: '🏖', color: '#46ba61' },
	{ id: 'training', label: t('gestionprojets', 'Formation'), icon: '🎓', color: '#0082c9' },
	{ id: 'sick', label: t('gestionprojets', 'Maladie'), icon: '🤒', color: '#e9322d' },
	{ id: 'oncall', label: t('gestionprojets', 'Astreinte'), icon: '📟', color: '#9b59b6' },
	{ id: 'other', label: t('gestionprojets', 'Autre absence'), icon: '🚫', color: '#8a8a8a' },
]

export const kindOf = (id) => ABSENCE_KINDS.find((k) => k.id === id) || ABSENCE_KINDS[4]

/**
 * Absences (hors astreintes) de ces personnes qui chevauchent la période de la tâche.
 *
 * @param {Array} absences liste du store
 * @param {string[]} userIds comptes affectés
 * @param {string|null} start début de la tâche
 * @param {string|null} end fin de la tâche
 */
export function conflicts(absences, userIds, start, end) {
	if (!start && !end) return []
	const s = start || end
	const e = end || start
	return absences.filter((a) => !a.informative && userIds.includes(a.userId) && a.startDate <= e && a.endDate >= s)
}
