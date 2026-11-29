/* Service worker de la web-app Gestion de projets (version __VERSION__).
 *
 *  - Fichiers de l'application (scripts, styles, images) : cache, mis à jour en arrière-plan.
 *  - Lectures de l'API : réseau d'abord, dernière réponse en cache si le téléphone est hors connexion.
 *  - Page de la web-app : réseau d'abord, version en cache hors connexion.
 *  - Notifications push : affichage et ouverture de l'écran concerné.
 */
const VERSION = '__VERSION__'
const MOBILE_URL = '__MOBILE_URL__'
const ICON = '__ICON__'
const STATIC_CACHE = 'gp-static-' + VERSION
const DATA_CACHE = 'gp-data-v1'

self.addEventListener('install', (event) => {
	event.waitUntil(caches.open(STATIC_CACHE).then((c) => c.addAll([ICON]).catch(() => {})).then(() => self.skipWaiting()))
})

self.addEventListener('activate', (event) => {
	event.waitUntil((async () => {
		for (const key of await caches.keys()) {
			if (key.startsWith('gp-static-') && key !== STATIC_CACHE) await caches.delete(key)
		}
		await self.clients.claim()
	})())
})

const isApi = (url) => url.pathname.includes('/apps/gestionprojets/api/') || url.pathname.includes('/ocs/v2.php/apps/notifications/')
const isStatic = (url) => /\.(js|css|svg|png|woff2?|ttf|json)$/.test(url.pathname) && !isApi(url)
const isPage = (req, url) => req.mode === 'navigate' && url.pathname.endsWith(MOBILE_URL.replace(/^.*\/apps\//, '/apps/'))

async function networkFirst(req, cacheName) {
	const cache = await caches.open(cacheName)
	try {
		const res = await fetch(req)
		if (res.ok) cache.put(req, res.clone())
		return res
	} catch (e) {
		const hit = await cache.match(req, { ignoreVary: true })
		if (hit) {
			const headers = new Headers(hit.headers)
			headers.set('X-From-Cache', '1')
			return new Response(await hit.blob(), { status: hit.status, statusText: hit.statusText, headers })
		}
		throw e
	}
}

async function staleWhileRevalidate(req) {
	const cache = await caches.open(STATIC_CACHE)
	const hit = await cache.match(req)
	const update = fetch(req).then((res) => {
		if (res.ok) cache.put(req, res.clone())
		return res
	})
	if (hit) {
		update.catch(() => {})
		return hit
	}
	return update
}

self.addEventListener('fetch', (event) => {
	const req = event.request
	if (req.method !== 'GET') return
	const url = new URL(req.url)
	if (url.origin !== self.location.origin) return
	if (isPage(req, url)) {
		event.respondWith(networkFirst(req, DATA_CACHE))
	} else if (isApi(url)) {
		event.respondWith(networkFirst(req, DATA_CACHE))
	} else if (isStatic(url) || url.pathname.includes('/avatar/') || url.pathname.includes('/core/preview')) {
		event.respondWith(staleWhileRevalidate(req))
	}
})

// Notifications push (Web Push) : {title, body, url, tag}
self.addEventListener('push', (event) => {
	let data = {}
	try {
		data = event.data ? event.data.json() : {}
	} catch (e) {
		data = { title: 'Gestion de projets', body: event.data ? event.data.text() : '' }
	}
	event.waitUntil(self.registration.showNotification(data.title || 'Gestion de projets', {
		body: data.body || '',
		icon: ICON,
		badge: ICON,
		tag: data.tag || undefined,
		data: { url: data.url || MOBILE_URL },
	}))
})

self.addEventListener('notificationclick', (event) => {
	event.notification.close()
	const target = event.notification.data?.url || MOBILE_URL
	event.waitUntil((async () => {
		const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
		for (const c of all) {
			if (c.url.includes(MOBILE_URL)) {
				await c.focus()
				c.postMessage({ type: 'navigate', url: target })
				return
			}
		}
		await self.clients.openWindow(target)
	})())
})

// Abonnement renouvelé par le navigateur : la web-app le renvoie au serveur à sa prochaine ouverture
self.addEventListener('pushsubscriptionchange', () => {})
