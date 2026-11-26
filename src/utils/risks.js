import { translate as t } from '@nextcloud/l10n'

/** Registre des risques : libellés et criticité (probabilité × impact, de 1 à 25) */
export const RISK_CATEGORIES = {
	technical: t('gestionprojets', 'Technique'),
	schedule: t('gestionprojets', 'Délais'),
	budget: t('gestionprojets', 'Budget'),
	resources: t('gestionprojets', 'Ressources'),
	quality: t('gestionprojets', 'Qualité'),
	external: t('gestionprojets', 'Externe (fournisseur, client…)'),
	legal: t('gestionprojets', 'Juridique et réglementaire'),
	other: t('gestionprojets', 'Autre'),
}
export const RISK_PROBABILITY = { 1: t('gestionprojets', 'Très improbable'), 2: t('gestionprojets', 'Peu probable'), 3: t('gestionprojets', 'Possible'), 4: t('gestionprojets', 'Probable'), 5: t('gestionprojets', 'Quasi certain') }
export const RISK_IMPACT = { 1: t('gestionprojets', 'Négligeable'), 2: t('gestionprojets', 'Mineur'), 3: t('gestionprojets', 'Modéré'), 4: t('gestionprojets', 'Majeur'), 5: t('gestionprojets', 'Grave') }
export const RISK_LEVELS = { low: t('gestionprojets', 'Faible'), medium: t('gestionprojets', 'Moyenne'), high: t('gestionprojets', 'Élevée'), critical: t('gestionprojets', 'Critique') }
export const RISK_STATUSES = { open: t('gestionprojets', 'Ouvert'), mitigating: t('gestionprojets', 'En traitement'), occurred: t('gestionprojets', 'Survenu (problème)'), closed: t('gestionprojets', 'Clos') }
export const RISK_STRATEGIES = { avoid: t('gestionprojets', 'Éviter'), reduce: t('gestionprojets', 'Réduire'), transfer: t('gestionprojets', 'Transférer'), accept: t('gestionprojets', 'Accepter') }

export const riskLevel = (score) => (score >= 15 ? 'critical' : score >= 8 ? 'high' : score >= 4 ? 'medium' : 'low')
