# Journal des modifications

## 1.48.0 — 2026-12-10

- **Dossiers d'équipe** : en plus des dossiers personnels, des dossiers communs à toute l'équipe (« Nouveau dossier
  d'équipe » à côté de « Projets »). Chacun y voit les projets auxquels il a accès ; ceux qui peuvent créer des
  projets créent, renomment et suppriment ces dossiers, y rangent les projets dont ils sont responsables et y règlent
  l'ordre. Chacun place les dossiers d'équipe où il veut dans sa liste et les replie à sa guise. Le portefeuille les
  affiche aussi.

## 1.47.0 — 2026-12-10

- **Dossiers de projets** : bouton « Nouveau dossier » à côté de « Projets » dans la barre latérale ; menu « … »
  d'un projet › *Ranger dans un dossier* ou *Sortir du dossier* ; dossiers repliables, renommables, supprimables
  (leurs projets reviennent dans la liste).
- **Ordre des projets et des dossiers** : *Monter* / *Descendre* dans le menu « … » de chaque projet et de chaque
  dossier. Le classement est personnel (chacun range ses projets à sa façon) et conservé ; le portefeuille suit le
  même ordre, regroupé par dossier.

## 1.46.0 — 2026-12-01

- **Portail client** : lien secret par projet, sans compte. Le client suit l'avancement, les jalons et les tâches en
  cours, télécharge les rapports d'intervention signés, valide ou refuse (avec commentaire) les livrables qu'on lui
  soumet (case « Validation par le client » d'une tâche passée « En revue »), dépose des documents (dossier du projet
  › Documents du client) et échange des messages avec l'équipe. Options, expiration, envoi par e-mail et révocation
  par lien ; onglet « Portail client » du projet.
- **Modèles de projets** : « Enregistrer comme modèle » (phases, tâches, checklists, durées, dépendances, étiquettes,
  modules, automatisations, contrats, équipe) ; « Nouveau projet » › « Partir d'un modèle » avec une date de
  démarrage : toutes les dates sont recalées. Les modèles sont listés à part dans le portefeuille.
- **E-mail → tâche** : une boîte aux lettres relevée en IMAP toutes les 5 minutes ; chaque message devient une tâche
  (avec ses pièces jointes) du projet désigné par « projets+CODE@… » ou « [CODE] » dans l'objet ; accusé de réception
  avec la référence [#123], réponses ajoutées en commentaires, demandeur prévenu de la prise en charge et de la fin.
  Réglages dans l'administration (test de connexion, relève immédiate, journal).
- **Stock de pièces** : catalogue (référence, unité, emplacement, fournisseur, coût moyen pondéré), entrées, sorties
  imputées à un projet, inventaires, historique ; les pièces choisies dans un rapport d'intervention sont déduites
  du stock ; alerte sous le seuil et liste « À commander » ; coût des pièces compté dans les finances du projet.
- **Contrats de maintenance et délais (SLA)** : délais de prise en charge et de résolution par priorité, en heures
  ouvrées ; compte à rebours sur chaque demande (liste, panneau, mobile), prise en charge au premier passage hors
  « À faire » ou au premier commentaire de l'équipe ; alertes à 75 % du délai et au dépassement ; tableau mensuel
  du respect des délais et export CSV (onglet « Délais (SLA) »).

## 1.45.0 — 2026-12-01

- **Modules du projet à la carte** : à la création du projet (ou plus tard, bouton à droite des onglets ou
  « Modifier le projet »), choix des modules affichés dans la barre de menu (Gantt, Finances, Réunion, Risques…) ;
  présélection « Essentiel » ; un module masqué garde ses données et peut être réaffiché à tout moment.
- **Commentaires en premier** : le panneau d'une tâche s'ouvre sur l'onglet « Commentaires », placé avant
  « Détails » ; sur le mobile, les commentaires passent avant les détails de la tâche.

## 1.44.2 — 2026-12-01

- **Liste des tâches : non terminées par défaut**, avec un menu « Non terminées / Terminées / Toutes les tâches »
  (nombre de tâches indiqué) ; l'arborescence des phases est conservée. Les vues enregistrées gardent leur choix
  (une ancienne vue sans « Masquer terminées » affiche toutes les tâches).
- **Correctif** : le sélecteur « Depuis Fichiers » n'offrait que la fermeture après la sélection ; il a désormais un
  bouton « Joindre à la tâche » (ou « Joindre au projet »).

## 1.44.1 — 2026-12-01

- **Glisser-déposer de fichiers directement sur une tâche** : depuis l'ordinateur, sur sa ligne dans la liste, sa
  carte Kanban, sa ligne du Gantt, « Mes tâches » ou n'importe où dans son panneau, sans ouvrir l'onglet
  « Fichiers » ; dans la fenêtre « Nouvelle tâche », les fichiers déposés sont joints à la création.
- **Tâches sans date de fin** (durée inconnue) : case « Pas de date de fin » à la création (ordinateur et mobile),
  mention « À définir » dans la liste et le Kanban, barre ouverte dans le Gantt (tirer sa poignée fixe la fin) ;
  la date de fin se renseigne ou se retire plus tard depuis le panneau de la tâche ou la fiche mobile.

## 1.44.0 — 2026-11-30

- **Rapport d'intervention signé sur le téléphone** : travaux réalisés, pièces, durée, photos avant / après,
  signature du client au doigt (ou client absent) ; PDF généré et rangé avec la tâche, envoyé au client par e-mail,
  rattaché à l'équipement ; temps saisi et tâche terminée en option ; brouillon gardé et envoi différé hors connexion.
- **Validation des feuilles de temps** : page « Feuilles de temps » (semaine par tâche et par jour, heures attendues),
  soumission, validation ou renvoi commenté par les valideurs (groupes choisis par l'administrateur), semaine
  verrouillée, relance le lundi, export CSV pour la paie ou la facturation ; aussi dans l'onglet « Moi » du mobile.
- **Suivi financier** : onglet « Finances » du projet (budget, coût réel, valeur acquise, coût prévu à la fin,
  lecture en clair, courbe prévu / dépensé, détail par phase, heures facturables et montant à refacturer), budget sur
  une tâche ou une phase, alertes de consommation du budget et de dépassement prévu.
- **Nivellement de la charge** : surcharges des prochaines semaines et solutions applicables en un clic (décaler
  dans la marge, allonger, confier à un collègue disponible) dans le plan de charge.
- **Dépendances entre projets** : une tâche peut attendre la fin d'une tâche d'un autre projet ; si celle-ci glisse,
  la tâche et ses successeurs sont repoussés et les responsables prévenus.

## 1.43.0 — 2026-11-28

- **Application mobile (web-app à installer sur iPhone et Android)** : adresse `/apps/gestionprojets/m`, icône sur
  l'écran d'accueil, plein écran. Onglets Aujourd'hui (retards, aujourd'hui, semaine, à valider), Projets (météo,
  avancement, tâches, équipements, activité), Scanner (QR codes des équipements avec la caméra), Alertes et Moi.
  Fiche tâche complète : statut, avancement, checklist, photos prises avec le téléphone, commentaires,
  chronomètre et saisie de temps, validation, « me l'affecter ». Création de tâche et signalement d'intervention
  avec photos, déclaration d'absences, météo du projet.
- **Hors connexion** : dernières données consultables, modifications gardées dans le téléphone et envoyées au
  retour du réseau.
- **Notifications push** sur le téléphone (Web Push, iOS 16.4+), même application fermée ; ouverture directe de
  la tâche concernée.
- Carte « Sur votre téléphone » (QR code et instructions) dans la navigation et les paramètres personnels ; les QR
  codes d'équipement scannés avec l'appareil photo d'un téléphone ouvrent la web-app.

## 1.42.0 — 2026-11-28

- **Météo des projets** : météo hebdomadaire (☀️ ⛅ 🌧️ ⛈️) et commentaire sur la synthèse du projet, tendance dans le
  portefeuille, page « Météo des projets », synthèse envoyée chaque semaine à la direction (rappel la veille).

## 1.41.0 — 2026-11-28

- **Absences et capacité réelle** : page Absences (congés, formation, maladie, astreintes), import depuis l'agenda
  Nextcloud, capacité réduite dans le plan de charge, avertissement à l'affectation et remplaçant proposé.

## 1.40.0 — 2026-11-28

- **Automatisations** : règles « quand… si… alors… » par projet (création, statut, étiquette, affectation, retard,
  échéance proche → priorité, statut, affectation, étiquette, checklist, échéance, notification, messageries),
  modèles prêts à l'emploi et historique des exécutions.

## 1.39.0 — 2026-11-28

- **Équipements** : registre par projet, QR codes et planche d'étiquettes, page mobile de scan (signalement avec
  photos), plans de maintenance préventive qui créent les tâches avant chaque échéance, historique des interventions.

## 1.38.0 — 2026-11-28

- **Réunion d'équipe avec Element / Matrix** (onglet Réunion) : revue guidée des tâches (terminées depuis la
  dernière réunion, en retard, bloquées, à venir, modifiées), statut et avancement modifiables sur place, notes de
  séance, décisions, actions (créent les tâches) et remarques. Ordre du jour publié dans le salon Element du
  projet, notes, décisions et actions ajoutées dans le fil ; les réponses Element (« décision : … », « action :
  Titre @personne 05/12 », remarques) sont reprises dans la réunion. Compte rendu Markdown dans le dossier
  « Comptes rendus », publié dans le salon et envoyé par e-mail aux participants si demandé.
- Message Element d'un fichier joint au projet (et non à une tâche) : « au projet » au lieu d'un titre vide.

## 1.37.0 — 2026-11-28

- **Récapitulatif hebdomadaire personnel** par e-mail et/ou notification, le jour choisi par chacun (paramètres
  personnels, aperçu immédiat) : tâches de la semaine, retards, tâches à valider, jalons, activité des projets.
  Activable et heure d'envoi dans les paramètres d'administration.

## 1.36.0 — 2026-11-28

- **Chronomètre de temps** : ▶ sur les tâches (liste, Mes tâches, onglet Temps), chronomètre visible dans la
  navigation et conservé d'une page et d'un appareil à l'autre, ⏹ enregistre le temps passé ; durée à confirmer
  après 12 heures, rien d'enregistré sous une minute.

## 1.35.0 — 2026-11-28

- **Regroupement de la liste** par personne, étiquette, statut, priorité ou échéance, avec sous-totaux.
- **Vues enregistrées** (filtres et regroupement), personnelles ou partagées avec l'équipe.

## 1.34.0 — 2026-11-28

- **Actions groupées** dans la liste des tâches : sélection multiple (Maj+clic), statut, priorité, personnes,
  étiquettes, décalage des dates, déplacement sous une phase, suppression. Le rond ✓ marque une tâche terminée.

## 1.33.0 — 2026-11-28

- **Liste des tâches** : la barre d'outils (Nouvelle tâche, recherche, filtres) et les en-têtes de colonnes restent
  affichés ; seule la liste défile, la saisie rapide reste visible en bas.
- **Fenêtre « Nouvelle tâche » complète** : tout ce que propose le panneau de détails est réglable dès la création —
  statut, validateur, répétition, avancement, allocation de chaque personne, étiquettes, couleur dans le Gantt,
  description (éditeur Text), prédécesseurs et type de lien, checklist, fichiers joints et premier commentaire.
- **Type de lien des dépendances** : libellé affiché en entier (« Fin → Début (FD) » apparaissait tronqué).
- **Onglets du projet** : ne sont plus rognés quand le contenu est long.

## 1.32.1 — 2026-11-28

- **Français affiché d'office** : catalogue français ajouté (`l10n/fr.json`). Sans lui, Nextcloud servait l'anglais
  aux utilisateurs réglés en français dont le navigateur est en anglais ; l'interface, les notifications, les
  e-mails et le flux d'activité suivent désormais la langue française du compte.
- **CI** : vérifie que le catalogue français est à jour.

## 1.32.0 — 2026-11-26

- **Interface en anglais** : 1 000 chaînes traduites (menus, vues, paramètres, notifications, flux d'activité,
  libellés de statuts, priorités, risques…), selon la langue de chaque utilisateur ; l'interface française est
  inchangée.
- **Outils de traduction** : extraction des chaînes et vérification des traductions manquantes dans la CI.
- **CI** : téléchargement de Nextcloud borné et répété en cas d'échec, archive mise en cache (une coupure du
  serveur de téléchargement bloquait les tests de bout en bout).

## 1.31.0 — 2026-11-26

- **Import d'un planning** depuis MS Project (XML), Excel (.xlsx) ou CSV : hiérarchie, jalons, phases, dates,
  avancement, priorité, charge, notes, dépendances et personnes affectées ; en-têtes reconnus en français et en
  anglais.
- **Export** du planning vers MS Project (XML) et Excel (.xlsx, dates au format date) — sans nouvelle dépendance.
- **Vérification** : contrôle « Échanges » (exports, import MS Project avec hiérarchie et dépendance, import CSV).

## 1.30.0 — 2026-11-26

- **Boutons d'action dans les messageries** : sous les événements d'une tâche ouverte, « ✅ Terminer »,
  « 🙋 Je m'en occupe » et « 📅 Reporter d'une semaine » — boutons interactifs signés dans Mattermost (réponse visible
  de l'auteur du clic), boutons envoyant la commande `!projet` dans Rocket.Chat.
- **Nouvelles commandes** (Talk `!`, Mattermost `/projet`, Rocket.Chat `!projet`) : `prendre 12` (s'affecter à la
  tâche) et `reporter 12 [jours]` (décaler la tâche, une semaine par défaut).
- **Vérification** : boutons Mattermost (signature falsifiée refusée, clic exécuté) et Rocket.Chat contrôlés.

## 1.29.0 — 2026-11-26

- **Comptes de messagerie** : correspondance explicite entre un compte Nextcloud et ses comptes Element / Matrix,
  Mattermost et Rocket.Chat (paramètres personnels, et tableau pour les administrateurs), prioritaire sur le
  rapprochement automatique ; formats contrôlés, un compte ne peut être relié qu'à un seul utilisateur.
- **CI** : une nouvelle vérification annule la précédente sur la même branche ; script `ci.sh` : serveur arrêté
  correctement à la fin, port déjà occupé détecté.
- **Vérification** : contrôle « Comptes de messagerie ».

## 1.28.0 — 2026-11-26

- **Circuit de validation** : validateur par tâche ; « En revue » lui demande sa décision ; seul lui peut terminer
  la tâche (approbation) ou la renvoyer « En cours » avec un motif (refus). Notifications, rubrique « À valider » de
  « Mes tâches », ⏳ / 👎 dans la liste et le Kanban, historique et messageries.
- **Vérification** : contrôle « Validation ».

## 1.27.0 — 2026-11-26

- **Tâches récurrentes** : répétition quotidienne, hebdomadaire, mensuelle ou annuelle (tous les *n*, jusqu'à une
  date) ; à la clôture d'une occurrence, la suivante est créée (description, priorité, étiquettes, affectations,
  liste de contrôle décochée, dates décalées, fin de mois respectée), quel que soit l'endroit où la tâche est terminée.
- **Vérification** : contrôle « Tâches récurrentes ».

## 1.26.0 — 2026-11-26

- **Registre des risques** (onglet « Risques ») : probabilité × impact, criticité, responsable, réponse, plan
  d'action, date de revue ; matrice 5 × 5 filtrante, synthèse, carte dans la vue d'ensemble ; tâche de traitement
  créée en un clic ; risques survenus (problèmes).
- **Notifications** : risque confié, revue à faire (tâche de fond quotidienne). **Messageries** : événements
  « risque identifié », « risque critique » et « risque survenu » (les deux derniers publiés par défaut).
- **Vérification** : contrôle « Risques » ; l'onglet est inclus dans le passage de l'interface.

## 1.25.0 — 2026-11-26

- **Planning de référence** : figer les dates des tâches (plusieurs plannings nommés, l'un servant de référence),
  puis suivre les dérives en jours :
  - Gantt : barre hachurée des dates de référence sous chaque tâche, pastille d'écart (« +6 j », « −2 j », « nouv. ») ;
  - vue d'ensemble : écart de fin du projet, tâches en retard, jalons décalés, tâches ajoutées ou retirées, gestion
    des plannings enregistrés ;
  - portefeuille : écart de fin de chaque projet.
- **Vérification** : contrôle « Planning de référence » (planning figé, tâche décalée de 3 jours → écart mesuré).

## 1.24.0 — 2026-11-26

- **Mises à jour en une commande** : chaque version est publiée automatiquement dans les releases GitHub (archive,
  empreinte SHA-256, notes) avec le script `maj-gestionprojets-aio.sh` pour Nextcloud AIO : téléchargement, contrôle
  de l'empreinte, sauvegarde, `occ upgrade`, retour en arrière (`--retour`), mise à jour automatique (`--auto`), ou
  archive déjà copiée sur le serveur.
- **Tests de bout en bout dans la CI** sur Nextcloud 30, 32 et 35 neufs : installation dans `custom_apps`,
  applications de l'App Store, projet relié aux intégrations depuis l'interface, puis vérification complète
  (`tests/integration/ci.sh`).
- **Nextcloud 30**, corrections trouvées par ces tests :
  - **Talk** : le bot n'était pas déclaré (Talk 20 n'accepte pas les bots d'application) ; il est désormais joint par
    un webhook signé, et répond aux commandes comme sur les versions récentes ;
  - **Photos** : les images déposées dans le dossier du projet n'étaient pas ajoutées à l'album.

## 1.23.0 — 2026-11-26

- **Rocket.Chat** (nouvelle intégration, via un compte bot et son jeton d'accès personnel) :
  - salon privé par projet, ou association d'un salon existant par son adresse ; membres du projet invités (même
    identifiant ou même adresse e-mail), y compris ceux ajoutés plus tard ;
  - publication des événements choisis et du point du matin (jours ouvrés) ;
  - commande `!projet` par webhook sortant : mêmes commandes que le bot Talk, exécutées avec les droits de l'auteur ;
    protégée par le jeton du webhook ; les messages des bots sont ignorés ;
  - réglages d'administration avec test de connexion ; lien « Salon Rocket.Chat » dans l'en-tête du projet.
- **Vérification** : contrôle Rocket.Chat (publication, commande `!projet`, refus d'un mauvais jeton, silence sur les
  messages du bot) ; faux serveur Rocket.Chat pour les tests (`tests/integration/fake_rocketchat.py`).

## 1.22.0 — 2026-11-26

- **Mattermost** (nouvelle intégration, via un compte bot) :
  - canal privé par projet dans l'équipe choisie, ou association d'un canal existant par son adresse ; membres du
    projet ajoutés au canal (même identifiant ou même adresse e-mail), y compris ceux ajoutés plus tard ;
  - publication des événements choisis et du point du matin (jours ouvrés) ;
  - commande `/projet` : mêmes commandes que le bot Talk (`tâche`, `statut`, `échéances`, `fait`, `mes-tâches`,
    `aide`), exécutées avec les droits de l'auteur ; protégée par le jeton de la commande ;
  - réglages d'administration avec test de connexion ; lien « Canal Mattermost » dans l'en-tête du projet.
- **Vérification** : contrôle Mattermost (publication et commande `/projet`, refus d'un mauvais jeton) ; faux serveur
  Mattermost pour les tests (`tests/integration/fake_mattermost.py`).

## 1.21.2 — 2026-11-25

- **Nextcloud 34 et 35** : l'application s'installe sur Nextcloud 30 à 35 (auparavant 30 à 33, refusée par les
  serveurs plus récents, dont Nextcloud AIO à jour).
- **Files** : à partir de Nextcloud 34, l'action « Joindre à un projet… », l'onglet « Projets » de la barre latérale et
  le bandeau du dossier de projet sont déclarés au format de @nextcloud/files 4, seul lu par ces versions ; rien ne
  change jusqu'à Nextcloud 33.
- **Installation dans custom_apps** (Nextcloud AIO, archive) : les parties de l'interface chargées à la demande
  (fenêtres d'import Deck, de rapport…) sont cherchées là où l'application est installée, et non toujours dans
  `/apps/` (erreur 404 auparavant).
- **Vérification** : le contrôle Collectives trouve le dossier des collectifs quelle que soit la langue du compte.

## 1.21.1 — 2026-11-24

- **Tâches** : les tâches de la liste « Mes tâches de projet » se cochent et se replanifient aussi depuis les clients
  qui lisent les droits au niveau de la liste, comme le module Tâches du webmail (1.182). La création et la
  suppression restent réservées aux listes des projets.
- **Element** : le point du matin (retards, échéances du jour et du lendemain) est aussi publié dans le salon Element du
  projet, sans les commandes propres au bot Talk. Réglage d'administration « Point du matin dans le salon Element ».
- **Vérification** : le script contrôle aussi les listes de tâches de projet dans le webmail (38 vérifications).

## 1.21.0 — 2026-11-24

- **Forms** :
  - suivi des demandes : la personne qui a répondu est prévenue quand sa demande est prise en charge, traitée ou
    annulée (notification, ou e-mail si elle a laissé son adresse) ;
  - carte « Demandes reçues » dans la synthèse.
- **Tables** :
  - table de suivi synchronisée dans les deux sens : lignes modifiées ou ajoutées dans Tables reportées sur les
    tâches, et changements des tâches reportés dans leur ligne ;
  - la table est modifiable par les membres.
- **Vérification** : script `tests/integration/verifier_integrations.py`, qui contrôle toutes les intégrations en une
  passe (avec un volet interface `verifier_interface.js`).
- **Corrections trouvées par ce script** :
  - le flux Activité « Projets » perdait les événements « pièce jointe ajoutée » pour un fichier déposé dans le
    dossier du projet sans tâche ;
  - le plan de charge renvoyait une erreur 500 sans période ; il prend maintenant par défaut le mois en cours et les
    deux suivants.

## 1.20.1 — 2026-11-24

- **Agenda** : chaque événement de tâche porte son avancement et son statut (`X-GESTIONPROJETS-PROGRESS`,
  `X-GESTIONPROJETS-STATUS`), affichés par l'agenda du webmail (« Maquettes (60 %) »). Le suffixe d'avancement est
  ignoré si un agenda le renvoie dans le titre.
- **Fichiers** : pas de demande d'aperçu pour les fichiers qui n'en ont pas (tableaux blancs, Markdown…).

## 1.20.0 — 2026-11-24

- **Notes** : cases à cocher synchronisées dans les deux sens entre les actions des notes et les tâches. Cela vaut
  aussi pour les pages Collectives et les documents Text qui citent des tâches.
- **Collectives** : page « Suivi du projet » tenue à jour dans le collectif (avancement, retards, échéances,
  jalons), avec des actions à cocher qui terminent les tâches.

## 1.19.0 — 2026-11-24

- **Files** :
  - les fichiers déposés dans le dossier du projet, par n'importe quel moyen, deviennent des pièces jointes du
    projet, ou de la tâche s'ils sont dans le sous-dossier « #n° » de la tâche ;
  - renommage, déplacement et suppression sont suivis ;
  - un bandeau du projet s'affiche en tête de son dossier dans Fichiers.
- **Photos** : l'album du projet se tient à jour tout seul. Les nouvelles images et vidéos du dossier y sont
  ajoutées, et les collaborateurs suivent l'équipe.

## 1.18.0 — 2026-11-24

- **Talk** : nouvelles commandes `!fait` (terminer une tâche par numéro ou titre), `!échéances` et `!réunion`
  (réunion planifiée dans la conversation, invitations à l'équipe) ; point du matin dans la conversation
  (retards et échéances du jour et du lendemain, jours ouvrés, heure réglable)
- **Mail** : envoi du rapport d'avancement depuis le compte de l'application Mail de l'utilisateur (son adresse,
  copie dans ses éléments envoyés), via l'API Mail Provider de Nextcloud

## 1.17.0 — 2026-11-24

- **Deck** : synchronisation dans les deux sens avec le tableau associé. Les cartes modifiées dans Deck (titre,
  colonne, « terminé », échéance, description, personnes assignées) mettent à jour leur tâche, une carte créée dans
  Deck crée une tâche, une carte supprimée est dissociée ; titre, statut et échéance d'une tâche sont reportés
  aussitôt sur sa carte
- **Tâches** : liste « Mes tâches de projet » avec les tâches affectées à chacun dans tous ses projets (modifiable :
  cocher, échéance, priorité, avancement)

## 1.16.0 — 2026-11-24

- **Agenda** : réunions du projet planifiées dans l'agenda personnel de l'organisateur avec invitations envoyées par
  Nextcloud (équipe, parties prenantes, lien Talk) ; carte « Réunions » avec les prochaines réunions du projet
- **Contacts** : carnet d'adresses CardDAV « Projet : <nom> » en lecture seule (parties prenantes, équipe en option),
  visible dans Contacts et synchronisé sur les appareils

## 1.15.0 — 2026-11-24

- **Talk** : commandes du bot dans la conversation du projet (`!tâche`, `!statut`, `!mes-tâches`, `!aide`) ;
  « Créer une tâche de projet » dans le menu des messages
- **Files** : action « Joindre à un projet… » et onglet « Projets » de la barre latérale

## 1.14.0 — 2026-11-24

- **Whiteboard** : tableaux blancs du projet (dossier partagé, rattachés au projet ou à une tâche) à partir de modèles :
  vierge, brainstorming, rétrospective, Kanban et frise générés à partir des tâches du projet

## 1.13.0 — 2026-11-24

- **News** : flux de veille du projet gérés par les gestionnaires, abonnement de chaque membre dans News (dossier
  « Projet - <nom> »), derniers articles dans la synthèse, création de tâche à partir d'un article
- **Webmail Exchange** : « Écrire à l'équipe » et « Écrire » ouvrent le webmail (application `webmail`) s'il est installé
- Correctif : date de clôture des sondages

## 1.12.0 — 2026-11-24

- **Analytics** : source de données « Gestion de projets » (portefeuille, tâches par statut, temps par personne et
  par mois, dépenses Cospend, images par étiquette) limitée aux projets de l'utilisateur, modèles de rapport,
  bouton Analytics dans le portefeuille
- **Recognize** : étiquettes des images (dont celles de Recognize) sur les pièces jointes, filtre par étiquette,
  suivi des images en attente d'analyse

## 1.11.0 — 2026-11-24

- **Maps** : carte du projet créée dans le dossier du projet (visible par l'équipe dans « Mes cartes »), carte Lieux
  dans la synthèse avec ajout par adresse ou coordonnées
- **Polls** : sondages de dates et de décision créés depuis le projet et partagés avec l'équipe, résultats dans la
  synthèse, transformation du résultat en jalon ou en tâche

## 1.10.0 — 2026-11-24

- Onglet **Liens et accès**
- **Bookmarks** : dossier de signets du projet partagé avec l'équipe (écriture pour les membres), ajout et retrait de liens
- **Passwords** : accès du projet créés dans Passwords et partagés en lecture avec l'équipe ; copie de l'identifiant et
  du mot de passe depuis son propre coffre ; aucun secret ne transite par l'application (table `gp_credentials` sans secret)

## 1.9.0 — 2026-11-23

- **Cospend** : projet de dépenses créé ou associé, équipe ajoutée comme membres et partages selon le rôle ;
  dépenses ajoutées au coût du projet (indicateur coût / budget, santé, rapport par e-mail), carte Dépenses dans la
  synthèse, dépenses saisies depuis une tâche et rattachées à celle-ci

## 1.8.0 — 2026-11-23

- **Text** : éditeur riche des descriptions de tâches et de projets ; documents de projet créés à partir de modèles
  (note de cadrage, spécification, compte rendu, rétrospective) et ouverts dans Text pour une édition collaborative
- **Photos** : album collaboratif du projet partagé avec l'équipe et alimenté par les images jointes (synchronisation répétable)
- **Visionneuse** : ouverture des pièces jointes dans la visionneuse Nextcloud ; vue galerie des images du projet

## 1.7.0 — 2026-11-23

- **Tâches** : liste de tâches CalDAV (VTODO) par projet pour l'application Tâches et les clients de tâches,
  avec hiérarchie, statut, avancement, priorité et dates ; modification, création (sous-tâches comprises) et
  suppression depuis Tâches, selon les droits
- **Notes** : onglet Notes du projet (catégorie « Projets/<nom> »), modèle de compte rendu de réunion,
  conversion des actions `- [ ]` en tâches avec affectation (`@identifiant`) et échéance, liens ajoutés à la note

## 1.6.0 — 2026-11-23

- **Contacts** : parties prenantes du projet (clients, fournisseurs, partenaires…) issues des carnets d'adresses,
  avec rôle, e-mail, téléphone et lien vers Contacts ; projets en commun dans le menu contact de Nextcloud
- **Mail** : rapport d'avancement envoyé par e-mail à l'équipe et aux parties prenantes ; « Écrire à l'équipe »
  et « Écrire » via l'éditeur de l'application Mail ; création de tâches depuis un e-mail (« Créer un événement »)
- **Agenda** : la création d'un événement dans l'agenda d'un projet crée une tâche
- En-tête du projet : les applications associées sont regroupées dans un menu « Applications »

## 1.5.0 — 2026-11-23

- **Formulaires** : formulaire de demandes par projet (créé et partagé avec l'équipe, ou formulaire existant) ;
  chaque réponse crée une tâche (titre, description, priorité, échéance) et notifie les gestionnaires
- **Tables** : table de suivi du projet (une ligne par tâche, 15 colonnes) partagée en lecture avec l'équipe,
  synchronisation répétable

## 1.4.0 — 2026-11-23

- **Talk** : participants de la conversation synchronisés avec l'équipe du projet (utilisateurs et groupes),
  bot « Gestion de projets » qui publie les événements du projet dans la conversation (avec fiche de la tâche),
  événements publiés paramétrables par l'administrateur
- **Collectives** : création d'un espace de documentation par projet (équipe Teams, pages de départ configurables)
  ou association d'un collectif existant, bouton « Documentation » ; nouveaux membres ajoutés automatiquement

## 1.3.0 — 2026-11-23

- **Agenda** : un agenda CalDAV natif par projet pour chaque membre (application Agenda, Thunderbird, DAVx⁵,
  iOS/macOS…). Déplacer ou renommer un événement replanifie ou renomme la tâche, avec propagation des dépendances.
  Lecture seule pour les lecteurs
- **Deck** : import d'un tableau Deck (nouveau projet ou projet existant) et synchronisation répétable d'un projet
  vers un tableau Deck (colonnes par statut, échéances, étiquettes, affectations, équipe), bouton « Ouvrir dans Deck »
- Options d'administration pour activer ou désactiver ces intégrations

## 1.2.0 — 2026-11-23

- Widget de synthèse du projet épinglé automatiquement dans le salon Element / Matrix (avancement, jalons,
  échéances, retards, tâches terminées, liens vers le projet et le Gantt), accessible par un lien secret révocable
- Commande `/addwidget` prête à copier pour ajouter le widget à d'autres salons ou discussions
- Option d'administration pour activer ou désactiver les widgets

## 1.1.0 — 2026-11-23

- Intégration **Element / Matrix** : création ou association d'un salon par projet, invitation automatique
  des membres (groupes compris), publication des événements choisis (tâches, statuts, commentaires,
  pièces jointes, membres, retards et échéances), ouverture du salon dans l'app Element de Nextcloud
- Paramètres d'administration Matrix avec test de connexion ; jeton stocké comme valeur sensible
- Statut des phases déduit de leurs sous-tâches

## 1.0.0 — 2026-11-23

Première version.

- Projets : code, couleur, statut, dates, budget, archivage, duplication (modèle), transfert de propriété
- Équipe : utilisateurs et groupes Nextcloud (LDAP/AD compris), rôles gestionnaire / membre / lecteur
- Tâches hiérarchiques (phases, tâches, sous-tâches, jalons), WBS, priorités, étiquettes, checklists
- Cumul automatique des dates, de l'avancement et du statut des phases
- Gantt interactif : glisser/redimensionner, dépendances FD/DD/FF/DF avec décalage, replanification
  automatique des successeurs, chemin critique et marges, zoom jour/semaine/mois/trimestre
- Kanban par statut (glisser-déposer), liste WBS filtrable, calendrier mensuel, planning global
- Ressources (personnes, matériel, prestataires), capacités, taux horaires, plan de charge
- Suivi du temps, coûts, tableau de bord du projet (santé, avancement prévu/réel, budget)
- Pièces jointes dans Nextcloud Files (dossier de projet partagé automatiquement, liaison de fichiers existants)
- Intégrations : Activité, Notifications, Commentaires, Tableau de bord, Recherche unifiée,
  aperçus de liens / Smart Picker, Talk, flux iCalendar pour Agenda, rappels d'échéance
