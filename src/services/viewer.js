/**
 * Visionneuse de Nextcloud (application Viewer) : images, PDF, vidéos, documents Markdown (édités avec Text)…
 */
export const viewerAvailable = () => typeof window.OCA?.Viewer?.open === 'function'

export function canOpen(attachment) {
	if (!viewerAvailable() || !attachment.path) return false
	const mimes = window.OCA.Viewer.mimetypes || []
	return mimes.includes(attachment.mimetype)
}

export function openInViewer(attachment) {
	window.OCA.Viewer.open({ path: attachment.path })
}
