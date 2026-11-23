import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Intégration Maps (session de l'utilisateur) : lieux de la carte du projet.
 * La carte est un dossier du dossier de projet ; son identifiant de fichier est le même pour toute l'équipe.
 */
const url = (path) => generateUrl('/apps/maps' + path)

export function addPlace(mapFolderId, { name, lat, lng, category, comment }) {
	return axios.post(url('/favorite'), { name, lat, lng, category: category || 'Projet', comment: comment || '', extensions: '', myMapId: mapFolderId }).then((r) => r.data)
}

export function deletePlace(mapFolderId, id) {
	return axios.delete(url(`/favorites/${id}`), { params: { myMapId: mapFolderId } }).then((r) => r.data)
}

/**
 * Interprète « 48.8566, 2.3522 » comme des coordonnées, sinon recherche l'adresse avec Nominatim
 * (OpenStreetMap), le service de recherche utilisé par l'application Maps.
 *
 * @return {Promise<{lat: number, lng: number, label: string}|null>}
 */
export async function locate(query) {
	const m = query.trim().match(/^(-?\d+(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d+(?:[.,]\d+)?)$/)
	if (m) {
		const lat = Number(m[1].replace(',', '.'))
		const lng = Number(m[2].replace(',', '.'))
		if (Math.abs(lat) <= 90 && Math.abs(lng) <= 180) return { lat, lng, label: '', fromCoordinates: true }
		return null
	}
	const r = await fetch('https://nominatim.openstreetmap.org/search?' + new URLSearchParams({ q: query, format: 'json', limit: '1' }), {
		headers: { Accept: 'application/json', 'Accept-Language': document.documentElement.lang || 'fr' },
	})
	if (!r.ok) throw new Error('Recherche d\'adresse indisponible')
	const [hit] = await r.json()
	return hit ? { lat: Number(hit.lat), lng: Number(hit.lon), label: hit.display_name } : null
}
