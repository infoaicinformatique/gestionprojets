import { FileAction, FileType, registerFileAction } from '@nextcloud/files'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import axios from '@nextcloud/axios'

/**
 * Intégration Files :
 * - action « Joindre à un projet… » sur un fichier ;
 * - onglet « Projets » de la barre latérale : projets et tâches auxquels le fichier est joint.
 */
const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M19,3H14.82C14.4,1.84 13.3,1 12,1C10.7,1 9.6,1.84 9.18,3H5A2,2 0 0,0 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V5A2,2 0 0,0 19,3M12,3A1,1 0 0,1 13,4A1,1 0 0,1 12,5A1,1 0 0,1 11,4A1,1 0 0,1 12,3M10,17L6,13L7.41,11.58L10,14.17L16.59,7.58L18,9" /></svg>'

const dialog = () => import(/* webpackChunkName: "integrations" */ './integrations/mount.js')

registerFileAction(new FileAction({
	id: 'gestionprojets-attach',
	displayName: () => t('gestionprojets', 'Joindre à un projet…'),
	iconSvgInline: () => ICON,
	order: 40,
	enabled: (nodes) => nodes.length === 1 && nodes[0].type === FileType.File && !!nodes[0].fileid,
	async exec(node) {
		const { openProjectDialog } = await dialog()
		await openProjectDialog({
			mode: 'attach',
			heading: t('gestionprojets', 'Joindre à un projet'),
			intro: node.basename,
			fileId: node.fileid,
		})
		return null
	},
}))

// --- Onglet « Projets » de la barre latérale ---
function esc(s) {
	const d = document.createElement('div')
	d.textContent = s == null ? '' : String(s)
	return d.innerHTML
}

async function renderTab(el, fileInfo) {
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
			const { openProjectDialog } = await dialog()
			const r = await openProjectDialog({ mode: 'attach', heading: t('gestionprojets', 'Joindre à un projet'), intro: fileInfo.name, fileId: fileInfo.id })
			if (r) renderTab(el, fileInfo)
		})
	}
}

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
