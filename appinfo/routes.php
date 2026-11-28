<?php

declare(strict_types=1);

return [
	'routes' => [
		// Pages (l'application Vue gère la navigation côté client)
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'page#project', 'url' => '/projects/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'page#task', 'url' => '/projects/{id}/tasks/{taskId}', 'verb' => 'GET', 'requirements' => ['id' => '\d+', 'taskId' => '\d+']],
		['name' => 'page#projectView', 'url' => '/projects/{id}/{view}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'page#section', 'url' => '/s/{section}', 'verb' => 'GET'],

		// Projets
		['name' => 'project#index', 'url' => '/api/v1/projects', 'verb' => 'GET'],
		['name' => 'project#create', 'url' => '/api/v1/projects', 'verb' => 'POST'],
		['name' => 'project#show', 'url' => '/api/v1/projects/{id}', 'verb' => 'GET'],
		['name' => 'project#update', 'url' => '/api/v1/projects/{id}', 'verb' => 'PUT'],
		['name' => 'project#destroy', 'url' => '/api/v1/projects/{id}', 'verb' => 'DELETE'],
		['name' => 'project#stats', 'url' => '/api/v1/projects/{id}/stats', 'verb' => 'GET'],
		['name' => 'project#duplicate', 'url' => '/api/v1/projects/{id}/duplicate', 'verb' => 'POST'],
		['name' => 'project#talk', 'url' => '/api/v1/projects/{id}/talk', 'verb' => 'POST'],
		['name' => 'project#matrix', 'url' => '/api/v1/projects/{id}/matrix', 'verb' => 'POST'],
		['name' => 'project#matrixWidget', 'url' => '/api/v1/projects/{id}/matrix/widget', 'verb' => 'POST'],
		['name' => 'project#regenerateWidget', 'url' => '/api/v1/projects/{id}/widget-token', 'verb' => 'POST'],
		['name' => 'project#form', 'url' => '/api/v1/projects/{id}/form', 'verb' => 'PUT'],
		['name' => 'project#meetings', 'url' => '/api/v1/projects/{id}/meetings', 'verb' => 'GET'],
		['name' => 'project#createMeeting', 'url' => '/api/v1/projects/{id}/meetings', 'verb' => 'POST'],
		['name' => 'project#newsFeeds', 'url' => '/api/v1/projects/{id}/news-feeds', 'verb' => 'PUT'],
		['name' => 'project#createMap', 'url' => '/api/v1/projects/{id}/map', 'verb' => 'POST'],
		['name' => 'project#unlinkMap', 'url' => '/api/v1/projects/{id}/map', 'verb' => 'DELETE'],
		['name' => 'project#places', 'url' => '/api/v1/projects/{id}/places', 'verb' => 'GET'],
		['name' => 'project#polls', 'url' => '/api/v1/projects/{id}/polls', 'verb' => 'GET'],
		['name' => 'project#bookmarks', 'url' => '/api/v1/projects/{id}/bookmarks', 'verb' => 'PUT'],
		['name' => 'credential#index', 'url' => '/api/v1/projects/{id}/credentials', 'verb' => 'GET'],
		['name' => 'credential#create', 'url' => '/api/v1/projects/{id}/credentials', 'verb' => 'POST'],
		['name' => 'credential#shares', 'url' => '/api/v1/credentials/{credentialId}/shares', 'verb' => 'PUT'],
		['name' => 'credential#destroy', 'url' => '/api/v1/credentials/{credentialId}', 'verb' => 'DELETE'],
		['name' => 'project#cospend', 'url' => '/api/v1/projects/{id}/cospend', 'verb' => 'PUT'],
		['name' => 'project#team', 'url' => '/api/v1/projects/{id}/team', 'verb' => 'GET'],
		['name' => 'project#expenses', 'url' => '/api/v1/projects/{id}/expenses', 'verb' => 'GET'],
		['name' => 'project#photos', 'url' => '/api/v1/projects/{id}/photos', 'verb' => 'PUT'],
		['name' => 'project#table', 'url' => '/api/v1/projects/{id}/table', 'verb' => 'PUT'],
		['name' => 'project#collective', 'url' => '/api/v1/projects/{id}/collective', 'verb' => 'PUT'],
		['name' => 'project#deck', 'url' => '/api/v1/projects/{id}/deck', 'verb' => 'PUT'],
		['name' => 'project#collectiveStatusPage', 'url' => '/api/v1/projects/{id}/collective/status-page', 'verb' => 'POST'],
		['name' => 'project#requests', 'url' => '/api/v1/projects/{id}/requests', 'verb' => 'GET'],
		['name' => 'project#unlinkMatrix', 'url' => '/api/v1/projects/{id}/matrix', 'verb' => 'DELETE'],
		['name' => 'project#mattermost', 'url' => '/api/v1/projects/{id}/mattermost', 'verb' => 'POST'],
		['name' => 'project#unlinkMattermost', 'url' => '/api/v1/projects/{id}/mattermost', 'verb' => 'DELETE'],
		// Commande « /projet » de Mattermost (publique, contrôlée par le jeton de la commande)
		['name' => 'mattermost#command', 'url' => '/api/v1/mattermost/command', 'verb' => 'POST'],
		['name' => 'mattermost#action', 'url' => '/api/v1/mattermost/action', 'verb' => 'POST'],
		// Comptes de messagerie (Element, Mattermost, Rocket.Chat)
		['name' => 'digest#show', 'url' => '/api/v1/me/digest', 'verb' => 'GET'],
		['name' => 'digest#save', 'url' => '/api/v1/me/digest', 'verb' => 'PUT'],
		['name' => 'digest#preview', 'url' => '/api/v1/me/digest/preview', 'verb' => 'POST'],
		['name' => 'chat_account#mine', 'url' => '/api/v1/me/chat-accounts', 'verb' => 'GET'],
		['name' => 'chat_account#saveMine', 'url' => '/api/v1/me/chat-accounts', 'verb' => 'PUT'],
		['name' => 'chat_account#index', 'url' => '/api/v1/admin/chat-accounts', 'verb' => 'GET'],
		['name' => 'chat_account#save', 'url' => '/api/v1/admin/chat-accounts/{userId}', 'verb' => 'PUT'],
		// Circuit de validation des tâches
		['name' => 'approval#decide', 'url' => '/api/v1/tasks/{taskId}/approval', 'verb' => 'POST'],
		['name' => 'approval#pending', 'url' => '/api/v1/approvals', 'verb' => 'GET'],
		// Registre des risques
		['name' => 'risk#index', 'url' => '/api/v1/projects/{id}/risks', 'verb' => 'GET'],
		['name' => 'risk#create', 'url' => '/api/v1/projects/{id}/risks', 'verb' => 'POST'],
		['name' => 'risk#update', 'url' => '/api/v1/risks/{riskId}', 'verb' => 'PUT'],
		['name' => 'risk#destroy', 'url' => '/api/v1/risks/{riskId}', 'verb' => 'DELETE'],
		['name' => 'risk#mitigationTask', 'url' => '/api/v1/risks/{riskId}/task', 'verb' => 'POST'],
		// Plannings de référence (baselines) et écarts
		['name' => 'baseline#index', 'url' => '/api/v1/projects/{id}/baselines', 'verb' => 'GET'],
		['name' => 'baseline#create', 'url' => '/api/v1/projects/{id}/baselines', 'verb' => 'POST'],
		['name' => 'baseline#reference', 'url' => '/api/v1/projects/{id}/baseline', 'verb' => 'PUT'],
		['name' => 'baseline#destroy', 'url' => '/api/v1/projects/{id}/baselines/{baselineId}', 'verb' => 'DELETE'],
		['name' => 'baseline#variance', 'url' => '/api/v1/projects/{id}/baseline/variance', 'verb' => 'GET'],
		['name' => 'project#rocketchat', 'url' => '/api/v1/projects/{id}/rocketchat', 'verb' => 'POST'],
		['name' => 'project#unlinkRocketchat', 'url' => '/api/v1/projects/{id}/rocketchat', 'verb' => 'DELETE'],
		// Commande « !projet » de Rocket.Chat (webhook sortant, contrôlé par son jeton)
		['name' => 'rocket_chat#webhook', 'url' => '/api/v1/rocketchat/webhook', 'verb' => 'POST'],
		// Bot Talk joint par webhook (Talk 20 / Nextcloud 30, sans bots d'application ; appels signés)
		['name' => 'talk#webhook', 'url' => '/api/v1/talk/webhook', 'verb' => 'POST'],
		['name' => 'project#regenerateCalendar', 'url' => '/api/v1/projects/{id}/calendar-token', 'verb' => 'POST'],
		['name' => 'project#events', 'url' => '/api/v1/projects/{id}/events', 'verb' => 'GET'],

		// Membres, recherche d'utilisateurs/groupes, étiquettes
		['name' => 'member#principals', 'url' => '/api/v1/principals', 'verb' => 'GET'],
		['name' => 'member#create', 'url' => '/api/v1/projects/{id}/members', 'verb' => 'POST'],
		['name' => 'member#update', 'url' => '/api/v1/projects/{id}/members/{memberId}', 'verb' => 'PUT'],
		['name' => 'member#destroy', 'url' => '/api/v1/projects/{id}/members/{memberId}', 'verb' => 'DELETE'],
		['name' => 'member#transfer', 'url' => '/api/v1/projects/{id}/transfer', 'verb' => 'POST'],
		['name' => 'member#createLabel', 'url' => '/api/v1/projects/{id}/labels', 'verb' => 'POST'],
		['name' => 'member#updateLabel', 'url' => '/api/v1/labels/{labelId}', 'verb' => 'PUT'],
		['name' => 'member#destroyLabel', 'url' => '/api/v1/labels/{labelId}', 'verb' => 'DELETE'],

		// Contacts (parties prenantes) et rapport par e-mail
		['name' => 'contact#search', 'url' => '/api/v1/contacts', 'verb' => 'GET'],
		['name' => 'contact#index', 'url' => '/api/v1/projects/{id}/stakeholders', 'verb' => 'GET'],
		['name' => 'contact#create', 'url' => '/api/v1/projects/{id}/stakeholders', 'verb' => 'POST'],
		['name' => 'contact#update', 'url' => '/api/v1/stakeholders/{stakeholderId}', 'verb' => 'PUT'],
		['name' => 'contact#destroy', 'url' => '/api/v1/stakeholders/{stakeholderId}', 'verb' => 'DELETE'],
		['name' => 'contact#reportRecipients', 'url' => '/api/v1/projects/{id}/report/recipients', 'verb' => 'GET'],
		['name' => 'contact#sendReport', 'url' => '/api/v1/projects/{id}/report', 'verb' => 'POST'],
		['name' => 'contact#mailAccounts', 'url' => '/api/v1/mail/accounts', 'verb' => 'GET'],

		// Tâches
		['name' => 'task#mine', 'url' => '/api/v1/my-tasks', 'verb' => 'GET'],
		['name' => 'task#index', 'url' => '/api/v1/projects/{id}/tasks', 'verb' => 'GET'],
		['name' => 'task#create', 'url' => '/api/v1/projects/{id}/tasks', 'verb' => 'POST'],
		['name' => 'review#state', 'url' => '/api/v1/projects/{id}/review', 'verb' => 'GET'],
		['name' => 'review#start', 'url' => '/api/v1/projects/{id}/review', 'verb' => 'POST'],
		['name' => 'review#update', 'url' => '/api/v1/reviews/{reviewId}', 'verb' => 'PUT'],
		['name' => 'review#cancel', 'url' => '/api/v1/reviews/{reviewId}', 'verb' => 'DELETE'],
		['name' => 'review#note', 'url' => '/api/v1/reviews/{reviewId}/notes', 'verb' => 'POST'],
		['name' => 'review#addItem', 'url' => '/api/v1/reviews/{reviewId}/items', 'verb' => 'POST'],
		['name' => 'review#removeItem', 'url' => '/api/v1/reviews/{reviewId}/items/{index}', 'verb' => 'DELETE'],
		['name' => 'review#sync', 'url' => '/api/v1/reviews/{reviewId}/sync', 'verb' => 'POST'],
		['name' => 'review#end', 'url' => '/api/v1/reviews/{reviewId}/end', 'verb' => 'POST'],
		['name' => 'saved_view#index', 'url' => '/api/v1/projects/{id}/views', 'verb' => 'GET'],
		['name' => 'saved_view#create', 'url' => '/api/v1/projects/{id}/views', 'verb' => 'POST'],
		['name' => 'saved_view#update', 'url' => '/api/v1/views/{viewId}', 'verb' => 'PUT'],
		['name' => 'saved_view#destroy', 'url' => '/api/v1/views/{viewId}', 'verb' => 'DELETE'],
		['name' => 'task#bulk', 'url' => '/api/v1/projects/{id}/tasks/bulk', 'verb' => 'POST'],
		['name' => 'task#reorder', 'url' => '/api/v1/projects/{id}/tasks/reorder', 'verb' => 'POST'],
		['name' => 'task#show', 'url' => '/api/v1/tasks/{taskId}', 'verb' => 'GET'],
		['name' => 'task#update', 'url' => '/api/v1/tasks/{taskId}', 'verb' => 'PUT'],
		['name' => 'task#destroy', 'url' => '/api/v1/tasks/{taskId}', 'verb' => 'DELETE'],
		['name' => 'task#import', 'url' => '/api/v1/projects/{id}/import', 'verb' => 'POST'],
		// Échanges de plannings : MS Project (XML), Excel (.xlsx), CSV
		['name' => 'exchange#import', 'url' => '/api/v1/projects/{id}/import/file', 'verb' => 'POST'],
		['name' => 'exchange#export', 'url' => '/api/v1/projects/{id}/export', 'verb' => 'GET'],
		['name' => 'task#tableRows', 'url' => '/api/v1/projects/{id}/table/rows', 'verb' => 'PUT'],
		['name' => 'task#deckCards', 'url' => '/api/v1/projects/{id}/deck/cards', 'verb' => 'PUT'],
		['name' => 'task#createDependency', 'url' => '/api/v1/projects/{id}/dependencies', 'verb' => 'POST'],
		['name' => 'task#updateDependency', 'url' => '/api/v1/dependencies/{depId}', 'verb' => 'PUT'],
		['name' => 'task#destroyDependency', 'url' => '/api/v1/dependencies/{depId}', 'verb' => 'DELETE'],
		['name' => 'task#createChecklistItem', 'url' => '/api/v1/tasks/{taskId}/checklist', 'verb' => 'POST'],
		['name' => 'task#updateChecklistItem', 'url' => '/api/v1/checklist/{itemId}', 'verb' => 'PUT'],
		['name' => 'task#destroyChecklistItem', 'url' => '/api/v1/checklist/{itemId}', 'verb' => 'DELETE'],

		// Pièces jointes
		['name' => 'attachment#index', 'url' => '/api/v1/projects/{id}/attachments', 'verb' => 'GET'],
		['name' => 'attachment#upload', 'url' => '/api/v1/projects/{id}/attachments/upload', 'verb' => 'POST'],
		['name' => 'attachment#link', 'url' => '/api/v1/projects/{id}/attachments/link', 'verb' => 'POST'],
		['name' => 'attachment#byFile', 'url' => '/api/v1/files/{fileId}/attachments', 'verb' => 'GET'],
		['name' => 'attachment#folderProject', 'url' => '/api/v1/files/{fileId}/project', 'verb' => 'GET'],
		['name' => 'attachment#whiteboard', 'url' => '/api/v1/projects/{id}/whiteboards', 'verb' => 'POST'],
		['name' => 'attachment#document', 'url' => '/api/v1/projects/{id}/documents', 'verb' => 'POST'],
		['name' => 'attachment#download', 'url' => '/api/v1/attachments/{id}/download', 'verb' => 'GET'],
		['name' => 'attachment#destroy', 'url' => '/api/v1/attachments/{id}', 'verb' => 'DELETE'],

		// Commentaires
		['name' => 'comment#index', 'url' => '/api/v1/tasks/{taskId}/comments', 'verb' => 'GET'],
		['name' => 'comment#create', 'url' => '/api/v1/tasks/{taskId}/comments', 'verb' => 'POST'],
		['name' => 'comment#update', 'url' => '/api/v1/tasks/{taskId}/comments/{commentId}', 'verb' => 'PUT'],
		['name' => 'comment#destroy', 'url' => '/api/v1/tasks/{taskId}/comments/{commentId}', 'verb' => 'DELETE'],

		// Suivi du temps
		['name' => 'timer#show', 'url' => '/api/v1/timer', 'verb' => 'GET'],
		['name' => 'timer#start', 'url' => '/api/v1/tasks/{taskId}/timer', 'verb' => 'POST'],
		['name' => 'timer#stop', 'url' => '/api/v1/timer/stop', 'verb' => 'POST'],
		['name' => 'time#index', 'url' => '/api/v1/projects/{id}/time-entries', 'verb' => 'GET'],
		['name' => 'time#forTask', 'url' => '/api/v1/tasks/{taskId}/time-entries', 'verb' => 'GET'],
		['name' => 'time#create', 'url' => '/api/v1/tasks/{taskId}/time-entries', 'verb' => 'POST'],
		['name' => 'time#update', 'url' => '/api/v1/time-entries/{id}', 'verb' => 'PUT'],
		['name' => 'time#destroy', 'url' => '/api/v1/time-entries/{id}', 'verb' => 'DELETE'],

		// Ressources et plan de charge
		['name' => 'resource#index', 'url' => '/api/v1/resources', 'verb' => 'GET'],
		['name' => 'resource#create', 'url' => '/api/v1/resources', 'verb' => 'POST'],
		['name' => 'resource#workload', 'url' => '/api/v1/resources/workload', 'verb' => 'GET'],
		['name' => 'resource#update', 'url' => '/api/v1/resources/{id}', 'verb' => 'PUT'],
		['name' => 'resource#destroy', 'url' => '/api/v1/resources/{id}', 'verb' => 'DELETE'],

		// Widget public de synthèse (salons Element / Matrix)
		['name' => 'widget#show', 'url' => '/widget/{token}', 'verb' => 'GET'],

		// Flux iCalendar public
		['name' => 'calendar#feed', 'url' => '/ical/{token}', 'verb' => 'GET'],

		// Administration
		['name' => 'settings#get', 'url' => '/api/v1/admin/settings', 'verb' => 'GET'],
		['name' => 'settings#testMatrix', 'url' => '/api/v1/admin/matrix/test', 'verb' => 'POST'],
		['name' => 'settings#testMattermost', 'url' => '/api/v1/admin/mattermost/test', 'verb' => 'POST'],
		['name' => 'settings#testRocketchat', 'url' => '/api/v1/admin/rocketchat/test', 'verb' => 'POST'],
		['name' => 'settings#update', 'url' => '/api/v1/admin/settings', 'verb' => 'PUT'],
	],
];
