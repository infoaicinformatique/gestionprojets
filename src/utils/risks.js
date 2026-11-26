/** Registre des risques : libellés et criticité (probabilité × impact, de 1 à 25) */
export const RISK_CATEGORIES = {
	technical: 'Technique',
	schedule: 'Délais',
	budget: 'Budget',
	resources: 'Ressources',
	quality: 'Qualité',
	external: 'Externe (fournisseur, client…)',
	legal: 'Juridique et réglementaire',
	other: 'Autre',
}
export const RISK_PROBABILITY = { 1: 'Très improbable', 2: 'Peu probable', 3: 'Possible', 4: 'Probable', 5: 'Quasi certain' }
export const RISK_IMPACT = { 1: 'Négligeable', 2: 'Mineur', 3: 'Modéré', 4: 'Majeur', 5: 'Grave' }
export const RISK_LEVELS = { low: 'Faible', medium: 'Moyenne', high: 'Élevée', critical: 'Critique' }
export const RISK_STATUSES = { open: 'Ouvert', mitigating: 'En traitement', occurred: 'Survenu (problème)', closed: 'Clos' }
export const RISK_STRATEGIES = { avoid: 'Éviter', reduce: 'Réduire', transfer: 'Transférer', accept: 'Accepter' }

export const riskLevel = (score) => (score >= 15 ? 'critical' : score >= 8 ? 'high' : score >= 4 ? 'medium' : 'low')
