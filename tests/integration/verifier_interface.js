/**
 * Passe l'interface de Gestion de projets au crible : chaque vue est ouverte et toute erreur JavaScript ou requête
 * en échec est signalée. Appelé par verifier_integrations.py --ui, ou seul :
 *
 *   node tests/integration/verifier_interface.js http://localhost:8080 alice:MOT_DE_PASSE 1
 *
 * Une ligne par vue (« ✓ » ou « ✗ » suivi des erreurs) ; code de sortie 1 si une vue est en erreur.
 */
const { chromium } = require('playwright')

const [base, credentials, projectId] = process.argv.slice(2)
const [user, password] = credentials.split(/:(.*)/s)
// Requêtes dont l'échec ne dépend pas de l'application (statut, avatars, icônes de sites hors ligne)
const IGNORED = [/user_status/, /\/avatar\//, /\/bookmarks\/bookmark\/\d+\/favicon/]

;(async () => {
	const browser = await chromium.launch()
	const page = await browser.newPage({ viewport: { width: 1400, height: 900 }, locale: 'fr-FR' })
	let errors = []
	page.on('pageerror', (e) => errors.push('JS : ' + e.message))
	page.on('response', (r) => {
		const url = r.url()
		if (r.status() >= 400 && !IGNORED.some((re) => re.test(url))) errors.push(r.status() + ' ' + r.request().method() + ' ' + url.replace(base, ''))
	})
	await page.goto(base + '/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.click('button[type=submit]')
	await page.waitForURL(/apps/)

	const app = '/index.php/apps/gestionprojets'
	const views = ['overview', 'list', 'meeting', 'kanban', 'gantt', 'calendar', 'risks', 'equipment', 'automations', 'files', 'notes', 'links', 'team', 'activity', 'time', 'finance', 'workload']
	const pages = [
		['Portefeuille', app + '/'],
		['Mes tâches', app + '/s/my-tasks'],
		['Ressources', app + '/s/resources'],
		['Plan de charge', app + '/s/workload'],
		['Frise des projets', app + '/s/timeline'],
		['Météo des projets', app + '/s/weather'],
		['Absences', app + '/s/absences'],
		['Feuilles de temps', app + '/s/timesheets'],
		...views.map((v) => ['Projet : ' + v, app + '/projects/' + projectId + '/' + v]),
		['Dossier du projet (Fichiers)', null],
	]
	let failed = 0
	for (const [label, url] of pages) {
		errors = []
		if (url) {
			await page.goto(base + url)
			await page.waitForTimeout(2500)
		} else {
			// Bandeau du projet en tête de son dossier dans Fichiers
			const project = await page.evaluate(async (id) => (await fetch(OC.generateUrl('/apps/gestionprojets/api/v1/projects/' + id), { headers: { requesttoken: OC.requestToken } })).json(), projectId)
			await page.goto(base + '/index.php/apps/files/files?dir=' + encodeURIComponent(project.folderPath || '/'))
			await page.waitForTimeout(4000)
			if (project.folderPath && !(await page.locator('.gp-files-header').count())) errors.push('bandeau du projet absent')
		}
		const bad = [...new Set(errors)]
		if (bad.length) failed++
		console.log((bad.length ? '✗ ' : '✓ ') + label + (bad.length ? ' — ' + bad.join(' ; ') : ''))
	}
	await browser.close()
	process.exit(failed ? 1 : 0)
})().catch((e) => {
	console.log('✗ interface — ' + e.message)
	process.exit(1)
})
