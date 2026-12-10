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
	const views = ['overview', 'list', 'meeting', 'kanban', 'gantt', 'calendar', 'risks', 'equipment', 'automations', 'files', 'notes', 'links', 'team', 'activity', 'time', 'finance', 'sla', 'portal', 'workload']
	const pages = [
		['Portefeuille', app + '/'],
		['Mes tâches', app + '/s/my-tasks'],
		['Ressources', app + '/s/resources'],
		['Plan de charge', app + '/s/workload'],
		['Frise des projets', app + '/s/timeline'],
		['Météo des projets', app + '/s/weather'],
		['Absences', app + '/s/absences'],
		['Feuilles de temps', app + '/s/timesheets'],
		['Stock de pièces', app + '/s/stock'],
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

	// Glisser-déposer d'un fichier de l'ordinateur directement sur une tâche (ligne de la liste, panneau de la tâche)
	errors = []
	const call = (method, path, body) => page.evaluate(async ([method, path, body]) => {
		const res = await fetch(OC.generateUrl('/apps/gestionprojets/api/v1' + path), { method, headers: { requesttoken: OC.requestToken, 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })
		return res.json().catch(() => null)
	}, [method, path, body])
	const title = 'Dépôt de fichier ' + Date.now()
	const created = await call('POST', '/projects/' + projectId + '/tasks', { title })
	const taskId = (created.task || created).id
	const dropFile = (selector, name) => page.evaluate(([selector, name]) => {
		const el = document.querySelector(selector)
		if (!el) return 'zone introuvable : ' + selector
		const dt = new DataTransfer()
		dt.items.add(new File(['contenu de ' + name], name, { type: 'text/plain' }))
		for (const type of ['dragenter', 'dragover']) el.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: dt }))
		const highlighted = el.classList.contains('gp-filedrop--over') || !!el.closest('.gp-filedrop--over')
		el.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }))
		return highlighted ? 'ok' : 'zone non mise en évidence'
	}, [selector, name])
	const attachments = async () => (await call('GET', '/projects/' + projectId + '/attachments?taskId=' + taskId)) || []
	const waitCount = async (n) => {
		for (let i = 0; i < 30; i++) {
			if ((await attachments()).length >= n) return true
			await page.waitForTimeout(300)
		}
		return false
	}
	try {
		await page.goto(base + app + '/projects/' + projectId + '/list')
		await page.waitForSelector('tr.gp-filedrop')
		const rowId = await page.evaluate((title) => {
			const row = [...document.querySelectorAll('tr.gp-filedrop')].find((r) => r.textContent.includes(title))
			if (row) row.id = 'gp-test-drop-row'
			return !!row
		}, title)
		if (!rowId) errors.push('ligne de la tâche introuvable')
		else {
			const r1 = await dropFile('#gp-test-drop-row', 'deposee-sur-la-ligne.txt')
			if (r1 !== 'ok') errors.push('ligne : ' + r1)
			if (!(await waitCount(1))) errors.push('fichier déposé sur la ligne non joint')
		}
		await page.goto(base + app + '/projects/' + projectId + '/tasks/' + taskId)
		await page.waitForSelector('.app-sidebar.gp-filedrop')
		await page.waitForTimeout(800)
		const r2 = await dropFile('.app-sidebar .app-sidebar-header', 'deposee-sur-le-panneau.txt')
		if (r2 !== 'ok') errors.push('panneau : ' + r2)
		if (!(await waitCount(2))) errors.push('fichier déposé sur le panneau non joint')
		const names = (await attachments()).map((a) => a.fileName).join(', ')
		if (!/ligne/.test(names) || !/panneau/.test(names)) errors.push('pièces jointes : ' + names)
	} catch (e) {
		errors.push(String(e.message || e).split('\n')[0])
	} finally {
		await call('DELETE', '/tasks/' + taskId)
	}
	const dropErrors = [...new Set(errors)]
	if (dropErrors.length) failed++
	console.log((dropErrors.length ? '✗ ' : '✓ ') + 'Glisser-déposer de fichiers sur une tâche' + (dropErrors.length ? ' — ' + dropErrors.join(' ; ') : ''))

	// Sélecteur « Depuis Fichiers » : un bouton de validation doit permettre de joindre la sélection
	errors = []
	const pickName = 'selecteur-' + Date.now() + '.txt'
	await page.evaluate(async (name) => {
		await fetch(OC.linkToRemote('dav') + '/files/' + encodeURIComponent(OC.getCurrentUser().uid) + '/' + name, { method: 'PUT', headers: { requesttoken: OC.requestToken }, body: 'pièce à joindre' })
	}, pickName)
	const picked = await call('POST', '/projects/' + projectId + '/tasks', { title: 'Sélecteur ' + Date.now() })
	const pickedId = (picked.task || picked).id
	try {
		await page.goto(base + app + '/projects/' + projectId + '/tasks/' + pickedId)
		await page.waitForSelector('.app-sidebar')
		await page.click('.app-sidebar-tabs >> text=Fichiers')
		await page.click('button:has-text("Depuis Fichiers")')
		await page.waitForSelector('.file-picker', { timeout: 15000 })
		await page.click('.file-picker tr:has-text("' + pickName.replace('.txt', '') + '")')
		const confirm = page.locator('.file-picker button:has-text("Joindre à la tâche")')
		if (!(await confirm.count())) errors.push('pas de bouton « Joindre à la tâche » dans le sélecteur')
		else {
			await confirm.click()
			let ok = false
			for (let i = 0; i < 20 && !ok; i++) {
				await page.waitForTimeout(300)
				ok = ((await call('GET', '/projects/' + projectId + '/attachments?taskId=' + pickedId)) || []).some((a) => a.fileName === pickName)
			}
			if (!ok) errors.push('fichier choisi non joint à la tâche')
		}
	} catch (e) {
		errors.push(String(e.message || e).split('\n')[0])
	} finally {
		await call('DELETE', '/tasks/' + pickedId)
	}
	// Le sélecteur de Nextcloud demande un aperçu pour chaque élément (dossiers compris) : ses 404 ne viennent pas de l'application
	const pickErrors = [...new Set(errors.filter((e) => !/\/core\/preview\?/.test(e)))]
	if (pickErrors.length) failed++
	console.log((pickErrors.length ? '✗ ' : '✓ ') + 'Joindre un fichier « Depuis Fichiers »' + (pickErrors.length ? ' — ' + pickErrors.join(' ; ') : ''))

	// Liste : non terminées par défaut, puis « Terminées » et « Toutes » avec le menu déroulant
	errors = []
	const stamp = Date.now()
	const openT = await call('POST', '/projects/' + projectId + '/tasks', { title: 'Encours ' + stamp })
	const doneT = await call('POST', '/projects/' + projectId + '/tasks', { title: 'Finie ' + stamp })
	const ids = [(openT.task || openT).id, (doneT.task || doneT).id]
	await call('PUT', '/tasks/' + ids[1], { status: 'done' })
	const visible = async () => page.evaluate((stamp) => [...document.querySelectorAll('tr.gp-filedrop')].map((r) => r.textContent).filter((x) => x.includes(String(stamp))).map((x) => (x.includes('Encours') ? 'open' : 'done')).sort().join(','), stamp)
	const choose = async (label) => {
		await page.click('.gp-filters__completion')
		await page.locator('.vs__dropdown-option').filter({ hasText: new RegExp('^\\s*' + label) }).first().click()
		await page.waitForTimeout(500)
	}
	try {
		await page.goto(base + app + '/projects/' + projectId + '/list')
		await page.waitForSelector('tr.gp-filedrop')
		await page.waitForTimeout(800)
		if ((await visible()) !== 'open') errors.push('par défaut : ' + (await visible() || 'rien'))
		await choose('Terminées')
		if ((await visible()) !== 'done') errors.push('« Terminées » : ' + (await visible() || 'rien'))
		await choose('Toutes les tâches')
		if ((await visible()) !== 'done,open') errors.push('« Toutes » : ' + (await visible() || 'rien'))
	} catch (e) {
		errors.push(String(e.message || e).split('\n')[0])
	} finally {
		for (const id of ids) await call('DELETE', '/tasks/' + id)
	}
	const listErrors = [...new Set(errors)]
	if (listErrors.length) failed++
	console.log((listErrors.length ? '✗ ' : '✓ ') + 'Liste : non terminées par défaut, terminées, toutes' + (listErrors.length ? ' — ' + listErrors.join(' ; ') : ''))

	// Modules du projet : un module masqué disparaît du menu, son adresse ramène à la synthèse, puis il revient
	errors = []
	const before = await call('GET', '/projects/' + projectId)
	try {
		await call('PUT', '/projects/' + projectId, { hiddenModules: ['gantt', 'finance'] })
		await page.goto(base + app + '/projects/' + projectId + '/gantt')
		await page.waitForSelector('.gp-tabs')
		await page.waitForTimeout(800)
		const tabs = await page.locator('.gp-tabs .gp-tab').allTextContents()
		if (tabs.some((x) => /Gantt|Finances/.test(x))) errors.push('modules masqués encore dans le menu')
		if (!(await page.locator('.gp-tab--active', { hasText: 'Synthèse' }).count())) errors.push('adresse d\'un module masqué : pas de retour à la synthèse')
		await call('PUT', '/projects/' + projectId, { hiddenModules: [] })
		await page.reload()
		await page.waitForSelector('.gp-tabs')
		if (!(await page.locator('.gp-tabs .gp-tab', { hasText: 'Gantt' }).count())) errors.push('module réaffiché absent du menu')
	} catch (e) {
		errors.push(String(e.message || e).split('\n')[0])
	} finally {
		await call('PUT', '/projects/' + projectId, { hiddenModules: before.hiddenModules || [] })
	}
	const modErrors = [...new Set(errors)]
	if (modErrors.length) failed++
	console.log((modErrors.length ? '✗ ' : '✓ ') + 'Modules du projet masqués puis réaffichés' + (modErrors.length ? ' — ' + modErrors.join(' ; ') : ''))

	// Tâche sans date de fin : créée telle quelle, barre ouverte dans le Gantt, « À définir » dans la liste
	errors = []
	const open = await call('POST', '/projects/' + projectId + '/tasks', { title: 'Sans fin ' + Date.now(), startDate: new Date().toISOString().slice(0, 10), endDate: null })
	const openTask = open.task || open
	try {
		if (openTask.endDate) errors.push('date de fin imposée : ' + openTask.endDate)
		await page.goto(base + app + '/projects/' + projectId + '/gantt')
		await page.waitForSelector('.gp-bar')
		if (!(await page.locator('.gp-bar--open[data-task-id="' + openTask.id + '"]').count())) errors.push('pas de barre ouverte dans le Gantt')
		await page.goto(base + app + '/projects/' + projectId + '/list')
		await page.waitForSelector('tr.gp-filedrop')
		if (!(await page.locator('tr', { hasText: openTask.title }).locator('text=À définir').count())) errors.push('« À définir » absent de la liste')
	} catch (e) {
		errors.push(String(e.message || e).split('\n')[0])
	} finally {
		await call('DELETE', '/tasks/' + openTask.id)
	}
	const openErrors = [...new Set(errors)]
	if (openErrors.length) failed++
	console.log((openErrors.length ? '✗ ' : '✓ ') + 'Tâche sans date de fin' + (openErrors.length ? ' — ' + openErrors.join(' ; ') : ''))

	// Barre latérale : dossier de projets, ranger un projet, monter / descendre, classement conservé au rechargement
	errors = []
	const savedLayout = await call('GET', '/project-layout')
	const folderName = 'Dossier test ' + Date.now()
	const navNames = () => page.locator('.app-navigation__list > .app-navigation-entry-wrapper > .app-navigation-entry .app-navigation-entry__name').allTextContents()
	// Actions à côté de « Projets » : un bouton seul, ou un menu quand il y en a plusieurs
	const captionAction = async (name) => {
		const inline = page.locator('.app-navigation-caption button[aria-label="' + name + '"]')
		if (await inline.count()) return inline.click()
		await page.locator('.app-navigation-caption .app-navigation-caption__actions button').first().click()
		await page.getByRole('menuitem', { name, exact: true }).click()
	}
	const entryActions = async (wrapper) => {
		await wrapper.locator('> .app-navigation-entry').hover()
		await wrapper.locator('> .app-navigation-entry .app-navigation-entry__actions button').first().click()
	}
	let step = 'début'
	// Second projet (temporaire) : le dossier doit avoir un élément sous lui pour pouvoir descendre
	const createdExtra = await call('POST', '/projects', { name: 'Classement ' + Date.now() })
	const extra = createdExtra && (createdExtra.project || createdExtra)
	try {
		await call('PUT', '/project-layout', { items: [] })
		await page.goto(base + app + '/')
		await page.waitForSelector('.app-navigation-caption')
		await page.waitForTimeout(1000)
		step = 'création du dossier'
		page.once('dialog', (d) => d.accept(folderName))
		await captionAction('Nouveau dossier')
		const folder = page.locator('.gp-nav-folder', { hasText: folderName })
		await folder.waitFor({ timeout: 5000 })
		step = 'rangement du projet'
		const project = await call('GET', '/projects/' + projectId)
		const projectEntry = page.locator('.app-navigation__list > .app-navigation-entry-wrapper', { hasText: project.name }).first()
		await entryActions(projectEntry)
		await page.getByRole('menuitem', { name: folderName }).click()
		await page.waitForTimeout(600)
		if (!(await folder.locator('.app-navigation-entry__name', { hasText: project.name }).count())) errors.push('projet absent du dossier')
		step = 'descente du dossier'
		// Le dossier (en tête) descend d'un cran
		const beforeNames = (await navNames()).map((x) => x.trim())
		await entryActions(folder)
		await page.getByRole('menuitem', { name: 'Descendre' }).click()
		await page.waitForTimeout(1200)
		const afterNames = (await navNames()).map((x) => x.trim())
		if (afterNames.indexOf(folderName) !== beforeNames.indexOf(folderName) + 1) errors.push('dossier non descendu : ' + afterNames.join(', '))
		step = 'rechargement'
		await page.reload()
		await page.waitForSelector('.gp-nav-folder')
		await page.waitForTimeout(800)
		const reloaded = (await navNames()).map((x) => x.trim())
		if (reloaded.join('|') !== afterNames.join('|')) errors.push('classement perdu au rechargement')
		if (!(await page.locator('.gp-nav-folder', { hasText: folderName }).locator('.app-navigation-entry__name', { hasText: project.name }).count())) errors.push('projet sorti du dossier au rechargement')
		// Dossier d'équipe : créé depuis la barre latérale, le projet y est rangé pour tout le monde
		step = 'dossier d\'équipe'
		const teamName = 'Équipe ' + Date.now()
		page.once('dialog', (d) => d.accept(teamName))
		await captionAction('Nouveau dossier d\'équipe')
		const team = page.locator('.gp-nav-folder--shared', { hasText: teamName })
		await team.waitFor({ timeout: 5000 })
		await entryActions(page.locator('.app-navigation-entry-wrapper', { hasText: project.name }).last())
		await page.getByRole('menuitem', { name: teamName + ' (équipe)' }).click()
		await page.waitForTimeout(800)
		if (!(await team.locator('.app-navigation-entry__name', { hasText: project.name }).count())) errors.push('projet absent du dossier d\'équipe')
		const sharedNow = await call('GET', '/shared-folders')
		const created = sharedNow.folders.find((f) => f.name === teamName)
		if (!created || !created.projects.includes(Number(projectId))) errors.push('dossier d\'équipe non enregistré sur le serveur')
		if (created) await call('DELETE', '/shared-folders/' + created.id)
	} catch (e) {
		errors.push(step + ' : ' + String(e.message || e).split('\n')[0])
		await page.screenshot({ path: (process.env.GP_SHOTS || '/tmp') + '/echec-dossiers.png' }).catch(() => {})
	} finally {
		await call('PUT', '/project-layout', { items: savedLayout.items || [] })
		if (extra && extra.id) await call('DELETE', '/projects/' + extra.id)
	}
	const navErrors = [...new Set(errors)]
	if (navErrors.length) failed++
	console.log((navErrors.length ? '✗ ' : '✓ ') + 'Dossiers et ordre des projets dans la barre latérale' + (navErrors.length ? ' — ' + navErrors.join(' ; ') : ''))

	await browser.close()
	process.exit(failed ? 1 : 0)
})().catch((e) => {
	console.log('✗ interface — ' + e.message)
	process.exit(1)
})
