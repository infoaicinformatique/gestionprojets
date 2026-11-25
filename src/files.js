import './publicPath.js'
import { FileAction, FileType, Header, registerFileAction, registerFileListHeaders } from '@nextcloud/files'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import axios from '@nextcloud/axios'

/**
 * Intégration Files :
 * - action « Joindre à un projet… » sur un fichier ;
 * - onglet « Projets » de la barre latérale : projets et tâches auxquels le fichier est joint ;
 * - bandeau en tête de la liste des fichiers dans le dossier d'un projet (ou d'une de ses tâches).
 */
const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M19,3H14.82C14.4,1.84 13.3,1 12,1C10.7,1 9.6,1.84 9.18,3H5A2,2 0 0,0 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V5A2,2 0 0,0 19,3M12,3A1,1 0 0,1 13,4A1,1 0 0,1 12,5A1,1 0 0,1 11,4A1,1 0 0,1 12,3M10,17L6,13L7.41,11.58L10,14.17L16.59,7.58L18,9" /></svg>'

const dialog = () => import(/* webpackChunkName: "integrations" */ './integrations/mount.js')

function attach(fileId, name) {
	return dialog().then(({ openProjectDialog }) => openProjectDialog({
		mode: 'attach',
		heading: t('gestionprojets', 'Joindre à un projet'),
		intro: name,
		fileId,
	}))
}

const ACTION = {
	id: 'gestionprojets-attach',
	order: 40,
	label: () => t('gestionprojets', 'Joindre à un projet…'),
	enabled: (nodes) => nodes.length === 1 && nodes[0].type === FileType.File && !!nodes[0].fileid,
}

// --- Onglet « Projets » de la barre latérale ---
function esc(s) {
	const d = document.createElement('div')
	d.textContent = s == null ? '' : String(s)
	return d.innerHTML
}

async function renderTab(el, file) {
	const fileInfo = tabFile(file)
	el.innerHTML = '<div class="icon-loading" style="height:40px"></div>'
	let items = []
	try {
		items = (await axios.get(generateUrl('/apps/gestionprojets/api/v1/files/{id}/attachments', { id: fileInfo.id }))).data
	} catch (e) {
		el.innerHTML = '<p style="padding:10px">' + esc(t('gestionprojets', 'Gestion de projets ne répond pas')) + '</p>'
		return
	}
	const rows = items.map((a) => '<li style="display:flex;gap:8px;align-items:center;padding:8px 4px;border-bottom:1px solid var(--color-border)">'
		+ '<span style="width:12px;height:12px;border-radius:50%;flex-shrink:0;background:' + esc(a.projectColor || '#0082c9') + '"></span>'
		+ '<a href="' + esc(a.url) + '" style="flex:1;min-width:0"><strong>' + esc((a.projectCode ? a.projectCode + ' · ' : '') + a.projectName) + '</strong>'
		+ (a.taskTitle ? '<br><span style="color:var(--color-text-maxcontrast)">' + esc(t('gestionprojets', 'Tâche : {task}', { task: a.taskTitle })) + '</span>' : '')
		+ '</a></li>').join('')
	el.innerHTML = '<div style="padding:10px">'
		+ (items.length
			? '<ul>' + rows + '</ul>'
			: '<p style="color:var(--color-text-maxcontrast)">' + esc(t('gestionprojets', 'Ce fichier n\'est joint à aucun de vos projets.')) + '</p>')
		+ (fileInfo.type === 'dir' ? '' : '<button type="button" class="gp-files-attach" style="margin-top:12px">' + esc(t('gestionprojets', 'Joindre à un projet…')) + '</button>')
		+ '</div>'
	const btn = el.querySelector('.gp-files-attach')
	if (btn) {
		btn.addEventListener('click', async () => {
			if (await attach(fileInfo.id, fileInfo.name)) renderTab(el, fileInfo)
		})
	}
}

/** Fichier vu par l'onglet, quel que soit le format (OCA.Files.Sidebar ou nœud @nextcloud/files) */
const tabFile = (f) => (f && f.fileid !== undefined ? { id: f.fileid, name: f.basename, type: f.type === FileType.Folder ? 'dir' : 'file' } : f)

function registerLegacy() {
	registerFileAction(new FileAction({
		id: ACTION.id,
		displayName: ACTION.label,
		iconSvgInline: () => ICON,
		order: ACTION.order,
		enabled: ACTION.enabled,
		async exec(node) {
			await attach(node.fileid, node.basename)
			return null
		},
	}))
	window.addEventListener('DOMContentLoaded', () => {
		const Sidebar = window.OCA?.Files?.Sidebar
		if (!Sidebar?.registerTab || !Sidebar.Tab) return
		let current = null
		Sidebar.registerTab(new Sidebar.Tab({
			id: 'gestionprojets',
			name: t('gestionprojets', 'Projets'),
			iconSvg: ICON,
			mount(el, fileInfo) { current = el; renderTab(el, fileInfo) },
			update(fileInfo) { if (current) renderTab(current, fileInfo) },
			destroy() { current = null },
			enabled(fileInfo) { return fileInfo && fileInfo.type !== 'dir' },
		}))
	})
	if (typeof registerFileListHeaders === 'function') {
		registerFileListHeaders(new Header(HEADER))
	}
}

// --- Bandeau « projet » en tête du dossier d'un projet ---
function folderProject(fileId) {
	return axios.get(generateUrl('/apps/gestionprojets/api/v1/files/{id}/project', { id: fileId }))
		.then((r) => r.data.project)
		.catch(() => null)
}

const link = (href, label) => '<a href="' + esc(href) + '" style="display:inline-flex;align-items:center;padding:4px 12px;border-radius:var(--border-radius-pill,20px);'
	+ 'background:var(--color-primary-element-light);color:var(--color-primary-element-light-text);font-weight:600">' + esc(label) + '</a>'

async function renderHeader(el, folder) {
	const fileId = folder?.fileid
	el.innerHTML = ''
	if (!fileId) return
	const p = await folderProject(fileId)
	// Le dossier a pu changer pendant la requête
	if (!p || el.dataset.folder !== String(fileId)) return
	const stats = [
		t('gestionprojets', '{progress} % terminé', { progress: p.progress }),
		n('{open} tâche ouverte', '{open} tâches ouvertes', p.open),
	]
	if (p.overdue) stats.push('⚠ ' + n('{overdue} en retard', '{overdue} en retard', p.overdue))
	const title = p.task
		? t('gestionprojets', 'Dossier de la tâche « {task} »', { task: p.task.title })
		: t('gestionprojets', 'Dossier du projet')
	const hint = p.autoAttach
		? (p.task
			? t('gestionprojets', 'Les fichiers déposés ici sont joints à la tâche.')
			: t('gestionprojets', 'Les fichiers déposés ici sont joints au projet ; dans le dossier « #n° … » d\'une tâche, à cette tâche.'))
		: ''
	el.innerHTML = '<div class="gp-files-header" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin:8px 0;padding:10px 14px;'
		+ 'border-radius:var(--border-radius-large,10px);border:1px solid var(--color-border);border-left:6px solid ' + esc(p.color || '#0082c9') + '">'
		+ '<div style="flex:1;min-width:220px">'
		+ '<div style="color:var(--color-text-maxcontrast);font-size:12px">' + esc(title) + '</div>'
		+ '<strong style="font-size:16px">' + esc((p.code ? p.code + ' · ' : '') + p.name) + '</strong>'
		+ (p.archived ? ' <span style="color:var(--color-text-maxcontrast)">(' + esc(t('gestionprojets', 'archivé')) + ')</span>' : '')
		+ '<div style="color:var(--color-text-maxcontrast)">' + esc(stats.join(' · ')) + (hint ? '<br>' + esc(hint) : '') + '</div>'
		+ '</div>'
		+ '<div style="display:flex;gap:8px;flex-wrap:wrap">'
		+ (p.task ? link(p.task.url, t('gestionprojets', 'Ouvrir la tâche')) : '')
		+ link(p.url, t('gestionprojets', 'Ouvrir le projet'))
		+ (p.talkToken ? link(generateUrl('/call/{token}', { token: p.talkToken }), t('gestionprojets', 'Discussion')) : '')
		+ '</div></div>'
}

function n(singular, plural, count) {
	return (count === 1 ? t('gestionprojets', singular, { open: count, overdue: count }) : t('gestionprojets', plural, { open: count, overdue: count }))
}

let headerEl = null
const HEADER = {
	id: 'gestionprojets-project',
	order: 5,
	enabled: (folder) => !!folder?.fileid,
	render(el, folder) {
		headerEl = el
		el.dataset.folder = String(folder?.fileid || '')
		renderHeader(el, folder)
	},
	updated(folder) {
		const el = headerEl?.isConnected ? headerEl : document.querySelector('.files-list__header-gestionprojets-project')
		if (el) {
			el.dataset.folder = String(folder?.fileid || '')
			renderHeader(el, folder)
		}
	},
}

// Nextcloud 34 et suivants : Files lit les extensions de @nextcloud/files 4 ; jusqu'à 33, celles de la version 3.
const major = parseInt(String(window.OC?.config?.version || '0').split('.')[0], 10)
if (major >= 34) {
	import(/* webpackChunkName: "files-v4" */ './files-v4.js').then(({ register }) => register({ ICON, ACTION, HEADER, attach, renderTab, tabFile }))
} else {
	registerLegacy()
}
