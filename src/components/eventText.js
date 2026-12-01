import { statusOf, projectStatusOf } from '../utils/constants.js'
import { formatDate } from '../utils/dates.js'

const FIELD_LABELS = {
	name: 'nom', title: 'titre', description: 'description', code: 'code', color: 'couleur', status: 'statut',
	startDate: 'début', endDate: 'fin', budget: 'budget', cospend: 'projet Cospend', priority: 'priorité', progress: 'avancement',
	estimatedHours: 'charge estimée', type: 'type', parentId: 'parent', labels: 'étiquettes', modules: 'modules affichés',
}

/**
 * Texte lisible d'un événement de la timeline du projet.
 */
export function eventText(e) {
	const d = e.details || {}
	const task = d.taskTitle ? `« ${d.taskTitle} »` : ''
	switch (e.action) {
	case 'project_created': return `a créé le projet`
	case 'project_updated': return `a modifié le projet (${(d.fields || []).map((f) => FIELD_LABELS[f] || f).join(', ')})`
	case 'project_status': return `a passé le projet au statut « ${projectStatusOf(d.status).label} »`
	case 'project_archived': return `a archivé le projet`
	case 'project_restored': return `a désarchivé le projet`
	case 'member_added': return `a ajouté ${d.memberName} à l'équipe`
	case 'member_removed': return `a retiré ${d.memberName} de l'équipe`
	case 'member_role': return `a modifié le rôle de ${d.memberName}`
	case 'owner_changed': return `a transféré la propriété à ${d.ownerName}`
	case 'report_sent': return `a envoyé un rapport d'avancement par e-mail à ${d.count} destinataire(s)`
	case 'credential_added': return `a ajouté l'accès « ${d.label} »`
	case 'map_created': return `a créé la carte du projet`
	case 'bookmarks_linked': return `a créé le dossier de signets du projet`
	case 'stakeholder_added': return `a ajouté la partie prenante ${d.name}` + (d.organization ? ` (${d.organization})` : '')
	case 'form_linked': return `a associé un formulaire de demandes au projet`
	case 'form_submission': return `a soumis la demande ${task} via le formulaire`
	case 'collective_linked': return `a associé un espace de documentation Collectives`
	case 'tasks_imported': return `a importé ${d.count} tâche(s) depuis ${d.source === 'notes' ? 'une note' : 'Deck'}`
	case 'deck_synced': return `a synchronisé le projet avec Deck`
	case 'matrix_linked': return `a associé un salon Element au projet`
	case 'mattermost_linked': return `a associé un canal Mattermost au projet`
	case 'rocketchat_linked': return `a associé un salon Rocket.Chat au projet`
	case 'approval_requested': return `a soumis ${task} à validation`
	case 'task_approved': return `a approuvé ${task}`
	case 'task_rejected': return `a refusé ${task}${d.comment ? ' : « ' + d.comment + ' »' : ''}`
	case 'risk_created': return `a identifié le risque « ${d.riskTitle || ''} »`
	case 'risk_status': return `a passé le risque « ${d.riskTitle || ''} » au statut « ${({ open: 'ouvert', mitigating: 'en traitement', occurred: 'survenu', closed: 'clos' })[d.status] || d.status} »`
	case 'risk_occurred': return `a signalé que le risque « ${d.riskTitle || ''} » est survenu`
	case 'rule_applied': return `a appliqué l'automatisation « ${d.rule || ''} » sur ${task}${d.summary ? ' : ' + d.summary : ''}`
	case 'report_signed': return `a fait signer le rapport d'intervention ${d.number || ''}` + (d.clientName ? ` par ${d.clientName}` : '') + (task ? ` (${task})` : '')
	case 'report_sent_client': return `a envoyé le rapport d'intervention ${d.number || ''} au client`
	case 'equipment_added': return `a ajouté l'équipement « ${d.name || ''} »`
	case 'review_started': return `a démarré une réunion d'équipe`
	case 'review_ended': return `a terminé la réunion d'équipe (${d.decisions || 0} décision(s), ${d.actions || 0} action(s))`
	case 'baseline_created': return `a figé le planning de référence « ${d.name || ''} »`
	case 'talk_created': return `a créé la conversation Talk du projet`
	case 'task_created': return `a créé ${d.type === 'milestone' ? 'le jalon' : d.type === 'phase' ? 'la phase' : 'la tâche'} ${task}`
	case 'task_updated': return `a modifié ${task} (${(d.fields || []).map((f) => FIELD_LABELS[f] || f).join(', ')})`
	case 'task_status': return `a passé ${task} de « ${statusOf(d.from).label} » à « ${statusOf(d.to).label} »`
	case 'task_rescheduled': return `a replanifié ${task} : ${formatDate(d.toStart)} → ${formatDate(d.toEnd)}`
		+ (d.byProject ? ` car elle attend « ${d.byTask} » (projet ${d.byProject})` : '')
		+ (d.shifted ? ` (${d.shifted} tâche(s) dépendante(s) décalée(s))` : '')
	case 'task_deleted': return `a supprimé ${task}` + (d.count > 1 ? ` et ${d.count - 1} sous-tâche(s)` : '')
	case 'task_assigned': return `a affecté ${d.resourceName} à ${task}`
	case 'comment_added': return `a commenté ${task}`
	case 'attachment_added': return `a joint « ${d.fileName} »` + (task ? ` à ${task}` : '')
	case 'attachment_removed': return `a retiré la pièce jointe « ${d.fileName} »`
	case 'time_logged': return `a saisi ${String(d.hours).replace('.', ',')} h sur ${task}`
	case 'checklist_done': return `a coché « ${d.item} » dans ${task}`
	case 'dependency_added': return `a lié ${task} à « ${d.predecessorTitle} » (${d.type})`
	default: return e.action
	}
}

export const EVENT_ICONS = {
	project_created: '🚀', project_updated: '✏️', project_status: '🏷️', project_archived: '📦', project_restored: '📤',
	member_added: '👤', member_removed: '👋', member_role: '🔑', owner_changed: '👑', talk_created: '💬', matrix_linked: '💬', mattermost_linked: '💬', rocketchat_linked: '💬', baseline_created: '📌', review_started: '🟢', rule_applied: '🤖', equipment_added: '🔧', report_signed: '✍️', report_sent_client: '📧', review_ended: '📝', approval_requested: '📝', task_approved: '👍', task_rejected: '👎', risk_created: '⚠️', risk_status: '⚠️', risk_occurred: '🔥', tasks_imported: '📥', collective_linked: '📚', form_linked: '📝', report_sent: '📧', stakeholder_added: '🤝', credential_added: '🔑', bookmarks_linked: '🔖', map_created: '🗺️', form_submission: '📝', deck_synced: '🗂️',
	task_created: '➕', task_updated: '✏️', task_status: '🔄', task_rescheduled: '📅', task_deleted: '🗑️',
	task_assigned: '🎯', comment_added: '💬', attachment_added: '📎', attachment_removed: '📎', time_logged: '⏱️',
	checklist_done: '☑️', dependency_added: '🔗',
}
