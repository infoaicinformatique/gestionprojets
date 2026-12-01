<template>
	<NcSettingsSection :name="t('gestionprojets', 'Gestion de projets')"
		:description="t('gestionprojets', 'Configuration globale de l\'application de gestion de projets.')">
		<div class="gp-admin">
			<h3>{{ t('gestionprojets', 'Droits') }}</h3>
			<NcSelect v-model="settings.creator_groups"
				:options="groups"
				:multiple="true"
				label="displayName"
				:reduce="(g) => g.id"
				:input-label="t('gestionprojets', 'Groupes autorisés à créer des projets et à gérer les ressources')"
				:placeholder="t('gestionprojets', 'Tous les utilisateurs')" />
			<p class="gp-hint">
				{{ t('gestionprojets', 'Laisser vide pour autoriser tous les utilisateurs. Les groupes LDAP/AD apparaissent ici comme les autres groupes.') }}
			</p>

			<h3>{{ t('gestionprojets', 'Feuilles de temps et budget') }}</h3>
			<NcSelect v-model="settings.timesheet_approvers"
				:options="groups"
				:multiple="true"
				label="displayName"
				:reduce="(g) => g.id"
				:input-label="t('gestionprojets', 'Groupes qui valident les feuilles de temps')"
				:placeholder="t('gestionprojets', 'Administrateurs uniquement')" />
			<p class="gp-hint">
				{{ t('gestionprojets', 'Chacun soumet sa semaine dans « Feuilles de temps » ; une semaine soumise ou validée ne peut plus être modifiée.') }}
			</p>
			<NcSelect v-model="settings.stock_managers"
				:options="groups"
				:multiple="true"
				label="displayName"
				:reduce="(g) => g.id"
				:input-label="t('gestionprojets', 'Groupes qui gèrent le stock de pièces')"
				:placeholder="t('gestionprojets', 'Ceux qui peuvent créer des projets')" />
			<NcCheckboxRadioSwitch :checked.sync="settings.timesheet_reminders">
				{{ t('gestionprojets', 'Relancer le lundi les personnes qui n\'ont pas soumis la semaine précédente') }}
			</NcCheckboxRadioSwitch>
			<label class="gp-admin__row">
				{{ t('gestionprojets', 'Seuils d\'alerte de consommation du budget (%, séparés par des virgules)') }}
				<input :value="(settings.budget_alert_thresholds || []).join(', ')"
					type="text"
					@change="settings.budget_alert_thresholds = $event.target.value.split(',').map((x) => parseInt(x, 10)).filter((x) => x > 0 && x <= 500)">
			</label>

			<h3>{{ t('gestionprojets', 'Fichiers') }}</h3>
			<NcCheckboxRadioSwitch :checked.sync="settings.create_folder">
				{{ t('gestionprojets', 'Créer automatiquement un dossier pour chaque projet') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.share_folder" :disabled="!settings.create_folder">
				{{ t('gestionprojets', 'Partager automatiquement le dossier avec les membres du projet') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.files_auto_attach" :disabled="!settings.create_folder">
				{{ t('gestionprojets', 'Joindre automatiquement au projet les fichiers déposés dans son dossier (à la tâche dans le sous-dossier « #n° … » d\'une tâche)') }}
			</NcCheckboxRadioSwitch>
			<NcTextField :value.sync="settings.folder_root"
				:label="t('gestionprojets', 'Dossier racine des projets (dans l\'espace du créateur)')"
				:disabled="!settings.create_folder" />

			<h3>{{ t('gestionprojets', 'Planification') }}</h3>
			<div class="gp-admin__row">
				<label>
					{{ t('gestionprojets', 'Heures de travail par jour') }}
					<input v-model.number="settings.hours_per_day"
						type="number"
						min="1"
						max="24"
						step="0.5">
				</label>
				<label>
					{{ t('gestionprojets', 'Rappel d\'échéance (jours avant)') }}
					<input v-model.number="settings.reminder_days"
						type="number"
						min="0"
						max="30">
				</label>
				<label>
					{{ t('gestionprojets', 'Devise') }}
					<input v-model="settings.currency" type="text" maxlength="3">
				</label>
				<label>
					{{ t('gestionprojets', 'Heure du récapitulatif hebdomadaire') }}
					<input v-model.number="settings.weekly_digest_hour"
						type="number"
						min="0"
						max="23"
						:disabled="!settings.weekly_digest">
				</label>
			</div>
			<NcCheckboxRadioSwitch :checked.sync="settings.weather_report">
				{{ t('gestionprojets', 'Météo des projets : synthèse hebdomadaire envoyée par e-mail (rappel la veille aux responsables sans météo)') }}
			</NcCheckboxRadioSwitch>
			<div v-if="settings.weather_report" class="gp-admin__row">
				<label>
					{{ t('gestionprojets', 'Jour d\'envoi') }}
					<select v-model.number="settings.weather_report_day">
						<option v-for="(d, i) in weekDays" :key="i" :value="i + 1">{{ d }}</option>
					</select>
				</label>
				<label>
					{{ t('gestionprojets', 'Heure') }}
					<input v-model.number="settings.weather_report_hour" type="number" min="0" max="23">
				</label>
				<label style="flex: 1 1 100%">
					{{ t('gestionprojets', 'Destinataires (direction) : group:direction, user:alice ou adresses e-mail, séparés par des virgules') }}
					<input :value="(settings.weather_report_recipients || []).join(', ')"
						type="text"
						@change="settings.weather_report_recipients = $event.target.value.split(',').map((x) => x.trim()).filter(Boolean)">
				</label>
				<div>
					<NcButton :disabled="sendingWeather" @click="sendWeather">
						{{ t('gestionprojets', 'Envoyer la synthèse maintenant') }}
					</NcButton>
				</div>
			</div>
			<NcCheckboxRadioSwitch :checked.sync="settings.weekly_digest">
				{{ t('gestionprojets', 'Récapitulatif hebdomadaire personnel (chacun choisit le jour et le canal dans ses paramètres personnels)') }}
			</NcCheckboxRadioSwitch>
			<p>{{ t('gestionprojets', 'Jours ouvrés') }}</p>
			<div class="gp-admin__days">
				<NcCheckboxRadioSwitch v-for="d in days"
					:key="d.id"
					:checked="settings.working_days.includes(d.id)"
					@update:checked="toggleDay(d.id, $event)">
					{{ d.label }}
				</NcCheckboxRadioSwitch>
			</div>

			<h3>{{ t('gestionprojets', 'Intégrations') }}</h3>
			<NcCheckboxRadioSwitch :checked.sync="settings.calendar_integration">
				{{ t('gestionprojets', 'Agenda : publier un agenda CalDAV par projet pour ses membres (modifiable par glisser-déposer)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.tasks_integration" :disabled="!settings.calendar_integration">
				{{ t('gestionprojets', 'Tâches : publier aussi une liste de tâches CalDAV par projet (application Tâches, modifiable)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.tasks_my_list" :disabled="!settings.calendar_integration || !settings.tasks_integration">
				{{ t('gestionprojets', 'Liste « Mes tâches de projet » : les tâches affectées à chacun, tous projets confondus') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.text_integration">
				{{ t('gestionprojets', 'Text : éditeur riche des descriptions et documents de projet à partir de modèles') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.analytics_integration">
				{{ t('gestionprojets', 'Analytics : source de données « Gestion de projets » (portefeuille, tâches, temps, dépenses, étiquettes)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.recognize_integration">
				{{ t('gestionprojets', 'Recognize : étiquettes détectées sur les images du projet et filtre par étiquette') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.news_integration">
				{{ t('gestionprojets', 'News : veille du projet (flux suivis par l\'équipe dans News)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.meetings_integration">
				{{ t('gestionprojets', 'Agenda : réunions du projet planifiées dans l\'agenda de l\'organisateur, invitations à l\'équipe') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.contacts_addressbook">
				{{ t('gestionprojets', 'Contacts : carnet d\'adresses CardDAV par projet (parties prenantes)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-if="settings.contacts_addressbook" :checked.sync="settings.contacts_addressbook_team" class="gp-indent">
				{{ t('gestionprojets', 'Y ajouter l\'équipe du projet (les comptes figurent déjà dans le carnet « Comptes » : doublons dans Contacts)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.whiteboard_integration">
				{{ t('gestionprojets', 'Whiteboard : tableaux blancs du projet (brainstorming, rétrospective, Kanban et frise générés à partir des tâches)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.maps_integration">
				{{ t('gestionprojets', 'Maps : carte du projet partagée avec l\'équipe (lieux du projet)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.polls_integration">
				{{ t('gestionprojets', 'Polls : sondages du projet (dates de réunion, décisions)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.bookmarks_integration">
				{{ t('gestionprojets', 'Bookmarks : dossier de liens du projet partagé avec l\'équipe') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.passwords_integration">
				{{ t('gestionprojets', 'Passwords : accès du projet partagés avec l\'équipe (HTTPS requis)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.cospend_integration">
				{{ t('gestionprojets', 'Cospend : dépenses du projet ajoutées au coût et au budget, saisie depuis les tâches') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.photos_integration">
				{{ t('gestionprojets', 'Photos : album collaboratif du projet partagé avec l\'équipe') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.photos_auto_album" :disabled="!settings.photos_integration">
				{{ t('gestionprojets', 'Tenir l\'album à jour : nouvelles images et vidéos du dossier, collaborateurs suivant l\'équipe') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.notes_integration">
				{{ t('gestionprojets', 'Notes : onglet Notes du projet et conversion des actions en tâches') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.notes_checkbox_sync">
				{{ t('gestionprojets', 'Cases à cocher synchronisées : cocher une action liée à une tâche (Notes, Collectives, documents) termine la tâche, et inversement') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.deck_integration">
				{{ t('gestionprojets', 'Deck : import de tableaux et synchronisation des projets vers Deck') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.deck_two_way" :disabled="!settings.deck_integration">
				{{ t('gestionprojets', 'Synchronisation dans les deux sens : les modifications des cartes Deck sont reportées sur les tâches, et inversement') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.forms_integration">
				{{ t('gestionprojets', 'Formulaires : formulaire de demandes par projet, chaque réponse crée une tâche') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.forms_followup" :disabled="!settings.forms_integration">
				{{ t('gestionprojets', 'Prévenir la personne qui a fait la demande quand elle est prise en charge, traitée ou annulée (notification, ou e-mail si elle a indiqué son adresse)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.tables_integration">
				{{ t('gestionprojets', 'Tables : table de suivi des tâches synchronisée pour le reporting') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.tables_two_way" :disabled="!settings.tables_integration">
				{{ t('gestionprojets', 'Synchronisation dans les deux sens : les lignes modifiées ou ajoutées dans la table mettent à jour les tâches, et inversement') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch :checked.sync="settings.collectives_integration">
				{{ t('gestionprojets', 'Collectives : espace de documentation par projet, partagé avec l\'équipe') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.collectives_status_page" :disabled="!settings.collectives_integration">
				{{ t('gestionprojets', 'Page « Suivi du projet » tenue à jour dans le collectif (avancement, retards, échéances, jalons)') }}
			</NcCheckboxRadioSwitch>
			<NcTextField v-if="settings.collectives_integration"
				:value="settings.collectives_pages.join(', ')"
				:label="t('gestionprojets', 'Pages créées dans chaque nouvel espace (séparées par des virgules)')"
				@update:value="settings.collectives_pages = $event.split(',').map((s) => s.trim()).filter(Boolean)" />
			<NcCheckboxRadioSwitch :checked.sync="settings.enable_talk">
				{{ t('gestionprojets', 'Permettre la création d\'une conversation Talk par projet') }}
			</NcCheckboxRadioSwitch>
			<template v-if="settings.enable_talk">
				<NcCheckboxRadioSwitch :checked.sync="settings.talk_bot">
					{{ t('gestionprojets', 'Publier les événements des projets dans leur conversation Talk (bot « Gestion de projets »)') }}
				</NcCheckboxRadioSwitch>
				<div v-if="settings.talk_bot" class="gp-admin__days">
					<NcCheckboxRadioSwitch v-for="ev in matrixEvents"
						:key="'talk-' + ev.id"
						:checked="settings.talk_events.includes(ev.id)"
						@update:checked="toggleTalkEvent(ev.id, $event)">
						{{ ev.label }}
					</NcCheckboxRadioSwitch>
				</div>
				<NcCheckboxRadioSwitch v-if="settings.talk_bot" :checked.sync="settings.talk_digest">
					{{ t('gestionprojets', 'Point du matin dans la conversation (jours ouvrés) : retards et échéances du jour et du lendemain') }}
				</NcCheckboxRadioSwitch>
				<NcTextField v-if="settings.talk_bot && settings.talk_digest"
					class="gp-indent"
					type="number"
					:value="String(settings.talk_digest_hour)"
					:label="t('gestionprojets', 'Heure du point du matin (0 à 23, heure du serveur)')"
					@update:value="settings.talk_digest_hour = Math.max(0, Math.min(23, parseInt($event, 10) || 0))" />
			</template>
			<NcCheckboxRadioSwitch :checked.sync="settings.mail_account_reports">
				{{ t('gestionprojets', 'Mail : proposer d\'envoyer les rapports depuis le compte de l\'application Mail de l\'utilisateur (son adresse, copie dans ses éléments envoyés)') }}
			</NcCheckboxRadioSwitch>

			<h3>{{ t('gestionprojets', 'Element / Matrix') }}</h3>
			<p class="gp-hint">
				{{ t('gestionprojets', 'Un compte « bot » Matrix crée un salon par projet, y invite les membres et y publie les événements choisis. Les salons s\'ouvrent dans l\'application Element de Nextcloud si elle est installée.') }}
			</p>
			<NcCheckboxRadioSwitch :checked.sync="settings.matrix_enabled">
				{{ t('gestionprojets', 'Activer l\'intégration Element / Matrix') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-if="settings.matrix_enabled" class="gp-indent" :checked.sync="settings.matrix_digest">
				{{ t('gestionprojets', 'Point du matin dans le salon Element du projet (jours ouvrés, même heure que pour Talk) : retards et échéances du jour et du lendemain') }}
			</NcCheckboxRadioSwitch>
			<template v-if="settings.matrix_enabled">
				<NcTextField :value.sync="settings.matrix_homeserver"
					:label="t('gestionprojets', 'URL du serveur Matrix (ex. https://matrix.exemple.fr)')" />
				<NcPasswordField :value.sync="matrixToken"
					:label="settings.matrix_token_set ? t('gestionprojets', 'Jeton d\'accès du bot (déjà enregistré — laisser vide pour le conserver)') : t('gestionprojets', 'Jeton d\'accès du bot')" />
				<NcTextField :value.sync="settings.matrix_user_template"
					:label="t('gestionprojets', 'Identifiant Matrix des utilisateurs ({uid} = identifiant Nextcloud)')" />
				<NcTextField :value.sync="settings.matrix_element_url"
					:label="t('gestionprojets', 'URL Element externe (facultatif, si l\'app Element n\'est pas installée)')" />
				<NcCheckboxRadioSwitch :checked.sync="settings.matrix_widget">
					{{ t('gestionprojets', 'Épingler un widget de synthèse du projet (lecture seule) dans les salons') }}
				</NcCheckboxRadioSwitch>
				<p class="gp-hint">
					{{ t('gestionprojets', 'Le widget est accessible par un lien secret propre à chaque projet (avancement, jalons, échéances, tâches terminées) afin de s\'afficher dans Element quel que soit son domaine. Il ne montre ni description, ni commentaire, ni fichier.') }}
				</p>
				<p>{{ t('gestionprojets', 'Événements publiés dans les salons') }}</p>
				<div class="gp-admin__days">
					<NcCheckboxRadioSwitch v-for="ev in matrixEvents"
						:key="ev.id"
						:checked="settings.matrix_events.includes(ev.id)"
						@update:checked="toggleEvent(ev.id, $event)">
						{{ ev.label }}
					</NcCheckboxRadioSwitch>
				</div>
				<div class="gp-admin__row">
					<NcButton :disabled="testing" @click="testMatrix">
						{{ t('gestionprojets', 'Tester la connexion') }}
					</NcButton>
					<span v-if="testResult" :class="testResult.ok ? 'gp-ok' : 'gp-ko'">{{ testResult.text }}</span>
				</div>
			</template>

			<h3>{{ t('gestionprojets', 'Mattermost') }}</h3>
			<p class="gp-hint">
				{{ t('gestionprojets', 'Un compte bot Mattermost crée un canal privé par projet dans l\'équipe choisie, y ajoute les membres (même identifiant ou même adresse e-mail que dans Nextcloud) et y publie les événements choisis. Créez le bot dans Mattermost (Console système → Intégrations → Comptes bot), ajoutez-le à l\'équipe, puis collez ici le jeton d\'accès du bot. Pour qu\'il ajoute aussi à l\'équipe les membres qui n\'en font pas partie, donnez-lui le rôle « Administrateur système ».') }}
			</p>
			<NcCheckboxRadioSwitch :checked.sync="settings.mattermost_enabled">
				{{ t('gestionprojets', 'Activer l\'intégration Mattermost') }}
			</NcCheckboxRadioSwitch>
			<template v-if="settings.mattermost_enabled">
				<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.mattermost_digest">
					{{ t('gestionprojets', 'Point du matin dans le canal Mattermost du projet (jours ouvrés, même heure que pour Talk)') }}
				</NcCheckboxRadioSwitch>
				<NcTextField :value.sync="settings.mattermost_url"
					:label="t('gestionprojets', 'Adresse du serveur Mattermost (ex. https://chat.exemple.fr)')" />
				<NcTextField :value.sync="settings.mattermost_team"
					:label="t('gestionprojets', 'Équipe où créer les canaux (nom figurant dans les adresses, ex. palmbeach)')" />
				<NcPasswordField :value.sync="mattermostToken"
					:label="settings.mattermost_token_set ? t('gestionprojets', 'Jeton d\'accès du bot (déjà enregistré — laisser vide pour le conserver)') : t('gestionprojets', 'Jeton d\'accès du bot')" />
				<p>{{ t('gestionprojets', 'Événements publiés dans les canaux') }}</p>
				<div class="gp-admin__days">
					<NcCheckboxRadioSwitch v-for="ev in matrixEvents"
						:key="'mm-' + ev.id"
						:checked="settings.mattermost_events.includes(ev.id)"
						@update:checked="toggleList('mattermost_events', ev.id, $event)">
						{{ ev.label }}
					</NcCheckboxRadioSwitch>
				</div>
				<p class="gp-hint">
					{{ t('gestionprojets', 'Commande « /projet » (facultatif) : dans Mattermost, Intégrations → Commandes slash → Ajouter, mot-clé « projet », méthode POST, adresse ci-dessous ; collez ensuite le jeton généré par Mattermost.') }}
				</p>
				<NcTextField :value="commandUrl" :label="t('gestionprojets', 'Adresse de la commande (à copier dans Mattermost)')" readonly />
				<NcPasswordField :value.sync="mattermostCommandToken"
					:label="settings.mattermost_command_token_set ? t('gestionprojets', 'Jeton de la commande /projet (déjà enregistré — laisser vide pour le conserver)') : t('gestionprojets', 'Jeton de la commande /projet')" />
				<div class="gp-admin__row">
					<NcButton :disabled="testing" @click="testMattermost">
						{{ t('gestionprojets', 'Tester la connexion') }}
					</NcButton>
					<span v-if="mattermostResult" :class="mattermostResult.ok ? 'gp-ok' : 'gp-ko'">{{ mattermostResult.text }}</span>
				</div>
			</template>

			<h3>{{ t('gestionprojets', 'Rocket.Chat') }}</h3>
			<p class="gp-hint">
				{{ t('gestionprojets', 'Un compte bot Rocket.Chat crée un salon privé par projet, y invite les membres (même identifiant ou même adresse e-mail que dans Nextcloud) et y publie les événements choisis. Créez le compte dans Rocket.Chat (Administration → Utilisateurs, rôle « bot »), puis, connecté avec ce compte, créez un jeton d\'accès personnel (Mon compte → Jetons d\'accès personnels) : collez ici le jeton et l\'identifiant affichés.') }}
			</p>
			<NcCheckboxRadioSwitch :checked.sync="settings.rocketchat_enabled">
				{{ t('gestionprojets', 'Activer l\'intégration Rocket.Chat') }}
			</NcCheckboxRadioSwitch>
			<template v-if="settings.rocketchat_enabled">
				<NcCheckboxRadioSwitch class="gp-indent" :checked.sync="settings.rocketchat_digest">
					{{ t('gestionprojets', 'Point du matin dans le salon Rocket.Chat du projet (jours ouvrés, même heure que pour Talk)') }}
				</NcCheckboxRadioSwitch>
				<NcTextField :value.sync="settings.rocketchat_url"
					:label="t('gestionprojets', 'Adresse du serveur Rocket.Chat (ex. https://chat.exemple.fr)')" />
				<NcTextField :value.sync="settings.rocketchat_user_id"
					:label="t('gestionprojets', 'Identifiant du compte bot (« Your user Id » affiché avec le jeton)')" />
				<NcPasswordField :value.sync="rocketchatToken"
					:label="settings.rocketchat_token_set ? t('gestionprojets', 'Jeton d\'accès personnel du bot (déjà enregistré — laisser vide pour le conserver)') : t('gestionprojets', 'Jeton d\'accès personnel du bot')" />
				<p>{{ t('gestionprojets', 'Événements publiés dans les salons') }}</p>
				<div class="gp-admin__days">
					<NcCheckboxRadioSwitch v-for="ev in matrixEvents"
						:key="'rc-' + ev.id"
						:checked="settings.rocketchat_events.includes(ev.id)"
						@update:checked="toggleList('rocketchat_events', ev.id, $event)">
						{{ ev.label }}
					</NcCheckboxRadioSwitch>
				</div>
				<p class="gp-hint">
					{{ t('gestionprojets', 'Commande « !projet » (facultatif) : dans Rocket.Chat, Administration → Intégrations → Nouvelle → Webhook sortant, événement « Message envoyé », mot déclencheur « !projet », adresse ci-dessous, publier en tant que le bot ; copiez ici le jeton du webhook.') }}
				</p>
				<NcTextField :value="webhookUrl" :label="t('gestionprojets', 'Adresse du webhook (à copier dans Rocket.Chat)')" readonly />
				<NcPasswordField :value.sync="rocketchatWebhookToken"
					:label="settings.rocketchat_webhook_token_set ? t('gestionprojets', 'Jeton du webhook !projet (déjà enregistré — laisser vide pour le conserver)') : t('gestionprojets', 'Jeton du webhook !projet')" />
				<div class="gp-admin__row">
					<NcButton :disabled="testing" @click="testRocketchat">
						{{ t('gestionprojets', 'Tester la connexion') }}
					</NcButton>
					<span v-if="rocketchatResult" :class="rocketchatResult.ok ? 'gp-ok' : 'gp-ko'">{{ rocketchatResult.text }}</span>
				</div>
			</template>

			<h3>{{ t('gestionprojets', 'E-mail → tâche') }}</h3>
			<p class="gp-hint">
				{{ t('gestionprojets', 'Une boîte aux lettres dédiée (ex. projets@votre-domaine.fr) est relevée toutes les 5 minutes. Chaque nouveau message devient une tâche, avec ses pièces jointes, dans le projet désigné par l\'adresse « projets+CODE@… » ou par le code du projet entre crochets dans l\'objet (ex. « [CHA] Fuite d\'eau »). L\'expéditeur reçoit un accusé de réception avec la référence [#123] ; ses réponses deviennent des commentaires de la tâche.') }}
			</p>
			<NcCheckboxRadioSwitch :checked.sync="settings.inbox_enabled">
				{{ t('gestionprojets', 'Activer la création de tâches par e-mail') }}
			</NcCheckboxRadioSwitch>
			<template v-if="settings.inbox_enabled">
				<NcTextField :value.sync="settings.inbox_address"
					:label="t('gestionprojets', 'Adresse de la boîte (communiquée aux clients)')" />
				<div class="gp-admin__row">
					<NcTextField :value.sync="settings.inbox_host" :label="t('gestionprojets', 'Serveur IMAP')" />
					<NcTextField :value.sync="settings.inbox_port" type="number" :label="t('gestionprojets', 'Port')" style="max-width: 110px" />
					<select v-model="settings.inbox_security" :aria-label="t('gestionprojets', 'Sécurité')">
						<option value="ssl">
							SSL/TLS
						</option>
						<option value="starttls">
							STARTTLS
						</option>
						<option value="none">
							{{ t('gestionprojets', 'Aucune') }}
						</option>
					</select>
				</div>
				<NcTextField :value.sync="settings.inbox_user" :label="t('gestionprojets', 'Identifiant IMAP')" />
				<NcPasswordField :value.sync="inboxPassword"
					:label="settings.inbox_password_set ? t('gestionprojets', 'Mot de passe IMAP (déjà enregistré — laisser vide pour le conserver)') : t('gestionprojets', 'Mot de passe IMAP')" />
				<NcTextField :value.sync="settings.inbox_folder" :label="t('gestionprojets', 'Dossier relevé')" />
				<NcSelect v-model="inboxDefault"
					:options="projectOptions"
					label="label"
					:input-label="t('gestionprojets', 'Projet des messages sans code de projet')"
					:placeholder="t('gestionprojets', 'Aucun : ces messages sont ignorés')" />
				<NcCheckboxRadioSwitch :checked.sync="settings.inbox_ack">
					{{ t('gestionprojets', 'Accusé de réception à l\'expéditeur') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch :checked.sync="settings.inbox_status_mail">
					{{ t('gestionprojets', 'Prévenir l\'expéditeur quand sa demande est prise en charge puis terminée') }}
				</NcCheckboxRadioSwitch>
				<div class="gp-admin__row">
					<NcButton :disabled="testing" @click="testInbox">
						{{ t('gestionprojets', 'Tester la connexion') }}
					</NcButton>
					<NcButton :disabled="testing" @click="runInbox">
						{{ t('gestionprojets', 'Relever maintenant') }}
					</NcButton>
					<span v-if="inboxResult" :class="inboxResult.ok ? 'gp-ok' : 'gp-ko'">{{ inboxResult.text }}</span>
				</div>
				<details v-if="inboxLog.length">
					<summary>{{ t('gestionprojets', 'Derniers messages traités') }}</summary>
					<ul class="gp-hint">
						<li v-for="(e, i) in inboxLog" :key="i">
							{{ new Date(e.createdAt * 1000).toLocaleString() }} — {{ e.sender }} — « {{ e.subject }} » → {{ outcomeLabel(e) }}
						</li>
					</ul>
				</details>
			</template>

			<template v-if="settings.matrix_enabled || settings.mattermost_enabled || settings.rocketchat_enabled">
				<h3>{{ t('gestionprojets', 'Comptes de messagerie des utilisateurs') }}</h3>
				<p class="gp-hint">
					{{ t('gestionprojets', 'Prioritaires sur le rapprochement automatique (même identifiant ou même e-mail). Chacun peut aussi renseigner les siens dans ses paramètres personnels → Gestion de projets.') }}
				</p>
				<table class="gp-accounts">
					<thead>
						<tr>
							<th>{{ t('gestionprojets', 'Utilisateur Nextcloud') }}</th>
							<th v-if="settings.matrix_enabled">Element / Matrix</th>
							<th v-if="settings.mattermost_enabled">Mattermost</th>
							<th v-if="settings.rocketchat_enabled">Rocket.Chat</th>
							<th />
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in accountRows" :key="row.userId">
							<td>{{ row.displayName }} <span class="gp-muted">({{ row.userId }})</span></td>
							<td v-if="settings.matrix_enabled"><input v-model="row.accounts.matrix" type="text" placeholder="@nom:serveur"></td>
							<td v-if="settings.mattermost_enabled"><input v-model="row.accounts.mattermost" type="text"></td>
							<td v-if="settings.rocketchat_enabled"><input v-model="row.accounts.rocketchat" type="text"></td>
							<td>
								<NcButton @click="saveAccounts(row)">
									{{ t('gestionprojets', 'Enregistrer') }}
								</NcButton>
							</td>
						</tr>
						<tr>
							<td><input v-model="newAccount.userId" type="text" :placeholder="t('gestionprojets', 'identifiant Nextcloud')"></td>
							<td v-if="settings.matrix_enabled"><input v-model="newAccount.accounts.matrix" type="text" placeholder="@nom:serveur"></td>
							<td v-if="settings.mattermost_enabled"><input v-model="newAccount.accounts.mattermost" type="text"></td>
							<td v-if="settings.rocketchat_enabled"><input v-model="newAccount.accounts.rocketchat" type="text"></td>
							<td>
								<NcButton :disabled="!newAccount.userId" @click="saveAccounts(newAccount, true)">
									{{ t('gestionprojets', 'Ajouter') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</template>

			<NcButton type="primary" :disabled="saving" @click="save">
				{{ t('gestionprojets', 'Enregistrer') }}
			</NcButton>
		</div>
	</NcSettingsSection>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcPasswordField, NcSelect, NcSettingsSection, NcTextField } from '@nextcloud/vue'
import { loadState } from '@nextcloud/initial-state'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api, errorMessage } from '../services/api.js'
import { generateUrl } from '@nextcloud/router'

export default {
	name: 'AdminSettings',
	components: { NcButton, NcCheckboxRadioSwitch, NcPasswordField, NcSelect, NcSettingsSection, NcTextField },
	computed: {
		projectOptions() {
			return this.projects.map((p) => ({ id: p.id, label: (p.code ? '[' + p.code + '] ' : '') + p.name }))
		},
		inboxDefault: {
			get() {
				return this.projectOptions.find((p) => p.id === this.settings.inbox_default_project) || null
			},
			set(v) {
				this.settings.inbox_default_project = v ? v.id : 0
			},
		},
	},
	data() {
		return {
			settings: loadState('gestionprojets', 'admin-settings'),
			groups: loadState('gestionprojets', 'groups', []),
			saving: false,
			testing: false,
			testResult: null,
			matrixToken: '',
			mattermostToken: '',
			mattermostCommandToken: '',
			mattermostResult: null,
			rocketchatToken: '',
			rocketchatWebhookToken: '',
			rocketchatResult: null,
			inboxPassword: '',
			inboxResult: null,
			inboxLog: [],
			projects: [],
			accountRows: [],
			newAccount: { userId: '', accounts: {} },
			webhookUrl: generateUrl('/apps/gestionprojets/api/v1/rocketchat/webhook', {}, { baseURL: window.location.origin }),
			commandUrl: generateUrl('/apps/gestionprojets/api/v1/mattermost/command', {}, { baseURL: window.location.origin }),
			matrixEvents: [
				{ id: 'task_created', label: this.t('gestionprojets', 'Tâche créée') },
				{ id: 'form_submission', label: this.t('gestionprojets', 'Demande reçue (formulaire)') },
				{ id: 'task_status', label: this.t('gestionprojets', 'Changement de statut') },
				{ id: 'task_rescheduled', label: this.t('gestionprojets', 'Replanification') },
				{ id: 'task_assigned', label: this.t('gestionprojets', 'Affectation') },
				{ id: 'task_deleted', label: this.t('gestionprojets', 'Tâche supprimée') },
				{ id: 'comment_added', label: this.t('gestionprojets', 'Commentaire') },
				{ id: 'attachment_added', label: this.t('gestionprojets', 'Pièce jointe') },
				{ id: 'time_logged', label: this.t('gestionprojets', 'Temps saisi') },
				{ id: 'member_added', label: this.t('gestionprojets', 'Nouveau membre') },
				{ id: 'project_status', label: this.t('gestionprojets', 'Statut du projet') },
				{ id: 'task_due', label: this.t('gestionprojets', 'Échéance proche') },
				{ id: 'task_overdue', label: this.t('gestionprojets', 'Tâche en retard') },
				{ id: 'approval_requested', label: this.t('gestionprojets', 'Validation demandée') },
				{ id: 'task_approved', label: this.t('gestionprojets', 'Tâche approuvée') },
				{ id: 'task_rejected', label: this.t('gestionprojets', 'Tâche refusée') },
				{ id: 'risk_created', label: this.t('gestionprojets', 'Risque identifié') },
				{ id: 'risk_critical', label: this.t('gestionprojets', 'Risque critique') },
				{ id: 'risk_occurred', label: this.t('gestionprojets', 'Risque survenu') },
			],
			days: [
				{ id: 1, label: this.t('gestionprojets', 'Lundi') }, { id: 2, label: this.t('gestionprojets', 'Mardi') }, { id: 3, label: this.t('gestionprojets', 'Mercredi') }, { id: 4, label: this.t('gestionprojets', 'Jeudi') },
				{ id: 5, label: this.t('gestionprojets', 'Vendredi') }, { id: 6, label: this.t('gestionprojets', 'Samedi') }, { id: 0, label: this.t('gestionprojets', 'Dimanche') },
			],
			weekDays: [
				this.t('gestionprojets', 'Lundi'), this.t('gestionprojets', 'Mardi'), this.t('gestionprojets', 'Mercredi'), this.t('gestionprojets', 'Jeudi'),
				this.t('gestionprojets', 'Vendredi'), this.t('gestionprojets', 'Samedi'), this.t('gestionprojets', 'Dimanche'),
			],
			sendingWeather: false,
		}
	},
	created() {
		this.loadAccounts()
		api.listProjects().then((list) => { this.projects = (list || []).filter((p) => !p.archived) }).catch(() => {})
		if (this.settings.inbox_enabled) this.loadInboxLog()
	},
	methods: {
		async sendWeather() {
			this.sendingWeather = true
			try {
				await this.save()
				const { sent } = await api.sendWeatherReport()
				if (sent) showSuccess(this.n('gestionprojets', 'Synthèse envoyée à {n} destinataire', 'Synthèse envoyée à {n} destinataires', sent, { n: sent }))
				else showError(this.t('gestionprojets', 'Aucun destinataire joignable : vérifiez la liste et leurs adresses e-mail.'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.sendingWeather = false
			}
		},
		async loadAccounts() {
			try {
				this.accountRows = (await api.listChatAccounts()).map((r) => ({ ...r, accounts: { matrix: '', mattermost: '', rocketchat: '', ...r.accounts } }))
			} catch (e) {
				this.accountRows = []
			}
		},
		async saveAccounts(row, isNew = false) {
			try {
				const body = {}
				for (const s of ['matrix', 'mattermost', 'rocketchat']) {
					if (this.settings[s + '_enabled']) body[s] = row.accounts[s] || null
				}
				await api.saveChatAccounts(row.userId.trim(), body)
				showSuccess(this.t('gestionprojets', 'Comptes enregistrés'))
				if (isNew) this.newAccount = { userId: '', accounts: {} }
				await this.loadAccounts()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		toggleDay(id, on) {
			const set = new Set(this.settings.working_days)
			if (on) set.add(id)
			else set.delete(id)
			this.settings.working_days = [...set]
		},
		toggleTalkEvent(id, on) {
			const set = new Set(this.settings.talk_events)
			if (on) set.add(id)
			else set.delete(id)
			this.settings.talk_events = [...set]
		},
		toggleList(key, id, on) {
			const set = new Set(this.settings[key])
			if (on) set.add(id)
			else set.delete(id)
			this.settings[key] = [...set]
		},
		async testRocketchat() {
			this.testing = true
			this.rocketchatResult = null
			try {
				await this.save()
				const r = await api.testRocketchat()
				this.rocketchatResult = { ok: true, text: this.t('gestionprojets', 'Connexion réussie : bot @{bot}', { bot: r.username }) }
			} catch (e) {
				this.rocketchatResult = { ok: false, text: errorMessage(e, this.t('gestionprojets', 'Connexion impossible')) }
			} finally {
				this.testing = false
			}
		},
		async testMattermost() {
			this.testing = true
			this.mattermostResult = null
			try {
				await this.save()
				const r = await api.testMattermost()
				this.mattermostResult = { ok: true, text: this.t('gestionprojets', 'Connexion réussie : bot @{bot}, équipe « {team} »', { bot: r.username, team: r.team }) }
			} catch (e) {
				this.mattermostResult = { ok: false, text: errorMessage(e, this.t('gestionprojets', 'Connexion impossible')) }
			} finally {
				this.testing = false
			}
		},
		toggleEvent(id, on) {
			const set = new Set(this.settings.matrix_events)
			if (on) set.add(id)
			else set.delete(id)
			this.settings.matrix_events = [...set]
		},
		async testInbox() {
			this.testing = true
			this.inboxResult = null
			try {
				await this.save()
				const r = await api.testInbox()
				this.inboxResult = { ok: true, text: this.n('gestionprojets', 'Connexion réussie : %n message non lu', 'Connexion réussie : %n messages non lus', r.unseen) }
			} catch (e) {
				this.inboxResult = { ok: false, text: errorMessage(e, this.t('gestionprojets', 'Connexion impossible')) }
			} finally {
				this.testing = false
			}
		},
		async runInbox() {
			this.testing = true
			this.inboxResult = null
			try {
				await this.save()
				const r = await api.runInbox()
				this.inboxResult = { ok: true, text: this.n('gestionprojets', '%n message relevé', '%n messages relevés', r.fetched) }
				this.loadInboxLog()
			} catch (e) {
				this.inboxResult = { ok: false, text: errorMessage(e, this.t('gestionprojets', 'Relève impossible')) }
			} finally {
				this.testing = false
			}
		},
		loadInboxLog() {
			api.inboxLog().then((l) => { this.inboxLog = l }).catch(() => {})
		},
		outcomeLabel(e) {
			const labels = {
				task: this.t('gestionprojets', 'tâche #{id} créée', { id: e.taskId }),
				comment: this.t('gestionprojets', 'commentaire sur la tâche #{id}', { id: e.taskId }),
				unrouted: this.t('gestionprojets', 'ignoré : aucun projet reconnu'),
				ignored: this.t('gestionprojets', 'ignoré (réponse automatique ou expéditeur exclu)'),
				reply_refused: this.t('gestionprojets', 'refusé : l\'expéditeur n\'est ni le demandeur ni un membre'),
				unknown_task: this.t('gestionprojets', 'ignoré : tâche inconnue'),
				duplicate: this.t('gestionprojets', 'déjà traité'),
				error: this.t('gestionprojets', 'erreur (voir le journal)'),
			}
			return labels[e.outcome] || e.outcome
		},
		async testMatrix() {
			this.testing = true
			this.testResult = null
			try {
				await this.save()
				const r = await api.testMatrix()
				this.testResult = { ok: true, text: this.t('gestionprojets', 'Connexion réussie : {id}', { id: r.userId }) }
			} catch (e) {
				this.testResult = { ok: false, text: errorMessage(e, this.t('gestionprojets', 'Connexion impossible')) }
			} finally {
				this.testing = false
			}
		},
		async save() {
			this.saving = true
			try {
				const data = { ...this.settings }
				if (this.matrixToken) data.matrix_token = this.matrixToken
				if (this.mattermostToken) data.mattermost_token = this.mattermostToken
				if (this.mattermostCommandToken) data.mattermost_command_token = this.mattermostCommandToken
				if (this.rocketchatToken) data.rocketchat_token = this.rocketchatToken
				if (this.rocketchatWebhookToken) data.rocketchat_webhook_token = this.rocketchatWebhookToken
				if (this.inboxPassword) data.inbox_password = this.inboxPassword
				this.settings = await api.saveAdminSettings(data)
				this.matrixToken = ''
				this.mattermostToken = ''
				this.mattermostCommandToken = ''
				this.rocketchatToken = ''
				this.rocketchatWebhookToken = ''
				this.inboxPassword = ''
				showSuccess(this.t('gestionprojets', 'Paramètres enregistrés'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-indent {
	margin-left: 28px;
}

.gp-admin {
	max-width: 700px;
	display: flex;
	flex-direction: column;
	gap: 8px;

	h3 {
		margin-top: 16px;
		font-weight: bold;
	}

	&__row {
		display: flex;
		gap: 16px;
		flex-wrap: wrap;

		label {
			display: flex;
			flex-direction: column;
		}
	}

	&__days {
		display: flex;
		flex-wrap: wrap;
		gap: 4px 16px;
	}

	> button {
		align-self: flex-start;
		margin-top: 16px;
	}
}

.gp-ok {
	color: var(--color-success-text, #2d7b41);
	align-self: center;
}

.gp-ko {
	color: var(--color-error-text, #c9302c);
	align-self: center;
}

.gp-hint {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
.gp-accounts {
	margin: 8px 0 16px;
	border-collapse: collapse;

	th, td {
		text-align: left;
		padding: 4px 8px 4px 0;
	}

	input {
		width: 100%;
		min-width: 140px;
	}
}
</style>
