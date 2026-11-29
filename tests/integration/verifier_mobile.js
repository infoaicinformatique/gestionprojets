/**
 * Web-app mobile (/apps/gestionprojets/m) sur un téléphone simulé : manifeste, service worker, écrans, création et
 * modification d'une tâche, file hors connexion, fiche d'équipement par QR code, notification push de bout en bout
 * (abonnement, envoi chiffré aes128gcm signé VAPID, déchiffrement par un faux service push) et carte « Sur votre
 * téléphone » de la version de bureau. Appelé par verifier_integrations.py --ui, ou seul :
 *
 *   node tests/integration/verifier_mobile.js http://localhost:8080 alice:MOT_DE_PASSE 1
 *
 * Une ligne par vérification (« ✓ » ou « ✗ ») ; code de sortie 1 si l'une échoue.
 */
const crypto = require('crypto')
const http = require('http')
const { chromium } = require('playwright')

const [base, credentials, projectId] = process.argv.slice(2)
const [user, password] = credentials.split(/:(.*)/s)
const APP = base + '/index.php/apps/gestionprojets'
const IGNORED = [/user_status/, /\/avatar\//]
const PUSH_PORT = Number(process.env.PUSH_PORT || 8093)
const IPHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1'

let failed = 0
const check = async (label, fn) => {
	try {
		const detail = await fn()
		console.log('✓ ' + label + (detail ? ' — ' + detail : ''))
	} catch (e) {
		failed++
		console.log('✗ ' + label + ' — ' + String(e.message || e).slice(0, 300))
	}
}
const assert = (cond, msg) => {
	if (!cond) throw new Error(msg)
}
const b64url = (buf) => Buffer.from(buf).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
const hmac = (key, data) => crypto.createHmac('sha256', key).update(data).digest()

/** Déchiffrement RFC 8291 (aes128gcm) côté « navigateur » */
function decryptPush(body, uaEcdh, authSecret) {
	const salt = body.subarray(0, 16)
	const idlen = body[20]
	const asPublic = body.subarray(21, 21 + idlen)
	const ciphertext = body.subarray(21 + idlen)
	const secret = uaEcdh.computeSecret(asPublic)
	const uaPublic = uaEcdh.getPublicKey()
	const ikm = hmac(hmac(authSecret, secret), Buffer.concat([Buffer.from('WebPush: info\0'), uaPublic, asPublic, Buffer.from([1])]))
	const prk = hmac(salt, ikm)
	const cek = hmac(prk, Buffer.from('Content-Encoding: aes128gcm\0\x01')).subarray(0, 16)
	const nonce = hmac(prk, Buffer.from('Content-Encoding: nonce\0\x01')).subarray(0, 12)
	const decipher = crypto.createDecipheriv('aes-128-gcm', cek, nonce)
	decipher.setAuthTag(ciphertext.subarray(ciphertext.length - 16))
	let plain = Buffer.concat([decipher.update(ciphertext.subarray(0, ciphertext.length - 16)), decipher.final()])
	let end = plain.length
	while (end > 0 && plain[end - 1] === 0) end--
	assert(plain[end - 1] === 2, 'délimiteur de fin absent')
	plain = plain.subarray(0, end - 1)
	return JSON.parse(plain.toString('utf8'))
}

;(async () => {
	const browser = await chromium.launch()
	const context = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR', serviceWorkers: 'allow' })
	const page = await context.newPage()
	let errors = []
	page.on('pageerror', (e) => errors.push('JS : ' + e.message))
	page.on('response', (r) => {
		const url = r.url()
		if (r.status() >= 400 && !IGNORED.some((re) => re.test(url))) errors.push(r.status() + ' ' + r.request().method() + ' ' + url.replace(base, ''))
	})
	await page.goto(base + '/index.php/login?redirect_url=' + encodeURIComponent('/index.php/apps/gestionprojets/m'))
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.click('button[type=submit]')
	await page.waitForURL(/gestionprojets\/m/)
	await page.waitForSelector('.m-tabs')

	const api = (method, path, data) => page.evaluate(async ([method, path, data]) => {
		const res = await fetch(OC.generateUrl('/apps/gestionprojets/api/v1' + path), {
			method, headers: { requesttoken: OC.requestToken, 'Content-Type': 'application/json' }, body: data ? JSON.stringify(data) : undefined,
		})
		return { status: res.status, data: await res.json().catch(() => null) }
	}, [method, path, data])
	const cleanup = []

	await check('Manifeste de la web-app', async () => {
		const res = await context.request.get(APP + '/manifest.webmanifest')
		assert(res.ok(), 'HTTP ' + res.status())
		const m = await res.json()
		assert(m.display === 'standalone' && /\/m/.test(m.start_url) && m.icons.length >= 3, 'manifeste incomplet')
		return `${m.name}, ${m.icons.length} icônes, ${(m.shortcuts || []).length} raccourcis`
	})

	await check('Service worker', async () => {
		const res = await context.request.get(APP + '/sw.js')
		assert(res.ok() && /javascript/.test(res.headers()['content-type']), 'HTTP ' + res.status() + ' ' + res.headers()['content-type'])
		const body = await res.text()
		assert(!body.includes('__VERSION__') && body.includes("addEventListener('push'"), 'script non préparé')
		let regs = 0
		for (let i = 0; i < 20 && !regs; i++) {
			regs = await page.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length)
			if (!regs) await page.waitForTimeout(500)
		}
		assert(regs > 0, 'service worker non enregistré')
		return 'enregistré'
	})

	const screens = [['Aujourd\'hui', '#/'], ['Projets', '#/projects'], ['Projet', '#/project/' + projectId], ['Scanner', '#/scan'], ['Alertes', '#/alerts'], ['Moi', '#/me']]
	for (const [label, hash] of screens) {
		await check('Écran ' + label, async () => {
			errors = []
			await page.goto(APP + '/m' + hash)
			await page.waitForSelector('.m-page')
			await page.waitForTimeout(1500)
			const bad = [...new Set(errors)]
			assert(!bad.length, bad.join(' ; '))
		})
	}

	let taskId = null
	await check('Nouvelle tâche depuis le téléphone', async () => {
		errors = []
		await page.goto(APP + '/m#/new?project=' + projectId)
		await page.waitForSelector('.m-page input[type=text]')
		await page.fill('.m-page input[type=text]', 'Tâche mobile ' + Date.now())
		await page.click('text=Créer la tâche')
		await page.waitForURL(/#\/task\/\d+/)
		taskId = Number(page.url().match(/#\/task\/(\d+)/)[1])
		cleanup.push(taskId)
		await page.waitForSelector('.m-task-title')
		const t = (await api('GET', '/tasks/' + taskId)).data
		assert(t.assignees.some((a) => a.resource?.userId === user), 'non affectée à l\'auteur')
		assert(!errors.length, errors.join(' ; '))
		return 'tâche ' + taskId + ' créée et affectée'
	})

	await check('Statut et commentaire', async () => {
		assert(taskId, 'pas de tâche')
		await page.click('.m-segment button:has-text("En cours")')
		await page.waitForTimeout(800)
		assert((await api('GET', '/tasks/' + taskId)).data.status === 'in_progress', 'statut non enregistré')
		await page.fill('.m-inline textarea', 'Commentaire depuis le téléphone')
		await page.click('.m-inline textarea + button')
		await page.waitForTimeout(800)
		const comments = (await api('GET', '/tasks/' + taskId + '/comments')).data
		assert(comments.some((c) => c.message === 'Commentaire depuis le téléphone'), 'commentaire absent')
		return 'En cours, commentaire publié'
	})

	await check('Hors connexion : file d\'attente puis envoi', async () => {
		assert(taskId, 'pas de tâche')
		await page.waitForSelector('input[placeholder="Nouvel élément"]')
		await context.setOffline(true)
		try {
			return await offlineSteps()
		} finally {
			await context.setOffline(false)
		}
	})

	async function offlineSteps() {
		await page.fill('input[placeholder="Nouvel élément"]', 'Élément ajouté hors connexion')
		await page.click('input[placeholder="Nouvel élément"] + button')
		await page.waitForTimeout(500)
		const queued = await page.evaluate(() => JSON.parse(localStorage.getItem('gp-mobile-queue') || '[]').length)
		const chip = await page.locator('.m-head .m-chip').textContent()
		assert(queued === 1, queued + ' action(s) en file')
		assert(/hors connexion/i.test(chip), 'bandeau : ' + chip)
		await context.setOffline(false)
		let left = 1
		for (let i = 0; i < 20 && left; i++) {
			await page.waitForTimeout(500)
			left = await page.evaluate(() => JSON.parse(localStorage.getItem('gp-mobile-queue') || '[]').length)
		}
		assert(!left, 'file non envoyée')
		const t = (await api('GET', '/tasks/' + taskId)).data
		assert(t.checklistItems.some((c) => c.title === 'Élément ajouté hors connexion'), 'élément absent sur le serveur')
		return 'mis en file, envoyé au retour du réseau'
	}

	await check('Rapport d\'intervention signé au doigt', async () => {
		assert(taskId, 'pas de tâche')
		errors = []
		await page.goto(APP + '/m#/task/' + taskId + '/report')
		await page.waitForSelector('.m-sign canvas')
		await page.fill('.m-page textarea', 'Remplacement du filtre et contrôle du débit.')
		await page.click('text=Ajouter une pièce')
		await page.fill('.m-part input >> nth=0', 'Filtre G4')
		await page.fill('input[inputmode=decimal][placeholder="ex. 1,5"]', '0,5')
		await page.fill('input[autocomplete=name]', 'M. Client')
		await page.locator('.m-sign canvas').scrollIntoViewIfNeeded()
		const box = await page.locator('.m-sign canvas').boundingBox()
		await page.mouse.move(box.x + 30, box.y + 120)
		await page.mouse.down()
		for (let i = 1; i <= 12; i++) await page.mouse.move(box.x + 30 + i * 20, box.y + 120 - Math.sin(i / 2) * 50)
		await page.mouse.up()
		await page.click('text=Valider et générer le rapport')
		await page.waitForSelector('.m-report-done', { timeout: 30000 })
		const reports = (await api('GET', '/tasks/' + taskId + '/reports')).data
		assert(reports.length === 1 && reports[0].signed && reports[0].pdfUrl, 'rapport : ' + JSON.stringify(reports))
		const t = (await api('GET', '/tasks/' + taskId)).data
		assert(t.status === 'done', 'tâche ' + t.status)
		assert(!errors.length, errors.join(' ; '))
		return reports[0].number + ' signé, PDF créé, tâche terminée'
	})

	await check('Équipement par QR code', async () => {
		const e = (await api('POST', '/projects/' + projectId + '/equipments', { name: 'Pompe mobile ' + Date.now(), code: 'PMP-M', location: 'Local technique' })).data
		assert(e?.id, 'équipement non créé')
		try {
			const token = e.qrUrl.split('/').pop()
			errors = []
			await page.goto(APP + '/m#/eq/' + token)
			await page.waitForSelector('.m-eq-title')
			assert((await page.textContent('.m-eq-title')).includes('Pompe mobile'), 'fiche incorrecte')
			assert(await page.locator('text=Signaler une intervention').count(), 'bouton de signalement absent')
			const res = await context.request.get(e.qrUrl.replace(/^https?:\/\/[^/]+/, base), { headers: { 'User-Agent': IPHONE_UA }, maxRedirects: 0 })
			assert([302, 303].includes(res.status()) && /\/m#\/eq\//.test(res.headers().location || ''), 'redirection du QR code : ' + res.status() + ' ' + res.headers().location)
			assert(!errors.length, errors.join(' ; '))
			return 'fiche mobile, QR code scanné par l\'appareil photo → web-app'
		} finally {
			await api('DELETE', '/equipments/' + e.id)
		}
	})

	await check('Notification push de bout en bout', async () => {
		const state = (await api('GET', '/push')).data
		assert(state.supported && state.publicKey, 'push non pris en charge par le serveur')
		const ua = crypto.createECDH('prime256v1')
		ua.generateKeys()
		const auth = crypto.randomBytes(16)
		let received = null
		const server = http.createServer((req, res) => {
			const chunks = []
			req.on('data', (c) => chunks.push(c))
			req.on('end', () => {
				received = { headers: req.headers, body: Buffer.concat(chunks) }
				res.writeHead(201)
				res.end()
			})
		})
		await new Promise((resolve) => server.listen(PUSH_PORT, '127.0.0.1', resolve))
		const endpoint = `http://127.0.0.1:${PUSH_PORT}/push/${b64url(crypto.randomBytes(8))}`
		try {
			const sub = await api('POST', '/push/subscribe', { subscription: { endpoint, keys: { p256dh: b64url(ua.getPublicKey()), auth: b64url(auth) } } })
			assert(sub.status === 200, 'abonnement : HTTP ' + sub.status)
			const sent = await api('POST', '/push/test')
			assert(sent.data?.sent >= 1, 'envoi : ' + JSON.stringify(sent.data))
			for (let i = 0; i < 20 && !received; i++) await new Promise((r) => setTimeout(r, 200))
			assert(received, 'rien reçu par le service push')
			assert(received.headers['content-encoding'] === 'aes128gcm', 'Content-Encoding : ' + received.headers['content-encoding'])
			const vapid = (received.headers.authorization || '').match(/^vapid t=([^,]+), k=(.+)$/)
			assert(vapid && vapid[2] === state.publicKey, 'en-tête VAPID')
			const [h, p, s] = vapid[1].split('.')
			const claims = JSON.parse(Buffer.from(p, 'base64url'))
			assert(claims.aud === `http://127.0.0.1:${PUSH_PORT}` && claims.exp > Date.now() / 1000, 'jeton VAPID : ' + JSON.stringify(claims))
			const pub = crypto.createPublicKey({ key: { kty: 'EC', crv: 'P-256', x: b64url(Buffer.from(state.publicKey, 'base64url').subarray(1, 33)), y: b64url(Buffer.from(state.publicKey, 'base64url').subarray(33)) }, format: 'jwk' })
			assert(crypto.verify('sha256', Buffer.from(h + '.' + p), { key: pub, dsaEncoding: 'ieee-p1363' }, Buffer.from(s, 'base64url')), 'signature VAPID invalide')
			const msg = decryptPush(received.body, ua, auth)
			assert(msg.title && /\/m#\/me$/.test(msg.url), 'contenu : ' + JSON.stringify(msg))
			const after = (await api('POST', '/push/unsubscribe', { endpoint })).status
			assert(after === 200, 'désabonnement : HTTP ' + after)
			return `déchiffré : « ${msg.body} »`
		} finally {
			server.close()
		}
	})

	await check('Carte « Sur votre téléphone » (bureau)', async () => {
		const desk = await context.browser().newContext({ viewport: { width: 1400, height: 900 }, locale: 'fr-FR', storageState: await context.storageState() })
		const p = await desk.newPage()
		await p.goto(APP + '/')
		await p.click('text=Sur votre téléphone')
		await p.waitForSelector('.gp-mobile-card__qr svg')
		const url = await p.textContent('.gp-mobile-card a')
		await desk.close()
		assert(/\/apps\/gestionprojets\/m$/.test(url.trim()), 'adresse : ' + url)
		return 'QR code vers ' + url.trim().replace(base, '')
	})

	for (const id of cleanup) await api('DELETE', '/tasks/' + id)
	await browser.close()
	process.exit(failed ? 1 : 0)
})().catch((e) => {
	console.log('✗ web-app mobile — ' + e.message)
	process.exit(1)
})
