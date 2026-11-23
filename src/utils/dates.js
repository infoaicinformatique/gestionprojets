// Utilitaires de dates (format Y-m-d, calculs en UTC pour éviter les décalages d'heure d'été)

const DAY = 86400000

export const parseDate = (s) => {
	if (!s) return null
	const [y, m, d] = s.split('-').map(Number)
	return new Date(Date.UTC(y, m - 1, d))
}

export const formatISO = (date) => {
	if (!date) return null
	const d = date instanceof Date ? date : new Date(date)
	return d.toISOString().slice(0, 10)
}

export const toDay = (s) => Math.round(parseDate(s).getTime() / DAY)
export const fromDay = (n) => formatISO(new Date(n * DAY))
export const addDays = (s, n) => fromDay(toDay(s) + n)
export const diffDays = (a, b) => toDay(b) - toDay(a)
export const todayISO = () => {
	const now = new Date()
	return formatISO(new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())))
}
export const weekday = (s) => parseDate(s).getUTCDay()

export const formatDate = (s, opts = { day: '2-digit', month: '2-digit', year: 'numeric' }) => {
	if (!s) return ''
	return parseDate(s).toLocaleDateString('fr-FR', { ...opts, timeZone: 'UTC' })
}

export const formatShort = (s) => formatDate(s, { day: 'numeric', month: 'short' })

export const formatDateTime = (ts) => {
	if (!ts) return ''
	return new Date(ts * 1000).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' })
}

export const relativeTime = (ts) => {
	const diff = Math.round(Date.now() / 1000 - ts)
	if (diff < 60) return 'à l\'instant'
	if (diff < 3600) return `il y a ${Math.floor(diff / 60)} min`
	if (diff < 86400) return `il y a ${Math.floor(diff / 3600)} h`
	if (diff < 86400 * 7) return `il y a ${Math.floor(diff / 86400)} j`
	return formatDateTime(ts)
}

export const startOfWeek = (s) => {
	const wd = (weekday(s) + 6) % 7 // lundi = 0
	return addDays(s, -wd)
}

export const startOfMonth = (s) => s.slice(0, 8) + '01'

export const isoWeek = (s) => {
	const d = parseDate(s)
	const day = (d.getUTCDay() + 6) % 7
	d.setUTCDate(d.getUTCDate() - day + 3)
	const firstThursday = new Date(Date.UTC(d.getUTCFullYear(), 0, 4))
	return 1 + Math.round(((d - firstThursday) / DAY - 3 + ((firstThursday.getUTCDay() + 6) % 7)) / 7)
}

export const isOverdue = (task) => task.endDate && task.status !== 'done' && task.status !== 'cancelled' && task.endDate < todayISO()

export const formatHours = (h) => {
	if (h === null || h === undefined) return '–'
	const v = Math.round(h * 100) / 100
	return v.toLocaleString('fr-FR') + ' h'
}

export const formatMoney = (v, currency = 'EUR') => {
	if (v === null || v === undefined) return '–'
	try {
		return Number(v).toLocaleString('fr-FR', { style: 'currency', currency })
	} catch (e) {
		return Number(v).toLocaleString('fr-FR') + ' ' + currency
	}
}

export const formatSize = (bytes) => {
	if (!bytes) return '0 o'
	const units = ['o', 'Ko', 'Mo', 'Go', 'To']
	const i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)))
	return (bytes / Math.pow(1024, i)).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' ' + units[i]
}
