import { translate as t } from '@nextcloud/l10n'

export const WEATHERS = [
	{ id: 'sunny', icon: '☀️', label: t('gestionprojets', 'Tout va bien'), color: '#46ba61' },
	{ id: 'cloudy', icon: '⛅', label: t('gestionprojets', 'Vigilance'), color: '#eca700' },
	{ id: 'rainy', icon: '🌧️', label: t('gestionprojets', 'Difficultés'), color: '#e67e22' },
	{ id: 'stormy', icon: '⛈️', label: t('gestionprojets', 'Critique'), color: '#e9322d' },
]

export const weatherOf = (id) => WEATHERS.find((w) => w.id === id) || null
