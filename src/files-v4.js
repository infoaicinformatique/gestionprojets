import { FileType, registerFileAction, registerFileListHeader, registerSidebarTab } from '@nextcloud/files-v4'
import { translate as t } from '@nextcloud/l10n'

/**
 * Extensions de Files pour Nextcloud 34 et suivants (@nextcloud/files 4) : mêmes action, onglet et bandeau que
 * pour les versions précédentes, déclarés au nouveau format.
 */
export function register({ ICON, ACTION, HEADER, attach, renderTab }) {
	const isFile = (node) => node?.type === FileType.File

	registerFileAction({
		id: ACTION.id,
		order: ACTION.order,
		displayName: () => ACTION.label(),
		iconSvgInline: () => ICON,
		enabled: ({ nodes }) => nodes.length === 1 && isFile(nodes[0]) && !!nodes[0].fileid,
		async exec({ nodes }) {
			await attach(nodes[0].fileid, nodes[0].basename)
			return null
		},
	})

	registerFileListHeader(HEADER)

	const tag = 'gestionprojets-files-sidebar-tab'
	registerSidebarTab({
		id: 'gestionprojets',
		displayName: t('gestionprojets', 'Projets'),
		iconSvgInline: ICON,
		order: 90,
		tagName: tag,
		enabled: ({ node }) => isFile(node),
		async onInit() {
			if (customElements.get(tag)) return
			customElements.define(tag, class extends HTMLElement {
				set node(node) {
					this._node = node
					if (node && this.isConnected) renderTab(this, node)
				}

				get node() { return this._node }

				connectedCallback() {
					if (this._node) renderTab(this, this._node)
				}
			})
		},
	})
}
