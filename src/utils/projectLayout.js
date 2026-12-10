/**
 * Classement personnel des projets dans la barre latérale : dossiers (un niveau) et ordre.
 *
 * L'arbre est une liste ordonnée d'éléments : { type: 'project', id },
 * { type: 'folder', id, name, open, projects: [id…] } (dossier personnel) ou { type: 'shared', id, open }
 * (place d'un dossier d'équipe, dont le contenu est commun). Les fonctions renvoient un nouvel arbre.
 */

const clone = (items) => items.map((i) => (i.type === 'folder' ? { ...i, projects: [...i.projects] } : { ...i }))

/** Projets connus de l'arbre (à la racine ou dans un dossier). */
export const placedIds = (items) => new Set(items.flatMap((i) => (i.type === 'folder' ? i.projects : i.type === 'project' ? [i.id] : [])))

/**
 * Complète l'arbre avec les projets qui n'y sont pas encore (nouveaux projets, à la suite, dans l'ordre reçu)
 * et les dossiers d'équipe absents (en tête), retire les projets qui n'existent plus et les dossiers d'équipe
 * supprimés. Un projet rangé dans un dossier d'équipe n'apparaît plus dans le classement personnel.
 *
 * shared : dossiers d'équipe [{ id, name, projects: [id…] }].
 */
export const normalize = (items, projects, shared = []) => {
	const inShared = new Set(shared.flatMap((f) => f.projects))
	const exists = new Set(projects.map((p) => p.id).filter((id) => !inShared.has(id)))
	const sharedIds = new Set(shared.map((f) => f.id))
	const out = clone(items || [])
		.map((i) => (i.type === 'folder' ? { ...i, projects: i.projects.filter((id) => exists.has(id)) } : i))
		.filter((i) => i.type === 'folder' || (i.type === 'shared' ? sharedIds.has(i.id) : exists.has(i.id)))
	const placedShared = new Set(out.filter((i) => i.type === 'shared').map((i) => i.id))
	const missing = shared.filter((f) => !placedShared.has(f.id)).map((f) => ({ type: 'shared', id: f.id, open: true }))
	out.unshift(...missing)
	const placed = placedIds(out)
	for (const p of projects) {
		if (!placed.has(p.id) && exists.has(p.id)) out.push({ type: 'project', id: p.id })
	}
	return out
}

/** Dossier contenant le projet, ou null s'il est à la racine. */
export const folderOf = (items, projectId) => items.find((i) => i.type === 'folder' && i.projects.includes(projectId)) || null

const swapVisible = (list, index, dir, visible) => {
	let j = index + dir
	while (j >= 0 && j < list.length && !visible(list[j])) j += dir
	if (j < 0 || j >= list.length) return false
	// Placé juste avant (en montant) ou juste après (en descendant) le voisin visible ; les éléments masqués restent en place
	const [el] = list.splice(index, 1)
	list.splice(j, 0, el)
	return true
}

/**
 * Monte (dir = -1) ou descend (dir = 1) un projet ou un dossier parmi ses voisins visibles.
 * key : { type: 'project', id } ou { type: 'folder', id }.
 */
export const move = (items, key, dir, visible = () => true) => {
	const out = clone(items)
	if (key.type === 'project') {
		const folder = folderOf(out, key.id)
		if (folder) {
			const idx = folder.projects.indexOf(key.id)
			swapVisible(folder.projects, idx, dir, (id) => visible({ type: 'project', id }))
			return out
		}
	}
	const idx = out.findIndex((i) => i.type === key.type && i.id === key.id)
	if (idx >= 0) swapVisible(out, idx, dir, visible)
	return out
}

/** Peut-on monter / descendre l'élément (voisin visible dans le même niveau) ? */
export const canMove = (items, key, dir, visible = () => true) => {
	let list
	let idx
	const folder = key.type === 'project' ? folderOf(items, key.id) : null
	if (folder) {
		list = folder.projects.map((id) => ({ type: 'project', id }))
		idx = folder.projects.indexOf(key.id)
	} else {
		list = items
		idx = items.findIndex((i) => i.type === key.type && i.id === key.id)
	}
	for (let j = idx + dir; j >= 0 && j < list.length; j += dir) {
		if (visible(list[j])) return true
	}
	return false
}

/** Range un projet dans un dossier (à la fin), ou à la racine si folderId est null (à la place du dossier, juste après). */
export const moveToFolder = (items, projectId, folderId) => {
	let out = clone(items)
	const from = folderOf(out, projectId)
	if ((from?.id || null) === folderId) return out
	let rootIndex = out.length
	if (from) {
		from.projects = from.projects.filter((id) => id !== projectId)
		rootIndex = out.indexOf(from) + 1
	} else {
		out = out.filter((i) => !(i.type === 'project' && i.id === projectId))
	}
	if (folderId) {
		const target = out.find((i) => i.type === 'folder' && i.id === folderId)
		if (target) {
			target.projects.push(projectId)
			target.open = true
		}
	} else {
		out.splice(Math.min(rootIndex, out.length), 0, { type: 'project', id: projectId })
	}
	return out
}

/** Nouveau dossier en tête de liste. */
export const addFolder = (items, name, id = 'f' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6)) =>
	[{ type: 'folder', id, name: name.trim(), open: true, projects: [] }, ...clone(items)]

export const renameFolder = (items, folderId, name) =>
	clone(items).map((i) => (i.type === 'folder' && i.id === folderId ? { ...i, name: name.trim() || i.name } : i))

export const setFolderOpen = (items, folderId, open, type = 'folder') =>
	clone(items).map((i) => (i.type === type && i.id === folderId ? { ...i, open } : i))

/** Supprime un dossier : ses projets reviennent à la racine, à sa place. */
export const removeFolder = (items, folderId) => {
	const out = []
	for (const i of clone(items)) {
		if (i.type === 'folder' && i.id === folderId) out.push(...i.projects.map((id) => ({ type: 'project', id })))
		else out.push(i)
	}
	return out
}
