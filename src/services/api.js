import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const base = (path) => generateUrl('/apps/gestionprojets/api/v1' + path)

const unwrap = (promise) => promise.then((r) => r.data)

export const api = {
	// Projets
	listProjects: () => unwrap(axios.get(base('/projects'))),
	getProject: (id) => unwrap(axios.get(base(`/projects/${id}`))),
	createProject: (data) => unwrap(axios.post(base('/projects'), data)),
	updateProject: (id, data) => unwrap(axios.put(base(`/projects/${id}`), data)),
	deleteProject: (id) => unwrap(axios.delete(base(`/projects/${id}`))),
	duplicateProject: (id, name, shiftDays) => unwrap(axios.post(base(`/projects/${id}/duplicate`), { name, shiftDays })),
	projectStats: (id) => unwrap(axios.get(base(`/projects/${id}/stats`))),
	createTalkRoom: (id) => unwrap(axios.post(base(`/projects/${id}/talk`))),
	setupMatrix: (id, room = null) => unwrap(axios.post(base(`/projects/${id}/matrix`), room ? { room } : {})),
	setupMattermost: (id, channel = null) => unwrap(axios.post(base(`/projects/${id}/mattermost`), channel ? { channel } : {})),
	saveDigest: (data) => unwrap(axios.put(base('/me/digest'), data)),
	previewDigest: (channel) => unwrap(axios.post(base('/me/digest/preview'), { channel })),
	saveMyChatAccounts: (data) => unwrap(axios.put(base('/me/chat-accounts'), data)),
	listChatAccounts: () => unwrap(axios.get(base('/admin/chat-accounts'))),
	saveChatAccounts: (userId, data) => unwrap(axios.put(base(`/admin/chat-accounts/${encodeURIComponent(userId)}`), data)),
	decideApproval: (taskId, decision, comment = '') => unwrap(axios.post(base(`/tasks/${taskId}/approval`), { decision, comment })),
	pendingApprovals: () => unwrap(axios.get(base('/approvals'))),
	listRisks: (id) => unwrap(axios.get(base(`/projects/${id}/risks`))),
	createRisk: (id, data) => unwrap(axios.post(base(`/projects/${id}/risks`), data)),
	updateRisk: (riskId, data) => unwrap(axios.put(base(`/risks/${riskId}`), data)),
	deleteRisk: (riskId) => unwrap(axios.delete(base(`/risks/${riskId}`))),
	createRiskTask: (riskId) => unwrap(axios.post(base(`/risks/${riskId}/task`))),
	listBaselines: (id) => unwrap(axios.get(base(`/projects/${id}/baselines`))),
	createBaseline: (id, name) => unwrap(axios.post(base(`/projects/${id}/baselines`), { name })),
	setBaselineReference: (id, baselineId) => unwrap(axios.put(base(`/projects/${id}/baseline`), { baselineId })),
	deleteBaseline: (id, baselineId) => unwrap(axios.delete(base(`/projects/${id}/baselines/${baselineId}`))),
	baselineVariance: (id) => unwrap(axios.get(base(`/projects/${id}/baseline/variance`))),
	setupRocketchat: (id, room = null) => unwrap(axios.post(base(`/projects/${id}/rocketchat`), room ? { room } : {})),
	unlinkRocketchat: (id) => unwrap(axios.delete(base(`/projects/${id}/rocketchat`))),
	unlinkMattermost: (id) => unwrap(axios.delete(base(`/projects/${id}/mattermost`))),
	addMatrixWidget: (id) => unwrap(axios.post(base(`/projects/${id}/matrix/widget`))),
	regenerateWidget: (id) => unwrap(axios.post(base(`/projects/${id}/widget-token`))),
	projectRequests: (id) => unwrap(axios.get(base(`/projects/${id}/requests`))),
	collectiveStatusPage: (id) => unwrap(axios.post(base(`/projects/${id}/collective/status-page`))),
	setCollective: (id, collectiveId, path) => unwrap(axios.put(base(`/projects/${id}/collective`), { collectiveId, path })),
	searchContacts: (search) => unwrap(axios.get(base('/contacts'), { params: { search } })),
	listStakeholders: (id) => unwrap(axios.get(base(`/projects/${id}/stakeholders`))),
	addStakeholder: (id, data) => unwrap(axios.post(base(`/projects/${id}/stakeholders`), data)),
	updateStakeholder: (sid, data) => unwrap(axios.put(base(`/stakeholders/${sid}`), data)),
	deleteStakeholder: (sid) => unwrap(axios.delete(base(`/stakeholders/${sid}`))),
	reportRecipients: (id) => unwrap(axios.get(base(`/projects/${id}/report/recipients`))),
	sendReport: (id, emails, message, accountId = '') => unwrap(axios.post(base(`/projects/${id}/report`), { emails, message, accountId })),
	mailAccounts: () => unwrap(axios.get(base('/mail/accounts'))),
	createWhiteboard: (id, title, template, taskId = null) => unwrap(axios.post(base(`/projects/${id}/whiteboards`), { title, template, taskId })),
	createDocument: (id, title, template, taskId = null) => unwrap(axios.post(base(`/projects/${id}/documents`), { title, template, taskId })),
	setNewsFeeds: (id, feeds) => unwrap(axios.put(base(`/projects/${id}/news-feeds`), { feeds })),
	getMeetings: (id) => unwrap(axios.get(base(`/projects/${id}/meetings`))),
	createMeeting: (id, data) => unwrap(axios.post(base(`/projects/${id}/meetings`), data)),
	createMap: (id) => unwrap(axios.post(base(`/projects/${id}/map`))),
	unlinkMap: (id) => unwrap(axios.delete(base(`/projects/${id}/map`))),
	getPlaces: (id) => unwrap(axios.get(base(`/projects/${id}/places`))),
	getPolls: (id) => unwrap(axios.get(base(`/projects/${id}/polls`))),
	setBookmarks: (id, folderId) => unwrap(axios.put(base(`/projects/${id}/bookmarks`), { folderId })),
	listCredentials: (id) => unwrap(axios.get(base(`/projects/${id}/credentials`))),
	createCredential: (id, data) => unwrap(axios.post(base(`/projects/${id}/credentials`), data)),
	addCredentialShares: (credId, shares) => unwrap(axios.put(base(`/credentials/${credId}/shares`), { shares })),
	deleteCredential: (credId) => unwrap(axios.delete(base(`/credentials/${credId}`))),
	setCospend: (id, cospendId) => unwrap(axios.put(base(`/projects/${id}/cospend`), { cospendId })),
	getExpenses: (id) => unwrap(axios.get(base(`/projects/${id}/expenses`))),
	getTeam: (id) => unwrap(axios.get(base(`/projects/${id}/team`))),
	setPhotos: (id, album) => unwrap(axios.put(base(`/projects/${id}/photos`), { album })),
	setForm: (id, formId, hash) => unwrap(axios.put(base(`/projects/${id}/form`), { formId, hash })),
	setTable: (id, tableId) => unwrap(axios.put(base(`/projects/${id}/table`), { tableId })),
	setTableRows: (id, rows) => unwrap(axios.put(base(`/projects/${id}/table/rows`), { rows })),
	setDeckBoard: (id, boardId) => unwrap(axios.put(base(`/projects/${id}/deck`), { boardId })),
	setDeckCards: (id, cards) => unwrap(axios.put(base(`/projects/${id}/deck/cards`), { cards })),
	importPlanningFile: (id, form) => unwrap(axios.post(base(`/projects/${id}/import/file`), form)),
	importTasks: (id, tasks, source = 'deck') => unwrap(axios.post(base(`/projects/${id}/import`), { tasks, source })),
	unlinkMatrix: (id) => unwrap(axios.delete(base(`/projects/${id}/matrix`))),
	regenerateCalendar: (id) => unwrap(axios.post(base(`/projects/${id}/calendar-token`))),
	projectEvents: (id, params = {}) => unwrap(axios.get(base(`/projects/${id}/events`), { params })),

	// Membres
	searchPrincipals: (search, groups = true) => unwrap(axios.get(base('/principals'), { params: { search, groups: groups ? 1 : 0 } })),
	addMember: (id, type, principal, role) => unwrap(axios.post(base(`/projects/${id}/members`), { type, principal, role })),
	updateMember: (id, memberId, role) => unwrap(axios.put(base(`/projects/${id}/members/${memberId}`), { role })),
	removeMember: (id, memberId) => unwrap(axios.delete(base(`/projects/${id}/members/${memberId}`))),
	transferProject: (id, userId) => unwrap(axios.post(base(`/projects/${id}/transfer`), { userId })),

	// Étiquettes
	createLabel: (id, name, color) => unwrap(axios.post(base(`/projects/${id}/labels`), { name, color })),
	updateLabel: (labelId, data) => unwrap(axios.put(base(`/labels/${labelId}`), data)),
	deleteLabel: (labelId) => unwrap(axios.delete(base(`/labels/${labelId}`))),

	// Tâches
	listTasks: (projectId) => unwrap(axios.get(base(`/projects/${projectId}/tasks`))),
	myTasks: (includeDone = false) => unwrap(axios.get(base('/my-tasks'), { params: { includeDone: includeDone ? 1 : 0 } })),
	getTask: (taskId) => unwrap(axios.get(base(`/tasks/${taskId}`))),
	createTask: (projectId, data) => unwrap(axios.post(base(`/projects/${projectId}/tasks`), data)),
	updateTask: (taskId, data) => unwrap(axios.put(base(`/tasks/${taskId}`), data)),
	deleteTask: (taskId) => unwrap(axios.delete(base(`/tasks/${taskId}`))),
	reviewState: (projectId) => unwrap(axios.get(base(`/projects/${projectId}/review`))),
	startReview: (projectId, data) => unwrap(axios.post(base(`/projects/${projectId}/review`), data)),
	updateReview: (reviewId, data) => unwrap(axios.put(base(`/reviews/${reviewId}`), data)),
	cancelReview: (reviewId) => unwrap(axios.delete(base(`/reviews/${reviewId}`))),
	reviewNote: (reviewId, taskId, text) => unwrap(axios.post(base(`/reviews/${reviewId}/notes`), { taskId, text })),
	reviewAddItem: (reviewId, data) => unwrap(axios.post(base(`/reviews/${reviewId}/items`), data)),
	reviewRemoveItem: (reviewId, index) => unwrap(axios.delete(base(`/reviews/${reviewId}/items/${index}`))),
	reviewSync: (reviewId) => unwrap(axios.post(base(`/reviews/${reviewId}/sync`))),
	endReview: (reviewId, sendEmail) => unwrap(axios.post(base(`/reviews/${reviewId}/end`), { sendEmail })),
	listViews: (projectId) => unwrap(axios.get(base(`/projects/${projectId}/views`))),
	createView: (projectId, data) => unwrap(axios.post(base(`/projects/${projectId}/views`), data)),
	updateView: (viewId, data) => unwrap(axios.put(base(`/views/${viewId}`), data)),
	deleteView: (viewId) => unwrap(axios.delete(base(`/views/${viewId}`))),
	getTimer: () => unwrap(axios.get(base('/timer'))),
	startTimer: (taskId) => unwrap(axios.post(base(`/tasks/${taskId}/timer`))),
	stopTimer: (data = {}) => unwrap(axios.post(base('/timer/stop'), data)),
	bulkTasks: (projectId, taskIds, action, value = {}) => unwrap(axios.post(base(`/projects/${projectId}/tasks/bulk`), { taskIds, action, value })),
	reorderTasks: (projectId, items) => unwrap(axios.post(base(`/projects/${projectId}/tasks/reorder`), { items })),
	addDependency: (projectId, data) => unwrap(axios.post(base(`/projects/${projectId}/dependencies`), data)),
	updateDependency: (depId, data) => unwrap(axios.put(base(`/dependencies/${depId}`), data)),
	deleteDependency: (depId) => unwrap(axios.delete(base(`/dependencies/${depId}`))),
	addChecklistItem: (taskId, title) => unwrap(axios.post(base(`/tasks/${taskId}/checklist`), { title })),
	updateChecklistItem: (itemId, data) => unwrap(axios.put(base(`/checklist/${itemId}`), data)),
	deleteChecklistItem: (itemId) => unwrap(axios.delete(base(`/checklist/${itemId}`))),

	// Pièces jointes
	listAttachments: (projectId, taskId = null) => unwrap(axios.get(base(`/projects/${projectId}/attachments`), { params: taskId ? { taskId } : {} })),
	uploadAttachments: (projectId, taskId, files, onProgress) => {
		const form = new FormData()
		for (const f of files) {
			form.append('file[]', f)
		}
		return unwrap(axios.post(base(`/projects/${projectId}/attachments/upload`) + (taskId ? `?taskId=${taskId}` : ''), form, {
			headers: { 'Content-Type': 'multipart/form-data' },
			onUploadProgress: onProgress,
		}))
	},
	linkAttachment: (projectId, taskId, path) => unwrap(axios.post(base(`/projects/${projectId}/attachments/link`), { taskId, path })),
	deleteAttachment: (id, deleteFile = false) => unwrap(axios.delete(base(`/attachments/${id}`), { params: { deleteFile: deleteFile ? 1 : 0 } })),

	// Commentaires
	listComments: (taskId) => unwrap(axios.get(base(`/tasks/${taskId}/comments`))),
	addComment: (taskId, message) => unwrap(axios.post(base(`/tasks/${taskId}/comments`), { message })),
	updateComment: (taskId, commentId, message) => unwrap(axios.put(base(`/tasks/${taskId}/comments/${commentId}`), { message })),
	deleteComment: (taskId, commentId) => unwrap(axios.delete(base(`/tasks/${taskId}/comments/${commentId}`))),

	// Temps
	projectTimeEntries: (projectId, params = {}) => unwrap(axios.get(base(`/projects/${projectId}/time-entries`), { params })),
	taskTimeEntries: (taskId) => unwrap(axios.get(base(`/tasks/${taskId}/time-entries`))),
	addTimeEntry: (taskId, data) => unwrap(axios.post(base(`/tasks/${taskId}/time-entries`), data)),
	updateTimeEntry: (id, data) => unwrap(axios.put(base(`/time-entries/${id}`), data)),
	deleteTimeEntry: (id) => unwrap(axios.delete(base(`/time-entries/${id}`))),

	// Ressources
	listResources: () => unwrap(axios.get(base('/resources'))),
	createResource: (data) => unwrap(axios.post(base('/resources'), data)),
	updateResource: (id, data) => unwrap(axios.put(base(`/resources/${id}`), data)),
	deleteResource: (id) => unwrap(axios.delete(base(`/resources/${id}`))),
	workload: (from, to, projectId = null) => unwrap(axios.get(base('/resources/workload'), { params: projectId ? { from, to, projectId } : { from, to } })),

	// Administration
	getAdminSettings: () => unwrap(axios.get(base('/admin/settings'))),
	testMatrix: () => unwrap(axios.post(base('/admin/matrix/test'))),
	testMattermost: () => unwrap(axios.post(base('/admin/mattermost/test'))),
	testRocketchat: () => unwrap(axios.post(base('/admin/rocketchat/test'))),
	saveAdminSettings: (data) => unwrap(axios.put(base('/admin/settings'), data)),
}

export const errorMessage = (e, fallback = 'Une erreur est survenue') => e?.response?.data?.message || fallback
