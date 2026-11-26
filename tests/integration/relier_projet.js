/**
 * Crée les intégrations d'un projet depuis son menu ⋯, comme un utilisateur (utilisé par preparer_instance.py) :
 *
 *   node tests/integration/relier_projet.js http://localhost:8080 alice:MOT_DE_PASSE 1 '["Créer un tableau Deck du projet"]'
 *
 * Une ligne par entrée : « ✓ » et le message affiché, ou « – » si l'entrée n'est pas proposée (application absente).
 */
const { chromium } = require('playwright')

const [base, credentials, projectId, labelsJson] = process.argv.slice(2)
const [user, password] = credentials.split(/:(.*)/s)
const labels = JSON.parse(labelsJson)

;(async () => {
	const browser = await chromium.launch()
	const page = await browser.newPage({ viewport: { width: 1400, height: 900 }, locale: 'fr-FR' })
	await page.goto(base + '/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.click('button[type=submit]')
	await page.waitForURL(/apps/)
	for (const label of labels) {
		await page.goto(base + '/index.php/apps/gestionprojets/projects/' + projectId + '/overview')
		await page.waitForTimeout(3000)
		await page.locator('main button[aria-haspopup], #app-content button[aria-haspopup]').first().click()
		await page.waitForTimeout(600)
		const item = page.locator('button, a').filter({ hasText: label }).first()
		if (!(await item.count())) {
			console.log('– ' + label + ' (non proposé)')
			await page.keyboard.press('Escape')
			continue
		}
		await item.click()
		await page.waitForTimeout(8000)
		const toasts = (await page.locator('.toastify').allInnerTexts()).map((s) => s.replace(/[✖×]/g, '').replace(/\s+/g, ' ').trim())
		console.log('✓ ' + label + (toasts.length ? ' — ' + toasts.join(' | ') : ''))
	}
	await browser.close()
})().catch((e) => {
	console.log('✗ ' + e.message)
	process.exit(1)
})
