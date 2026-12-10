# Gestion de projets pour Nextcloud

Application Nextcloud de **gestion de projets avancée**, pensée pour aller bien au-delà du gestionnaire de
tâches intégré : planning de Gantt avec dépendances et chemin critique, Kanban, gestion des ressources et
plan de charge, suivi du temps et des coûts, pièces jointes dans Nextcloud Files et historique complet.

Elle s'appuie entièrement sur les comptes et groupes Nextcloud : **les utilisateurs et groupes LDAP / Active
Directory, SAML, etc. sont pris en charge nativement**, sans configuration supplémentaire.

| Gantt | Kanban |
|---|---|
| ![Gantt](docs/screenshots/gantt.png) | ![Kanban](docs/screenshots/kanban.png) |
| **Synthèse du projet** | **Détail d'une tâche** |
| ![Synthèse](docs/screenshots/overview.png) | ![Tâche](docs/screenshots/task.png) |

## Fonctionnalités

### Projets et équipe
- **Modules à la carte** : chaque projet choisit les onglets affichés dans sa barre de menu (Gantt, Finances,
  Réunion, Risques…), à la création ou plus tard ; présélection « Essentiel », données conservées
- Projets avec code, couleur, statut (planifié, actif, en pause, terminé, annulé), dates, budget
- Membres **utilisateurs ou groupes** Nextcloud (LDAP/AD compris) avec rôles :
  - **Gestionnaire** : gère le projet, l'équipe, les étiquettes, peut tout modifier
  - **Membre** : crée et modifie les tâches, joint des fichiers, saisit du temps
  - **Lecteur** : consulte et commente
- Archivage (lecture seule), duplication d'un projet comme modèle (avec décalage des dates), transfert de propriété
- Portefeuille multi-projets et planning global

### Classement des projets

- Dans la barre latérale, **dossiers** pour ranger les projets (bouton « Nouveau dossier » à côté de « Projets »,
  menu « … » d'un projet › *Ranger dans un dossier*), dossiers repliables, renommables et supprimables.
- **Monter / Descendre** les projets et les dossiers (menu « … »). Le classement est propre à chaque utilisateur et le
  portefeuille suit le même ordre, regroupé par dossier.
- **Dossiers d'équipe** (icône dossier avec une personne) : communs à tous, chacun y voit les projets auxquels il a
  accès. Ceux qui peuvent créer des projets les créent (« Nouveau dossier d'équipe »), les renomment, les suppriment,
  y rangent les projets dont ils sont responsables (menu « … » › *Nom (équipe)*) et y fixent l'ordre ; chacun choisit
  leur place dans sa propre liste.

### Tâches
- **Tâches sans date de fin** quand la durée n'est pas connue (« À définir », barre ouverte dans le Gantt) ; la fin se
  fixe plus tard depuis le panneau de la tâche, la fiche mobile ou en tirant la barre du Gantt
- Hiérarchie libre : **phases, tâches, sous-tâches, jalons**, numérotation WBS (1, 1.1, 1.2…)
- Statuts (à faire, en cours, en revue, bloquée, terminée, annulée), priorités, étiquettes colorées
- Description en Markdown, **checklists**, charge estimée, avancement
- Dates, avancement et statut des phases **calculés automatiquement** à partir des sous-tâches
- Vues : **liste WBS** filtrable, **Kanban** (glisser-déposer), **Gantt**, **calendrier** mensuel
- Export CSV

### Liste des tâches : actions groupées, regroupement et vues
- Par défaut, seules les tâches **non terminées** sont affichées ; le menu « Non terminées / Terminées / Toutes les
  tâches » (avec leur nombre) permet de voir les autres, en gardant l'arborescence des phases
- **Actions groupées** : cochez des tâches (Maj+clic pour une plage, case d'en-tête pour tout) ; la barre d'actions
  change d'un coup le statut, la priorité, les personnes (ajouter, retirer, remplacer), les étiquettes, décale les
  dates de N jours, déplace sous une phase ou supprime. Chaque tâche suit les mêmes règles qu'une modification à
  l'unité (droits, validation, historique, notifications) ; une tâche refusée n'empêche pas les autres.
  Le rond ✓ devant chaque tâche la marque terminée.
- **Regrouper** la liste par personne, étiquette, statut, priorité ou échéance (en retard, cette semaine, semaine
  prochaine, plus tard, sans échéance, terminées), avec pour chaque groupe le nombre de tâches, les retards,
  l'avancement moyen et les heures estimées et passées.
- **Vues enregistrées** : filtres et regroupement sous un nom (« Sécurité – en retard »), personnelles ou partagées
  avec l'équipe ; une vue partagée se modifie par son auteur ou un gestionnaire.

### Chronomètre de temps
- Bouton ▶ sur chaque tâche (liste, Mes tâches, onglet Temps de la tâche) : le chronomètre s'affiche en haut de la
  navigation et continue d'une page à l'autre (et d'un appareil à l'autre). ⏹ enregistre le temps dans la feuille
  de temps de la tâche, à la date du démarrage. Démarrer sur une autre tâche enregistre la précédente.
- Moins d'une minute n'est pas enregistré ; au-delà de 12 heures (chronomètre oublié), la durée est demandée.
  « Arrêter en corrigeant la durée… » et « Abandonner » sont dans le menu du chronomètre.

### Récapitulatif hebdomadaire
- Chaque semaine, le jour choisi (lundi par défaut, vers 7 h réglable par l'administrateur) : tâches à terminer dans
  la semaine, retards, autres tâches en cours, tâches à valider, jalons des 14 jours et activité des projets
  (modifications des autres, tâches créées, commentaires, fichiers), avec un lien vers chaque tâche.
- Par e-mail, par notification Nextcloud ou les deux, ou désactivé : **Paramètres personnels → Gestion de projets**,
  avec un bouton « M'envoyer un aperçu maintenant ». Rien n'est envoyé une semaine sans rien à signaler.

### Équipements, QR codes et maintenance préventive
- Onglet **Équipements** du projet : fiche de chaque équipement (code, catégorie, emplacement, prestataire, contrat,
  n° de série, mise en service, notes), recherche, filtre par catégorie et « maintenance à prévoir (30 j) ».
- **QR code** sur la fiche et **planche d'étiquettes** à imprimer (A4, 3 par ligne, avec code, nom et emplacement).
  L'étiquette ouvre, sur le téléphone du technicien connecté, une page adaptée : fiche, prochaine maintenance,
  interventions en cours (« Terminer » d'un geste) et **« Signaler une intervention »** avec photos prises sur place
  (jointes à la tâche). Le lien de l'étiquette reste valable si l'équipement change de nom.
- **Plans de maintenance préventive** (réglementaires ou non) : tous les N jours, semaines, mois ou ans, responsable,
  points de contrôle. La tâche de chaque échéance est créée automatiquement N jours avant (14 par défaut), affectée
  au responsable, avec sa checklist ; quand elle est terminée, l'échéance suivante est calculée (fin de mois gardée).
- Chaque tâche peut être reliée à un équipement (fenêtre « Nouvelle tâche ») ; l'historique des interventions est sur
  la fiche, et le panneau de la tâche rappelle l'équipement.

### Automatisations (« quand… si… alors… »)
- Onglet **Automatisations** (règles créées par les gestionnaires) : **quand** une tâche est créée, change de statut
  (vers un statut donné), reçoit une étiquette, est affectée, est en retard de N jours ou arrive à échéance dans
  N jours ; **si** elle porte une étiquette, a une priorité minimale, un titre contenant…, est liée à un équipement ;
  **alors** changer la priorité ou le statut, affecter, étiqueter, ajouter une checklist, fixer l'échéance à J+N,
  prévenir (personnes affectées, gestionnaires, propriétaire, toute l'équipe ou une personne) ou publier dans les
  messageries du projet (Element, Talk, Mattermost, Rocket.Chat), avec {task}, {project}, {due}, {status}, {url}.
- Modèles prêts à l'emploi (tâches « Sécurité » prioritaires, escalade des retards, checklist de réception, priorité
  critique annoncée), historique des exécutions. Les actions passent par les mêmes règles qu'une modification
  manuelle, au nom de l'auteur ; une règle ne déclenche pas les autres (pas de boucle).

### Absences et capacité réelle
- Page **Absences** : congés, formations, maladie, autres absences et astreintes (pour information), en planning sur
  8 semaines et en liste. Chacun saisit les siennes ; les responsables des ressources, celles de toute l'équipe.
- **Import depuis l'agenda Nextcloud** (paramètres personnels) : un agenda dédié, ou tous les agendas en ne gardant que
  les événements « congés », « RTT », « formation », « absent »… ; mis à jour toutes les 6 heures.
- **Plan de charge** : capacité nulle les jours d'absence (case hachurée 🏖), surcharge si du travail y est prévu.
- **À l'affectation** (panneau de la tâche, fenêtre « Nouvelle tâche ») : avertissement si la personne est absente
  pendant la tâche, et « Proposer un remplaçant » (membres de l'équipe disponibles, les moins chargés d'abord).

### Météo des projets
- Carte **Météo de la semaine** sur la synthèse du projet : ☀️ tout va bien, ⛅ vigilance, 🌧️ difficultés, ⛈️ critique,
  avec un commentaire, par les gestionnaires ; historique des semaines précédentes.
- **Portefeuille** : météo de chaque projet avec sa tendance (↗ ↘) ; page **Météo des projets** : compteurs, projets
  du plus critique au plus serein, commentaires, avancement, retards.
- **Synthèse hebdomadaire par e-mail** à la direction (administration : jour, heure, destinataires « group:… »,
  « user:… » ou adresses), avec la veille un rappel aux responsables qui n'ont pas encore donné la météo.

### Application mobile (iPhone et Android)

Une web-app à installer sur l'écran d'accueil, sans passer par l'App Store : `https://votre-nextcloud/apps/gestionprojets/m`
(ou *Sur votre téléphone* dans la navigation de l'application, avec un QR code).

- **iPhone** : ouvrir l'adresse dans Safari → bouton Partager → *Sur l'écran d'accueil*, puis se connecter dans
  l'application. **Android** : Chrome → menu ⋮ → *Installer l'application*.
- Onglets *Aujourd'hui* (en retard, aujourd'hui, cette semaine, à valider), *Projets* (météo, avancement, tâches,
  équipements, activité), *Scanner* (QR codes des équipements), *Alertes* et *Moi*.
- Fiche tâche : statut en un geste, avancement, checklist, photos prises avec le téléphone, commentaires,
  chronomètre et saisie de temps, validation ou refus, « me l'affecter ».
- Nouvelle tâche et signalement d'intervention sur un équipement, avec photos ; déclaration d'absences.
- **Hors connexion** : les dernières données restent consultables et les modifications sont envoyées au retour du
  réseau (bandeau « en attente »).
- **Notifications push** (onglet *Moi* → *Activer les notifications*) : affectations, commentaires, échéances,
  validations… même application fermée. Sur iPhone, iOS 16.4 ou plus récent et application installée sur l'écran
  d'accueil sont nécessaires. Le serveur doit pouvoir joindre les services push d'Apple, Google et Mozilla en HTTPS.

### Rapport d'intervention signé

Depuis la web-app mobile, sur une tâche : *Rédiger le rapport et faire signer*.

- Travaux réalisés, pièces et fournitures, durée, photos avant et après l'intervention.
- Signature du client au doigt (ou « client absent »), puis **PDF** généré automatiquement : rangé avec la tâche
  dans le dossier du projet, envoyé au client par e-mail s'il a donné son adresse, visible sur la fiche de
  l'équipement. En option : temps saisi dans les feuilles de temps et tâche terminée.
- Le brouillon reste sur le téléphone ; signé hors connexion, le rapport part au retour du réseau.
- Sur ordinateur, les rapports sont listés dans l'onglet *Fichiers* de la tâche (renvoi par e-mail).

### Feuilles de temps à valider

Page *Feuilles de temps* : la semaine par tâche et par jour, les heures attendues (absences déduites), la saisie
rapide et l'historique.

- Chacun **soumet** sa semaine ; elle est alors verrouillée (rappel possible tant qu'elle n'est pas validée).
- Les **valideurs** (administrateurs et groupes choisis dans les paramètres d'administration) voient les feuilles en
  attente et le suivi de la semaine, valident ou renvoient avec un commentaire, et exportent un **CSV** (paie,
  facturation). Notifications à chaque étape, relance le lundi des semaines non soumises.

### Suivi financier

Onglet *Finances* du projet :

- **Budget** (celui du projet, sinon la somme des tâches : budget saisi, ou charge estimée × taux horaire),
  **coût réel** (temps × taux horaire, plus les dépenses Cospend), **travail réalisé** (valeur acquise) et **coût
  prévu à la fin**, avec une lecture en clair (« on dépense plus vite qu'on n'avance », retard sur le planning).
- Courbe du budget prévu et du coût réel, détail par phase, heures facturables et montant à refacturer (taux de
  refacturation du projet).
- **Alertes** aux responsables à 80 % et 100 % du budget (seuils réglables) et en cas de dépassement prévu.

### Nivellement de la charge et dépendances entre projets

- Dans le *Plan de charge* (global ou du projet) : les surcharges des prochaines semaines, absences comprises, et
  des solutions simulées à appliquer en un clic : **décaler** une tâche dans sa marge (sans repousser la fin du
  projet), l'**allonger** pour lisser la charge, ou la **confier** à un membre disponible de l'équipe.
- Dans le panneau d'une tâche : *Dépendances avec d'autres projets*. La tâche attend la fin d'une tâche d'un autre
  projet (avec un délai éventuel) ; si celle-ci est repoussée, la tâche et ses successeurs suivent et les
  responsables sont prévenus.

### Portail client

- Onglet *Portail client* du projet : un **lien secret** par client, sans compte Nextcloud (options par lien :
  avancement et dates, jalons, tâches en cours, rapports d'intervention signés, validation des livrables, dépôt de
  documents, messages ; expiration ; envoi du lien par e-mail ; révocation).
- **Validation des livrables** : cochez *Validation par le client* dans une tâche puis passez-la *En revue* ; le client
  la valide (tâche terminée) ou la refuse avec un commentaire (tâche repassée *En cours*). Les responsables sont
  prévenus.
- Les **documents** déposés arrivent dans le dossier du projet (*Documents du client*), les **messages** dans le fil de
  l'onglet, où l'équipe répond (copie par e-mail au client si son adresse est connue).

### Modèles de projets

- Menu d'un projet › *Enregistrer comme modèle* : phases, tâches, checklists, durées, dépendances, étiquettes, modules
  affichés, automatisations, contrats et équipe sont repris.
- *Nouveau projet* › *Partir d'un modèle* : choisissez la date de démarrage, toutes les dates sont recalées ; l'équipe
  du modèle peut être reprise. Les modèles sont listés en bas du portefeuille (ils n'apparaissent pas parmi les
  projets et ne déclenchent ni rappel ni notification).

### E-mail → tâche

- L'administrateur relie une **boîte aux lettres** (IMAP, ex. `projets@votre-domaine.fr`) relevée toutes les 5 minutes.
- Le projet est désigné par l'adresse `projets+CODE@votre-domaine.fr` ou par `[CODE]` dans l'objet (sinon, projet par
  défaut ou message ignoré). La tâche reprend l'objet, le texte et les **pièces jointes** ; l'expéditeur est enregistré
  comme demandeur.
- L'expéditeur reçoit un **accusé de réception** avec la référence `[#123]` ; ses **réponses** deviennent des
  commentaires de la tâche ; il est prévenu quand sa demande est **prise en charge** puis **terminée**.
- Réponses automatiques ignorées, messages déjà traités jamais dupliqués, journal des derniers messages dans
  l'administration.

### Stock de pièces

- Page *Stock de pièces* : catalogue (référence, unité, emplacement, fournisseur, seuil d'alerte), valeur du stock au
  **coût moyen pondéré**, entrées, sorties imputées à un projet, inventaires, historique, export CSV.
- Dans le **rapport d'intervention** (mobile), les pièces choisies dans la liste du catalogue sont **déduites du stock**
  à la signature et leur coût est compté dans les **finances** du projet.
- Sous le seuil : **alerte** aux gestionnaires du stock (groupes choisis par l'administrateur) et liste *À commander*
  avec la quantité suggérée.

### Contrats de maintenance et délais (SLA)

- Onglet *Délais (SLA)* : contrats du projet avec les délais garantis de **prise en charge** et de **résolution** par
  priorité, en **heures ouvrées** (jours travaillés des réglages, heures d'ouverture du contrat), période de validité.
- Les demandes concernées (toutes les tâches, ou interventions et demandes reçues par e-mail / portail) reçoivent leurs
  échéances ; **compte à rebours** dans la liste, le panneau de la tâche et le mobile. Prise en charge : premier passage
  hors *À faire* ou premier commentaire de l'équipe ; résolution : tâche terminée.
- **Alertes** à 75 % du délai écoulé puis au dépassement ; **tableau mensuel** du respect des délais et export CSV.

### Réunion d'équipe (avec Element / Matrix)
- Onglet **Réunion** du projet : choix des participants et de la date de la prochaine réunion, puis **Démarrer**.
  La revue est guidée : tâches terminées depuis la dernière réunion, en retard, bloquées, à échéance d'ici la
  prochaine réunion et autres tâches modifiées. Statut et avancement se changent sur place, une **note de séance**
  par tâche ; à droite, **décisions**, **actions** (chaque action crée une tâche, avec responsable et échéance) et
  remarques.
- **Dans le salon Element du projet** : l'ordre du jour est publié au démarrage ; chaque note, décision et action est
  ajoutée dans le **fil** de ce message. L'équipe peut y répondre depuis Element : « décision : … », « action :
  Titre @personne 05/12 » (la tâche est créée et affectée) ou une simple remarque. Les réponses sont reprises dans la
  réunion (automatiquement toutes les 20 secondes, ou « Reprendre les réponses Element ») avec leur auteur (compte
  Matrix relié, sinon modèle d'identifiant).
- **Terminer** : le compte rendu (avancement, points par rubrique avec les notes, décisions, actions avec lien vers
  les tâches, remarques du fil, prochaine réunion) est enregistré en Markdown dans le dossier « Comptes rendus » du
  projet, publié dans le fil et annoncé dans le salon, et peut être envoyé par e-mail aux participants.
  Sans salon Element, la réunion se tient uniquement dans Gestion de projets.

### Planification (Gantt)
- Glisser une barre pour la déplacer, ses bords pour la redimensionner
- **Dépendances** fin→début, début→début, fin→fin, début→fin, avec avance/retard en jours,
  créées en tirant le point ● d'une barre vers une autre
- **Replanification automatique** des tâches dépendantes, détection des boucles
- **Chemin critique** et marge de chaque tâche
- Zoom jour / semaine / mois / trimestre, jours non ouvrés grisés, ligne « aujourd'hui »

### Échanges avec MS Project et Excel
- **Importer un planning (MS Project, Excel, CSV)…** (menu ⋯ du projet) :
  - **MS Project** : fichier XML (dans MS Project, *Enregistrer sous → Format XML* ; ProjectLibre et GanttProject
    savent aussi l'exporter) : tâches, phases (récapitulatives), jalons, hiérarchie, dates, avancement, priorité,
    charge, notes, **dépendances** (fin-début, début-début, fin-fin, début-fin, avec décalage) et personnes affectées
    (rapprochées par identifiant, e-mail ou nom) ;
  - **Excel (.xlsx)** et **CSV** : première ligne d'en-têtes reconnue en français ou en anglais (Titre / Tâche / Nom,
    Début, Fin / Échéance, Statut, Priorité, Responsable, Avancement, Charge, Niveau ou Parent, Jalon, Étiquettes,
    Description) ; dates JJ/MM/AAAA, AAAA-MM-JJ ou dates Excel ; CSV séparé par point-virgule, virgule ou tabulation.
- **Exporter vers MS Project (.xml)** : planning complet (hiérarchie, dates, durées, jalons, avancement, dépendances,
  ressources), à ouvrir dans MS Project ou ProjectLibre.
- **Exporter vers Excel (.xlsx)** : une ligne par tâche dans l'ordre du plan (n°, niveau, titre, type, statut,
  priorité, dates au format date d'Excel, avancement, charge, responsables, parent, étiquettes, description).

### Comptes de messagerie
- Chacun peut renseigner ses comptes **Element / Matrix**, **Mattermost** et **Rocket.Chat** dans ses paramètres
  personnels → Gestion de projets ; un administrateur peut les saisir pour tous (paramètres d'administration).
- Ces comptes sont **prioritaires** sur le rapprochement automatique (modèle d'identifiant Matrix, même nom
  d'utilisateur, même e-mail) : invitations dans les salons et canaux, et reconnaissance de l'auteur des commandes
  `/projet` et `!projet`. Un même compte ne peut pas être relié à deux utilisateurs. Pour Rocket.Chat, le bot n'a
  alors plus besoin de droits d'administration pour retrouver les membres.

![Comptes de messagerie](docs/capture-comptes-messagerie.png)

### Circuit de validation
- Dans le détail d'une tâche, **Validateur** : la personne qui doit approuver la tâche avant sa clôture.
- Passer la tâche **« En revue »** demande sa décision au validateur (notification, rubrique **« À valider »** de
  « Mes tâches », ⏳ dans la liste et le Kanban). Tant qu'il n'a pas approuvé, personne d'autre ne peut la terminer.
- **Approuver** termine la tâche ; **Refuser** exige un motif et la renvoie « En cours » (👎 et motif affichés).
  Personnes affectées et auteur sont prévenus ; tout est tracé dans l'historique, et peut être publié dans les
  messageries (événements « validation demandée », « tâche approuvée », « tâche refusée »).

![Validation d'une tâche](docs/capture-validation.png)

### Tâches récurrentes
- Dans le détail d'une tâche, **Répéter** : chaque jour, semaine, mois ou année, tous les *n*, jusqu'à une date
  facultative. Les tâches récurrentes sont marquées 🔁 dans la liste et le Kanban.
- Quand une occurrence est **terminée** (dans l'application, depuis Deck, Tâches, Talk `!fait`, Tables…),
  l'occurrence suivante est créée avec la même description, priorité, charge, étiquettes et affectations, sa liste de
  contrôle décochée et ses dates décalées (durée conservée ; une échéance au 31 revient au 31, ou au dernier jour
  des mois plus courts). Rouvrir puis terminer à nouveau ne crée pas de doublon.

### Registre des risques
- Onglet **Risques** : chaque risque a une catégorie, une **probabilité** et un **impact** (1 à 5), d'où sa
  **criticité** (faible, moyenne, élevée, critique au-delà de 15/25), un responsable, une réponse (éviter, réduire,
  transférer, accepter), un plan d'action et une date de revue.
- **Matrice 5 × 5** des risques ouverts (un clic sur une case filtre le registre) et synthèse par criticité ;
  carte « Risques » dans la vue d'ensemble.
- **Tâche de traitement** créée en un clic depuis le risque, affectée à son responsable (le risque passe « en
  traitement »). Un risque **survenu** devient un problème suivi dans le registre.
- Le responsable est **prévenu** quand on lui confie un risque et le jour de la revue ; un risque **critique** ou
  **survenu** peut être publié dans Talk, Element, Mattermost et Rocket.Chat (événements choisis par l'administrateur).

![Registre des risques](docs/capture-registre-risques.png)

### Planning de référence et écarts
- **Figer le planning** (Gantt ou vue d'ensemble, gestionnaires) : les dates de toutes les tâches sont enregistrées
  sous un nom (« Lancement », « Avenant n° 1 »…). Plusieurs plannings peuvent être gardés ; l'un d'eux sert de
  référence.
- **Gantt** : sous chaque barre, la barre hachurée des dates de référence ; à côté du titre, l'écart de fin en jours
  (« +6 j » en rouge, « −2 j » en vert, « nouv. » pour une tâche ajoutée depuis).
- **Vue d'ensemble** : écart de fin du projet, tâches en retard, jalons décalés (dates de référence → actuelles),
  tâches ajoutées ou retirées ; choix de la référence et suppression des anciens plannings.
- **Portefeuille** : écart de fin de chaque projet par rapport à sa référence (« 📌 +12 j »).

![Planning de référence dans le Gantt](docs/capture-planning-reference-gantt.png)

### Ressources, temps et coûts
- Ressources de type **personne** (compte Nextcloud), **matériel** ou **prestataire externe**
- Capacité journalière, taux horaire, couleur, activation
- Affectation de plusieurs ressources par tâche avec **pourcentage d'allocation**
- **Plan de charge** (par jour ou par semaine) tous projets confondus ou par projet, détection des surcharges
- **Feuilles de temps** par tâche, synthèses par personne et par tâche, export CSV
- Calcul du **coût** (temps × taux horaire) comparé au budget, indicateur de santé du projet

### Pièces jointes
- **Glisser-déposer** de fichiers depuis l'ordinateur directement sur une tâche : sa ligne dans la liste, sa carte
  Kanban, sa ligne du Gantt, « Mes tâches » ou son panneau (sans ouvrir l'onglet « Fichiers »), et dans la fenêtre
  « Nouvelle tâche »
- Un **dossier de projet** est créé dans Nextcloud Files (`Projets/<nom du projet>`) et **partagé
  automatiquement** avec les membres (lecture seule pour les lecteurs)
- Téléversement (glisser-déposer, multi-fichiers) rangé dans un sous-dossier par tâche
- **Liaison de fichiers existants** via le sélecteur de fichiers Nextcloud
- Aperçus, ouverture dans Files, téléchargement contrôlé par les droits du projet
- **Visionneuse Nextcloud** : images, PDF, vidéos et documents s'ouvrent sans quitter l'application ;
  affichage en **galerie** des images du projet

### Timeline et historique
- Journal complet de toutes les actions du projet (création, statut, replanification, affectations,
  commentaires, fichiers, temps…), filtrable, avec historique par tâche
- Commentaires sur les tâches (système de commentaires Nextcloud, mentions `@utilisateur`)

### Intégration Nextcloud
| Fonction Nextcloud | Intégration |
|---|---|
| Utilisateurs / groupes / LDAP | Membres, ressources, recherche dans l'annuaire |
| Files + partage | Dossier de projet partagé dont les fichiers deviennent des pièces jointes, bandeau du projet dans Fichiers, liaison de fichiers |
| Activité | Flux « Projets » avec filtre dédié et réglages de notification par e-mail |
| Notifications | Affectation, ajout à un projet, commentaire / mention, échéance proche ou dépassée |
| Commentaires | Commentaires des tâches |
| Tableau de bord | Widget « Mes tâches de projet » |
| Recherche unifiée | Projets et tâches |
| Smart Picker / aperçus de liens | Aperçu des liens de projets et tâches dans Text, Talk, Collectives, Mail… |
| Talk | Conversation par projet (membres et groupes synchronisés), bot publiant les événements du projet, commandes (!tâche, !fait, !échéances, !réunion…), point du matin |
| Collectives | Espace de documentation par projet, partagé avec l'équipe, pages de départ, page « Suivi du projet » tenue à jour |
| Formulaires (Forms) | Formulaire de demandes par projet : chaque réponse crée une tâche, l'auteur de la demande est prévenu de son traitement |
| Contacts | Parties prenantes du projet issues des carnets d'adresses ; projets en commun dans le menu contact ; carnet d'adresses CardDAV par projet |
| Mail / Webmail | Rapport d'avancement par e-mail (depuis votre compte Mail ou le serveur Nextcloud), écriture à l'équipe via le webmail Exchange ou Mail, création de tâches depuis un e-mail (avec ses pièces jointes depuis le webmail) |
| Tables | Table de suivi des tâches synchronisée dans les deux sens, modifiable par l'équipe |
| **Element / Matrix** | Salon Matrix par projet, invitation automatique des membres, publication des événements, ouverture dans l'app Element de Nextcloud |
| **Rocket.Chat** | Salon privé par projet, membres invités automatiquement, publication des événements et du point du matin, commande `!projet` (webhook sortant) |
| **Mattermost** | Canal privé par projet, membres ajoutés automatiquement, publication des événements et du point du matin, commande `/projet` (mêmes commandes que le bot Talk) |
| Tâches (CalDAV) | Liste de tâches par projet dans Tâches et les clients CalDAV, hiérarchie et modification dans les deux sens, liste « Mes tâches de projet » |
| Notes | Notes et comptes rendus du projet, actions converties en tâches, cases à cocher synchronisées avec les tâches |
| Text | Éditeur riche (Markdown) des descriptions ; documents collaboratifs du projet créés à partir de modèles |
| Analytics | Source de données « Gestion de projets » : portefeuille, tâches par statut, temps, dépenses, étiquettes |
| Recognize | Étiquettes détectées sur les images du projet, filtre par étiquette, suivi des analyses |
| News | Veille du projet : flux RSS/Atom suivis par chaque membre dans News, articles dans la synthèse, transformés en tâches |
| Whiteboard | Tableaux blancs collaboratifs du projet : brainstorming, rétrospective, Kanban et frise générés à partir des tâches |
| Maps | Carte du projet (dossier du projet) visible par l'équipe dans « Mes cartes », lieux du projet dans la synthèse |
| Polls | Sondages du projet (date de réunion, décision) partagés avec l'équipe ; résultat transformé en jalon ou en tâche |
| Bookmarks | Dossier de liens du projet partagé avec l'équipe (onglet Liens et accès) |
| Passwords | Accès du projet rangés dans Passwords et partagés avec l'équipe, copie en un clic, sans que le secret transite par l'application |
| Cospend | Dépenses du projet ajoutées au coût et au budget, saisies depuis les tâches ; équipe synchronisée |
| Photos | Album collaboratif du projet, alimenté automatiquement par les images du dossier, collaborateurs = équipe |
| Visionneuse | Ouverture des pièces jointes (images, PDF, vidéos, documents) dans l'application |
| Agenda (réunions) | Réunions planifiées depuis le projet dans l'agenda de l'organisateur, invitations envoyées par Nextcloud, prochaines réunions dans la synthèse |
| Agenda (CalDAV) | Un agenda par projet dans Agenda et les clients CalDAV, modifiable par glisser-déposer ; abonnement iCal pour l'extérieur |
| Deck | Import d'un tableau en projet, synchronisation dans les deux sens avec un tableau Deck |
| Tâches de fond | Rappels d'échéance quotidiens |

## Réunions (Agenda) et carnet d'adresses (Contacts)

### Réunions du projet
- Carte **Réunions** de la synthèse → **Planifier une réunion** : objet, date et heure, durée, lieu ou réunion en ligne
  dans la conversation Talk du projet, ordre du jour, invités (équipe cochée, parties prenantes au choix).
- La réunion est enregistrée dans **l'agenda personnel** de l'organisateur ; Nextcloud envoie les **invitations**
  (iMIP) : les comptes Nextcloud la reçoivent dans leur agenda, les personnes extérieures par e-mail, et chacun répond
  avec son propre agenda. La description contient le lien du projet (et de la conversation Talk).
- La carte liste les **prochaines réunions du projet** présentes dans vos agendas (90 jours), que vous en soyez
  l'organisateur ou un invité, avec un lien vers l'événement dans l'application Agenda.

![Réunions du projet](docs/screenshots/meetings.png)

### Carnet d'adresses du projet
- Chaque projet fournit un carnet d'adresses CardDAV **« Projet : <nom> »** (lecture seule) avec ses **parties
  prenantes** (nom, e-mail, téléphone, organisation, rôle, notes, lien du projet). Il apparaît dans l'application
  **Contacts** (groupes « Partie prenante » et nom du projet) et se synchronise sur les téléphones et logiciels
  (DAVx⁵, iOS, Thunderbird…) comme les autres carnets.
- Option d'administration : y ajouter l'**équipe** du projet (téléphone, organisation et fonction du profil s'ils
  ne sont pas privés). Désactivée par défaut, car les comptes figurent déjà dans le carnet « Comptes ».

## Intégration Mail et Contacts

### Contacts
- **Parties prenantes** (onglet Équipe) : ajoutez au projet des clients, fournisseurs, partenaires, commanditaires…
  en les recherchant dans vos carnets d'adresses Nextcloud. Chacun a un rôle, et on peut lui écrire, l'appeler
  ou ouvrir sa fiche dans l'application Contacts.
- **Menu contact** de Nextcloud (clic sur l'avatar d'une personne, partout dans Nextcloud) : les projets que vous avez
  en commun avec elle apparaissent et s'ouvrent directement.

### Mail
- **Rapport d'avancement par e-mail** (menu ⋯ du projet, gestionnaires) : choisissez les destinataires parmi l'équipe
  et les parties prenantes, ajoutez un message. Le rapport (avancement réel/prévu, retards, échéances, jalons, tâches
  terminées, lien vers le projet) est envoyé par le serveur de messagerie de Nextcloud, destinataires en copie cachée ;
  les réponses reviennent à l'expéditeur.
- **Depuis votre compte Mail** : si vous avez un compte dans l'application **Mail** de Nextcloud (Nextcloud 30 ou
  plus), le rapport peut partir de **votre propre adresse**, par votre serveur de messagerie. Une copie est rangée
  dans vos éléments envoyés, et les destinataires restent en copie cachée. Le compte est choisi dans la fenêtre
  d'envoi ; l'envoi par le serveur de Nextcloud reste possible.

  ![Choix de l'expéditeur du rapport](docs/screenshots/report-mail.png)
- **Écrire à l'équipe** et **Écrire** à une partie prenante : ouvre un nouveau message pré-rempli (destinataires,
  objet « [CODE] Projet », lien) dans le **webmail Exchange** (application `webmail`) s'il est installé, sinon dans
  l'application **Mail** de Nextcloud, sinon dans votre client de messagerie.
- **Webmail Exchange** : « ⋯ Plus » → « Une tâche de projet… » sur un message crée une tâche dans un projet (objet,
  expéditeur, texte, lien vers le message) et range ses pièces jointes dans le dossier partagé du projet (`E-mails`),
  rattachées à la tâche.
- **Créer une tâche depuis un e-mail** : dans Mail, l'action « Créer un événement » permet de choisir l'agenda
  « Projet : … » ; l'événement devient une tâche du projet (titre, dates, contenu de l'e-mail en description).
  La création d'événements dans l'application Agenda crée de même une tâche.

### Chat (Element)
Le panneau « Nextcloud » des salons du chat Element (dépôt `element`) propose une tuile **Projets** : projets en cours,
tâches ouvertes par statut, partage d'un lien dans le salon et création d'une tâche annoncée dans le salon.

## Intégration Formulaires (Forms)

- **Créer un formulaire de demandes** (menu ⋯ du projet) : un formulaire « Demandes – <projet> » est créé avec les
  questions Objet de la demande, Description, Priorité et Échéance souhaitée, et partagé (droit de répondre) avec
  l'équipe du projet. Les membres ajoutés ensuite y ont aussi accès. On peut aussi **associer un formulaire existant**.
- **Chaque réponse crée automatiquement une tâche** dans le projet, quel que soit l'endroit où le formulaire est
  rempli (application Formulaires, lien, mobile) :
  - le titre vient de la question « Objet / Titre / Sujet » (ou de la première réponse texte) ;
  - la description reprend toutes les réponses ;
  - la priorité et l'échéance sont reconnues ;
  - la personne qui a répondu est l'auteur de la tâche.
- Les gestionnaires du projet sont notifiés, la demande apparaît dans l'historique, l'activité, et dans les
  conversations Talk et Element si elles sont configurées.
- **Suivi des demandes** :
  - la personne qui a répondu est prévenue quand sa demande est prise en charge (en cours, en revue, en attente),
    traitée ou annulée ;
  - si elle a un compte Nextcloud, elle reçoit une notification, avec un lien vers la tâche si elle a accès au projet ;
  - sinon, si le formulaire contient une question « adresse e-mail », elle reçoit un e-mail quand sa demande est
    traitée ou annulée ;
  - réglage d'administration, activé par défaut.
- **Carte « Demandes reçues »** dans la synthèse du projet : demandes à traiter, en cours et traitées, et les dernières
  demandes avec leur auteur.

  ![Demandes reçues par formulaire](docs/screenshots/requests.png)
- Boutons **Formulaire** (répondre) et **Réponses au formulaire** (gestionnaires).

## Intégration Tables

- **Créer / synchroniser la table de suivi** (menu ⋯ du projet) : une table « Projet : <nom> » contenant une ligne par
  tâche (N°, WBS, tâche, phase, type, statut, priorité, début, fin, avancement, charge estimée, temps passé, affectés,
  étiquettes, lien) est créée dans l'application Tables et partagée avec l'équipe : les membres et gestionnaires
  peuvent la modifier, les lecteurs la consultent.
- Idéal pour trier, filtrer, créer des vues et partager un reporting. La synchronisation complète est **répétable** :
  les lignes sont mises à jour, ajoutées ou supprimées pour refléter le projet.
- **Dans les deux sens** (réglage d'administration, activé par défaut) :
  - une ligne modifiée dans Tables met à jour sa tâche : tâche (titre), statut, priorité, début, fin, avancement ;
  - une ligne ajoutée dans la table crée une tâche, et son n° et son lien sont remplis dans la ligne ;
  - une ligne supprimée est seulement dissociée de sa tâche ;
  - en retour, ces champs modifiés dans le projet, ou depuis l'Agenda, Tâches, Deck, Talk…, sont reportés aussitôt
    dans la ligne ;
  - chacun agit avec ses droits dans le projet.
- Le bouton **Tables** de l'en-tête ouvre la table.

## Intégration Talk

- **Créer une conversation Talk** (menu ⋯ du projet) : la conversation porte le nom du projet ; tous les membres y
  sont ajoutés (les groupes comme groupes) et le bouton **Discussion** de l'en-tête l'ouvre. Les personnes ajoutées
  ensuite à l'équipe du projet sont ajoutées à la conversation ; **Synchroniser la conversation Talk** rattrape au besoin.
- Un **bot « Gestion de projets »**, déclaré automatiquement auprès de Talk et activé dans la conversation, y
  **publie les événements du projet** choisis par l'administrateur : tâche créée, changement de statut, affectation,
  commentaire, pièce jointe, nouveau membre, échéance, retard… Chaque message est suivi du lien de la tâche, que
  Talk affiche sous forme de fiche (titre, statut, avancement, échéance).
- Dans Talk comme ailleurs, le **Smart Picker** permet d'insérer un projet ou une tâche dans un message.
- **Commandes** dans la conversation du projet (le bot répond en citant le message ; chacun agit avec ses droits) :

  | Commande | Effet |
  |---|---|
  | `!tâche Envoyer le devis @bob 05/12` | crée la tâche, affectée aux personnes mentionnées de l'équipe, avec l'échéance (date sans année : la prochaine) |
  | `!statut` | avancement réel et prévu, tâches terminées, en retard, bloquées, prochaines échéances |
  | `!mes-tâches` | vos tâches ouvertes dans ce projet avec leur numéro, retards signalés |
  | `!fait 12` · `!fait maquettes` | termine la tâche n° 12, ou celle dont le titre contient le texte (sans tenir compte des accents ; s'il y en a plusieurs, le bot les liste) |
  | `!échéances` | tâches en retard et échéances des 14 prochains jours, avec les personnes affectées |
  | `!réunion Point d'avancement 05/12 14h30 45min` | planifie une réunion dans la conversation (date ou « demain », heure, durée facultative) : elle est enregistrée dans votre agenda et l'équipe reçoit les invitations |
  | `!aide` | la liste des commandes |

- **Point du matin** (jours ouvrés, 8 h par défaut) : le bot publie dans la conversation les tâches en retard et les
  échéances du jour et du lendemain. Rien n'est publié s'il n'y a rien à signaler, ni pour un projet en pause,
  terminé ou archivé. L'administrateur règle l'heure ou désactive le point du matin.

- **Créer une tâche de projet** dans le menu « ⋯ » de n'importe quel message Talk : titre repris du message,
  description avec la citation, l'auteur et le lien vers le message ; le projet relié à la conversation est proposé.

![Tâche à partir d'un message Talk](docs/screenshots/talk-message.png)

## Intégration Files

En plus du dossier de projet partagé et des pièces jointes :

- **Le dossier du projet est relié au projet** : tout fichier qui y est déposé, quel que soit le moyen (application
  Fichiers, client de synchronisation de bureau, application mobile, WebDAV, numérisation…), devient une
  **pièce jointe du projet**. Dans le sous-dossier « #n° Titre » d'une tâche, il est joint à **cette tâche**.
  L'ajout apparaît dans l'historique et l'activité du projet, et dans les conversations Talk et Element.
  - Un fichier renommé garde sa pièce jointe ; déplacé vers le dossier d'une autre tâche, il change de tâche ;
    sorti du dossier du projet ou supprimé, il n'est plus joint.
  - Les fichiers temporaires et cachés (verrous de bureautique, `.part`…) sont ignorés.
  - Réglage d'administration « Joindre automatiquement… » (activé par défaut).
- **Bandeau du projet dans Fichiers** : en tête du dossier d'un projet (ou du dossier d'une de ses tâches), un bandeau
  rappelle le projet et son avancement (tâches ouvertes, retards). Il donne accès au projet, à la tâche et à la
  discussion Talk.

  ![Bandeau du projet dans Fichiers](docs/screenshots/files-header.png)

- **Joindre à un projet…** dans le menu d'un fichier de l'application Fichiers : joint le fichier à un projet ou à
  une de ses tâches (projets où vous êtes membre ou gestionnaire).
- Onglet **Projets** de la barre latérale d'un fichier : les projets et tâches auxquels il est joint (seulement ceux
  qui vous sont accessibles), avec un lien vers chacun, et le bouton « Joindre à un projet… ».

![Onglet Projets de Fichiers](docs/screenshots/files-tab.png)

## Intégration Collectives

- **Créer l'espace de documentation** (menu ⋯ du projet) : un collectif au nom du projet est créé, l'équipe du
  projet (utilisateurs et groupes) est ajoutée à son équipe Teams, et des pages de départ sont créées
  (par défaut : Cahier des charges, Comptes rendus de réunion, Décisions, Livrables, modifiables par l'administrateur).
- Ou **associer un collectif existant**. Le bouton **Documentation** de l'en-tête ouvre le collectif.
- Les nouveaux membres du projet sont ajoutés à l'équipe du collectif.
- Dans les pages, le Smart Picker et les aperçus de liens affichent les projets et les tâches sous forme de fiches.
- **Page « Suivi du projet »** tenue à jour automatiquement dans le collectif (toutes les 15 minutes si le projet a
  changé, ou tout de suite par le menu ⋯ du projet) : avancement réel et prévu, statut et dates, tâches en retard,
  prochaines échéances, jalons, tâches terminées récemment. Les actions sont des **cases à cocher** : les cocher dans
  Collectives termine la tâche. La page est régénérée : les modifications manuelles ne sont pas conservées.

  ![Page « Suivi du projet » dans Collectives](docs/screenshots/collectives-status.png)

## Intégration Agenda (CalDAV)

Chaque projet apparaît **automatiquement** comme un agenda « Projet : <nom> » pour chacun de ses membres, dans
l'application **Agenda** de Nextcloud et dans tous les clients CalDAV synchronisés (Thunderbird, DAVx⁵ sur Android,
iOS/macOS, Outlook avec un connecteur CalDAV…). Il n'y a rien à configurer.

- Chaque tâche datée est un événement sur toute sa durée ; les jalons sont marqués ◆ et les tâches terminées ✔.
  L'événement contient un lien vers la tâche.
- **Modifiable** pour les gestionnaires et membres : créer un événement crée une tâche ; déplacer ou redimensionner un événement dans l'agenda
  replanifie la tâche (avec propagation des dépendances et cumul des phases) ; renommer l'événement renomme la tâche.
  Les lecteurs ont un agenda en lecture seule.
- Les projets archivés n'apparaissent pas. Chaque utilisateur peut masquer un agenda de projet dans l'application Agenda.
- **Webmail** : les agendas de projet s'affichent aussi dans l'agenda du webmail (application `webmail`), avec
  l'avancement de chaque tâche, et s'y modifient de la même façon (déplacer une tâche la replanifie).
- L'administrateur peut désactiver cette intégration. Le lien d'abonnement iCal (menu ⋯) reste disponible pour les
  personnes extérieures.

## Intégration Tâches

En plus de l'agenda, chaque projet est publié comme **liste de tâches** « Tâches : <nom> » (CalDAV VTODO) pour ses
membres : application **Tâches** de Nextcloud, Thunderbird, DAVx⁵ + jtx Board / Tasks.org sur Android, Rappels sur iOS…

- Hiérarchie (phases et sous-tâches), statut, avancement, priorité, dates de début et d'échéance, catégorie projet,
  lien vers la tâche.
- **Modifiable** par les membres : cocher une tâche la termine (la phase est recalculée), changer l'échéance la
  replanifie (dépendances comprises), créer une tâche ou une sous-tâche la crée dans le projet, la supprimer la
  supprime. Lecture seule pour les lecteurs.
- Liste **« Mes tâches de projet »** : les tâches qui vous sont affectées dans tous vos projets (ouvertes, et
  terminées depuis moins de 30 jours), avec le nom du projet en catégorie. Cocher une tâche, changer son échéance,
  sa priorité ou son avancement modifie la tâche du projet ; la création et la suppression se font dans la liste du
  projet.

  ![Mes tâches de projet dans l'application Tâches](docs/screenshots/my-tasks.png)
- Activable / désactivable par l'administrateur (« Tâches », et « Mes tâches de projet » séparément).

## Intégration Notes

- Onglet **Notes** du projet : vos notes rangées dans la catégorie « Projets/<nom du projet> » de l'application Notes.
- **Compte rendu de réunion** : crée une note préremplie (participants, lien du projet, ordre du jour, points
  abordés, décisions, actions) et l'ouvre dans Notes.
- **Créer les tâches** : les actions non cochées de la note (`- [ ] Envoyer le planning @bob 05/12/2026`) deviennent
  des tâches du projet ; `@identifiant` affecte la personne, une date `jj/mm/aaaa` ou `aaaa-mm-jj` donne l'échéance.
  Le lien de la tâche créée est ajouté à la fin de la ligne dans la note, ce qui évite tout doublon.
- **Cases à cocher synchronisées dans les deux sens** :
  - cocher dans une note la ligne d'une action liée à une tâche termine la tâche ; la décocher la rouvre ;
  - terminer ou rouvrir la tâche, depuis l'application, Deck, Tâches, Talk…, coche ou décoche la ligne dans toutes
    les notes qui la citent ;
  - cela vaut pour tout texte Markdown qui cite une tâche sur une ligne à case à cocher
    (`- [ ] … https://…/projects/1/tasks/22`) : notes, pages de Collectives, documents Text du projet ;
  - chacun agit avec ses droits dans le projet.

## Intégration Whiteboard

- **Tableau blanc** (onglet Fichiers du projet, ou fichiers d'une tâche) : crée un tableau `.whiteboard` dans le dossier
  partagé du projet, rattaché au projet ou à la tâche, et l'ouvre aussitôt dans Whiteboard pour le dessiner à plusieurs.
- Modèles :
  - **Tableau vierge** ;
  - **Brainstorming** : le sujet au centre et huit notes à remplir ;
  - **Rétrospective** : « Ce qui a bien marché », « À améliorer », « Actions » avec leurs notes ;
  - **Kanban des tâches du projet** : une colonne par statut et une note par tâche (titre, échéance ; en rouge si
    priorité haute ou urgente), à réorganiser librement en atelier ;
  - **Frise du projet** : les mois, les phases et tâches en barres selon leurs dates, les jalons en losanges et la
    ligne « Aujourd'hui ».
- Les tableaux s'ouvrent ensuite depuis les pièces jointes, dans la visionneuse de Nextcloud.

> L'édition à plusieurs en temps réel passe par le serveur de collaboration de Whiteboard (réglages d'administration
> de Whiteboard : adresse du serveur et secret JWT partagé).

![Kanban généré dans Whiteboard](docs/screenshots/whiteboard-kanban.png)

## Intégration News

- **Flux de veille du projet** (carte Veille de la synthèse, roue dentée, gestionnaires) : blog du client, actualités
  du secteur, publications techniques… (adresses RSS ou Atom, 30 au maximum).
- Les abonnements de News sont personnels : **Suivre la veille dans News** crée, pour chaque membre, un dossier
  « Projet - <nom> » dans son application News et l'abonne aux flux du projet. Les flux ajoutés plus tard au projet
  sont suivis automatiquement à l'ouverture de la synthèse.
- La carte affiche les derniers articles (non lus en gras, marqués lus à l'ouverture) ; **Créer une tâche** transforme
  un article en tâche avec son lien.

![Veille du projet](docs/screenshots/news.png)

## Intégration Analytics et Recognize

### Analytics
Gestion de projets apparaît comme **source de données** dans Analytics (« Nouveau rapport » → type de données
« Gestion de projets »). Jeux de données proposés, pour tous les projets accessibles ou un projet choisi :

| Données | Colonnes |
|---|---|
| Portefeuille : indicateurs par projet | Projet · Indicateur (avancement, tâches, retards, heures, coût, budget) · Valeur |
| Tâches par statut | Projet · Statut · Tâches |
| Temps passé par personne | Personne · Projet · Heures |
| Temps passé par mois | Mois · Projet · Heures |
| Dépenses par catégorie (Cospend) | Catégorie · Projet · Montant |
| Images par étiquette (Recognize) | Étiquette · Projet · Fichiers |

Chaque rapport ne contient que les projets auxquels son propriétaire a accès. L'horodatage du chargement permet de
constituer un historique (par exemple l'avancement semaine après semaine) avec les chargements planifiés d'Analytics.
Trois modèles de rapport sont fournis (tâches par statut, temps par personne, temps par mois) et le portefeuille
propose un bouton **Analytics**.

![Rapport Analytics](docs/screenshots/analytics.png)

### Recognize
- Les **étiquettes posées par Recognize** (objets, paysages, documents, lieux…) — et les étiquettes collaboratives
  ajoutées à la main — s'affichent sur les pièces jointes (liste et galerie).
- **Filtre par étiquette** au-dessus des pièces jointes (avec le nombre de fichiers), par exemple pour retrouver
  toutes les photos de chantier ou tous les documents scannés du projet.
- Suivi de l'analyse : nombre d'images **en attente d'analyse** par Recognize, ou rappel si la reconnaissance
  d'images n'est pas activée dans les réglages de Recognize.

![Étiquettes Recognize](docs/screenshots/recognize.png)

## Intégration Maps et Polls

### Maps
- **Carte du projet** (menu ⋯, gestionnaires) : un dossier « Carte du projet » est créé dans le dossier du projet. Pour
  Maps c'est une carte personnelle : comme le dossier est partagé, toute l'équipe la retrouve dans **Mes cartes**.
- Carte **Lieux du projet** dans la synthèse : sites, bureaux, lieux de rendez-vous… Ajout par adresse (recherche
  OpenStreetMap Nominatim depuis le navigateur, comme l'application Maps) ou par coordonnées « latitude, longitude » ;
  chaque lieu s'ouvre dans Maps. Les lieux ajoutés dans Maps apparaissent aussi dans le projet.

### Polls
- **Nouveau sondage** (carte Sondages de la synthèse) : « Trouver une date » (créneaux et durée) ou « Prendre une
  décision » (choix), clôture facultative. Le sondage est créé dans Polls, partagé avec les membres et groupes du
  projet, qui reçoivent l'invitation de Polls par e-mail.
- La carte **Sondages** affiche l'état, le nombre de participants et l'option en tête (ou confirmée) ; « Voter » ouvre Polls.
- **Planifier un jalon** (sondage de dates) crée un jalon à la date retenue ; **Créer une tâche** (décision) crée la
  tâche correspondante, avec un lien vers le sondage.
- Un sondage est rattaché au projet par le lien du projet dans sa description : un sondage créé directement dans Polls
  apparaît aussi dans le projet si l'on y colle ce lien (son auteur doit faire partie de l'équipe).

![Dépenses, sondages et lieux du projet](docs/screenshots/polls-maps.png)

## Intégration Bookmarks et Passwords

Onglet **Liens et accès** du projet.

### Bookmarks
- **Dossier de signets du projet** (gestionnaires) : « Projet - <nom> » dans Bookmarks, partagé avec les membres et
  groupes du projet (écriture pour les membres, lecture pour les lecteurs). Le bouton de partage ajoute les nouveaux venus.
- Les membres ajoutent et retirent des liens depuis l'onglet (l'adresse peut être saisie sans `https://`) ; ils
  apparaissent aussi dans Bookmarks, les extensions de navigateur et les applications mobiles de Bookmarks.

### Passwords
- **Ajouter un accès** : libellé, adresse, identifiant et mot de passe (saisi ou généré par Passwords). L'accès est
  créé dans le coffre Passwords de l'utilisateur puis **partagé en lecture** avec chaque personne de l'équipe.
- **Copier l'identifiant / le mot de passe** : chacun lit sa copie dans son propre coffre et la copie dans le
  presse-papiers. **Les secrets ne transitent que entre le navigateur et Passwords** : Gestion de projets ne garde que
  le libellé, l'adresse et les identifiants techniques du mot de passe et des partages.
- Le propriétaire peut partager l'accès avec les nouveaux membres ; le propriétaire et les gestionnaires peuvent le
  retirer du projet (le mot de passe reste dans Passwords).

> Passwords n'accepte que les connexions HTTPS. Le partage vers un nouveau destinataire est finalisé par la tâche de
> fond de Passwords (cron) : l'accès devient copiable par le destinataire après son passage.

![Liens et accès](docs/screenshots/links.png)

## Intégration Cospend

- **Suivi des dépenses** (menu ⋯ du projet, gestionnaires) : « Créer le suivi des dépenses » crée un projet Cospend
  du même nom, avec des catégories adaptées (prestations, matériel, logiciels et licences, déplacements, hébergement
  et repas, impression et communication, divers) et la devise de l'application ; on peut aussi associer un projet
  Cospend existant auquel on a accès.
- **Équipe synchronisée** : chaque personne de l'équipe (groupes développés) devient membre du projet Cospend, qui lui
  est partagé selon son rôle (gestionnaire : mainteneur, membre : participant, lecteur : observateur).
  « Synchroniser l'équipe avec Cospend » ajoute les nouveaux venus.
- **Coût du projet** : les dépenses (hors remboursements entre membres) s'ajoutent au coût du temps passé dans
  l'indicateur coût / budget et la santé du projet. La synthèse affiche une carte **Dépenses** (total, part du budget,
  répartition par catégorie, dernières dépenses) et le rapport d'avancement par e-mail mentionne les dépenses.
- **Dépenses d'une tâche** (onglet Temps de la tâche) : « Ajouter » enregistre une dépense dans Cospend avec le lien
  de la tâche en commentaire, ce qui la rattache à la tâche. Par défaut elle est imputée à celui qui l'a payée
  (pas de dette entre collègues) ; on peut la répartir entre plusieurs membres.

![Dépenses du projet](docs/screenshots/expenses.png)

## Intégration Text et Photos

### Text
- **Éditeur riche** : les descriptions des tâches et des projets s'éditent avec l'éditeur de l'application Text
  (titres, listes, cases à cocher, tableaux, liens…), enregistrées en Markdown.
- **Nouveau document** (onglet Fichiers ou fichiers d'une tâche) : crée un document Markdown dans le dossier
  du projet à partir d'un modèle — document vierge, **note de cadrage**, **spécification**, **compte rendu de réunion**,
  **rétrospective** — puis l'ouvre dans Text pour une édition à plusieurs en temps réel. Le document est
  rattaché au projet (ou à la tâche) et contient un lien vers celui-ci.

![Document de projet dans Text](docs/screenshots/document.png)

### Photos
- **Album du projet** (menu ⋯ du projet, réservé au propriétaire du dossier de projet) : crée l'album collaboratif
  « Projet - <nom> » dans Photos, le partage avec les membres et groupes du projet et y ajoute les images jointes.
  L'action se relance pour ajouter les nouvelles images et mettre à jour le partage (les images déjà présentes sont ignorées).
- **L'album se tient à jour tout seul** :
  - les images et vidéos déposées dans le dossier du projet, ou dans le dossier d'une tâche, y sont ajoutées ;
  - ses collaborateurs suivent l'équipe : un membre ajouté au projet voit l'album, un membre retiré ne le voit plus ;
  - un lien public créé dans Photos est conservé.
- L'album est accessible depuis le menu **Applications** du projet (« Albums collaboratifs » pour l'équipe).
- Onglet Fichiers : bascule **liste / galerie** ; un clic ouvre l'image dans la visionneuse Nextcloud.

![Galerie du projet](docs/screenshots/gallery.png)

> Photos n'accepte dans un album que les fichiers dont on est propriétaire : c'est pourquoi l'album est géré par
> le propriétaire du dossier de projet. Les deux intégrations s'activent ou se désactivent dans les réglages d'administration.

## Intégration Deck

- **Importer un tableau Deck** : depuis le Portefeuille (« Depuis Deck », crée un projet) ou depuis un projet
  (menu ⋯). Chaque carte devient une tâche : la colonne donne le statut (« À faire », « En cours »/« Doing »,
  « Terminé »/« Done »…), et l'échéance, la description, les étiquettes et les personnes assignées sont reprises.
- **Synchroniser vers Deck** (menu ⋯ du projet) : un tableau Deck aux couleurs du projet est créé et les membres du
  projet (utilisateurs et groupes) y sont ajoutés. Il comporte une colonne par statut et une carte par tâche, avec
  échéance, état « terminé », étiquettes, personnes affectées, mention de la phase et lien vers la tâche.
  La synchronisation est **répétable** : les cartes existantes sont mises à jour (déplacées, renommées), sans doublon.
- **Dans les deux sens** (réglage d'administration, activé par défaut) :
  - les modifications faites dans Deck sont reportées aussitôt sur la tâche liée : titre, colonne (statut), case
    « terminé », échéance, description et personnes assignées (membres de l'équipe du projet) ;
  - une carte créée dans le tableau crée une tâche dans le projet ; une carte supprimée est seulement dissociée,
    la tâche est conservée ;
  - en retour, le titre, le statut et l'échéance d'une tâche modifiés dans le projet (ou depuis l'Agenda, Tâches,
    Talk…) sont reportés sur sa carte ; « Synchroniser avec Deck » reste utile pour les étiquettes, les nouvelles
    tâches et l'équipe ;
  - chaque modification s'applique avec les droits de la personne qui agit : un participant du tableau qui n'est
    pas membre du projet ne modifie pas les tâches.
- Le bouton **Deck** de l'en-tête du projet ouvre le tableau associé.
- Deck publie lui-même ses tableaux dans l'Agenda : si un projet est synchronisé vers Deck, masquez l'un des deux
  agendas pour éviter les doublons.

## Intégration Element / Matrix

L'application peut associer à chaque projet un **salon Matrix**, consultable dans l'application Nextcloud
**Element** (`riotchat`) ou dans n'importe quel client Matrix.

- **Créer un salon Element** (menu ⋯ du projet) : le salon est créé et tous les membres du projet y sont
  invités (les membres des groupes compris). Les personnes ajoutées plus tard au projet sont invitées automatiquement.
- **Associer un salon existant** : indiquer son identifiant (`!abc:serveur`) ou son alias (`#salon:serveur`).
- Les événements choisis par l'administrateur sont **publiés dans le salon** : tâche créée, changement de statut,
  affectation, commentaire, pièce jointe, nouveau membre, statut du projet, tâches en retard ou proches de l'échéance…
  Chaque message contient un lien vers la tâche.
- Le bouton **Element** de l'en-tête du projet ouvre directement le salon dans l'app Element de Nextcloud si elle
  est installée, sinon dans l'Element configuré, sinon via matrix.to.

### Widget de projet dans les salons
Lors de la création ou de l'association du salon, le bot **épingle en haut du salon un widget de synthèse** du projet :
avancement réel et prévu, tâches terminées, retards, tâches bloquées, jalons, échéances à 14 jours, tâches terminées
dans la semaine, avec des boutons « Ouvrir le projet » et « Planning (Gantt) ». Il se rafraîchit toutes les 5 minutes
et suit le thème clair ou sombre.

![Widget de projet](docs/screenshots/widget.png)

- Le widget est en **lecture seule** et n'affiche ni description, ni commentaire, ni fichier.
- Il est servi par un **lien secret propre au projet** et non par la session Nextcloud : dans une iframe Element,
  les navigateurs n'envoient pas les cookies de Nextcloud, et un widget authentifié n'afficherait qu'une page de
  connexion. Il fonctionne ainsi dans l'app Element de Nextcloud comme dans un Element sur un autre domaine.
- Menu ⋯ du projet : **Épingler le widget** (salons existants), **Copier la commande `/addwidget`** pour l'ajouter
  à d'autres salons ou discussions, **Révoquer et régénérer le lien** (l'ancien lien cesse aussitôt de fonctionner).
- Element demande à chaque utilisateur, la première fois, l'autorisation de charger le widget.
- Les widgets ne sont pas pris en charge par toutes les applications mobiles (Element X notamment).

### Configuration
1. Sur le serveur Matrix (Synapse…), créer un compte dédié, par exemple `@projets:exemple.fr`, et récupérer son
   jeton d'accès (Element → Paramètres → Aide et à propos → Avancé → *Jeton d'accès*, ou via l'API de connexion).
2. Dans *Paramètres d'administration → Gestion de projets → Element / Matrix* :
   - activer l'intégration, saisir l'URL du serveur Matrix et le jeton (stocké comme valeur sensible, jamais
     renvoyé au navigateur) ;
   - définir le modèle d'identifiant Matrix des utilisateurs, `@{uid}:exemple.fr` par défaut. C'est le cas
     habituel lorsque Synapse authentifie les utilisateurs via le même LDAP ou via Nextcloud (OIDC) ;
   - choisir les événements à publier, puis cliquer sur **Tester la connexion**.
3. Si le serveur Matrix est sur le réseau local, Nextcloud doit être autorisé à le joindre :
   `occ config:system:set allow_local_remote_servers --value=true --type=boolean`.
- **Point du matin** dans le salon du projet (jours ouvrés, à l'heure réglée pour Talk) : tâches en retard et
  échéances du jour et du lendemain. Rien n'est publié s'il n'y a rien à signaler.

## Intégration Mattermost
Un compte bot Mattermost relie chaque projet à un **canal privé** de l'équipe choisie.
- **Créer un canal Mattermost** (menu ⋯ du projet, gestionnaires) : canal privé `projet-<n°>-<nom>`, en-tête avec le
  lien du projet. Les membres du projet (groupes et équipes compris) y sont ajoutés, ainsi que ceux ajoutés plus tard.
  Les comptes sont rapprochés par **identifiant** (nom d'utilisateur Mattermost = identifiant Nextcloud), sinon par
  **adresse e-mail** ; un membre sans compte Mattermost est simplement ignoré.
- **Associer un canal Mattermost existant…** : coller l'adresse du canal (`https://chat…/equipe/channels/nom`), ou
  `equipe/nom`, ou `~nom` dans l'équipe configurée. Pour un canal privé, ajouter d'abord le bot au canal.
- **Ajouter l'équipe au canal Mattermost** : rattrape les membres qui n'avaient pas encore de compte Mattermost.
- **Publication des événements** choisis par l'administrateur (tâche créée, statut, affectation, commentaire,
  pièce jointe, retard…), en Markdown avec le lien de la tâche.
- **Point du matin** (jours ouvrés, à l'heure réglée pour Talk) : retards et échéances du jour et du lendemain.
- Le bouton **Canal Mattermost** de l'en-tête du projet ouvre le canal.

### Commande `/projet`
Les commandes du bot Talk, depuis le canal Mattermost du projet. Elles s'exécutent avec les droits de l'auteur dans
le projet (compte Nextcloud rapproché comme ci-dessus).

| Commande | Effet | Réponse |
|---|---|---|
| `/projet tâche Titre @bob 05/12/2026` | crée une tâche, affectation et échéance facultatives | dans le canal |
| `/projet statut` | avancement réel et prévu, retards, tâches bloquées | dans le canal |
| `/projet échéances` | retards et échéances des 14 prochains jours | dans le canal |
| `/projet fait 12` ou `/projet fait maquettes` | termine la tâche | dans le canal |
| `/projet prendre 12` | vous affecte à la tâche (en plus des personnes déjà affectées) | dans le canal |
| `/projet reporter 12` ou `/projet reporter 12 3` | décale la tâche d'une semaine, ou du nombre de jours indiqué | dans le canal |
| `/projet mes-tâches` | vos tâches ouvertes dans le projet | pour vous seul |
| `/projet aide` | liste des commandes | pour vous seul |

**Boutons d'action** : sous chaque événement d'une tâche ouverte (tâche créée, affectée, à échéance, en retard,
replanifiée, refusée, nouvelle demande), les boutons **✅ Terminer**, **🙋 Je m'en occupe** et **📅 Reporter d'une
semaine** agissent directement, avec les droits de la personne qui clique (réponse visible d'elle seule). Les boutons
sont signés : un bouton fabriqué ou modifié est refusé.

### Configuration
1. Dans Mattermost, *Console système → Intégrations → Comptes bot* : créer un bot (par exemple `gestionprojets`),
   copier son **jeton d'accès** et l'ajouter à l'équipe. Pour qu'il ajoute à l'équipe des membres qui n'en font pas
   encore partie, lui donner le rôle *Administrateur système*.
2. Dans *Paramètres d'administration → Gestion de projets → Mattermost* : activer l'intégration, saisir l'adresse du
   serveur, l'**équipe** (nom figurant dans les adresses, ex. `palmbeach`) et le jeton du bot (stocké comme valeur
   sensible, jamais renvoyé au navigateur), choisir les événements, puis **Tester la connexion**.
3. Commande `/projet` (facultatif) : dans Mattermost, *Intégrations → Commandes slash → Ajouter*, mot-clé `projet`,
   méthode **POST**, adresse affichée dans les paramètres de Gestion de projets
   (`https://cloud…/index.php/apps/gestionprojets/api/v1/mattermost/command`), puis coller le **jeton** généré par
   Mattermost dans le champ « Jeton de la commande /projet ». Sans ce jeton, la commande est refusée.
4. Si Mattermost est sur le réseau local, Nextcloud doit être autorisé à le joindre :
   `occ config:system:set allow_local_remote_servers --value=true --type=boolean`.

![Paramètres Mattermost](docs/capture-mattermost-admin.png)

## Intégration Rocket.Chat
Un compte bot Rocket.Chat relie chaque projet à un **salon privé**, comme pour Mattermost.
- **Créer un salon Rocket.Chat** (menu ⋯ du projet, gestionnaires) : salon privé `projet-<n°>-<nom>`, sujet avec le
  lien du projet. Les membres du projet y sont invités, ainsi que ceux ajoutés plus tard. Les comptes sont rapprochés
  par **identifiant**, sinon par **adresse e-mail** ; un membre sans compte Rocket.Chat est ignoré.
- **Associer un salon Rocket.Chat existant…** : adresse du salon (`https://chat…/group/nom` ou `/channel/nom`) ou
  `#nom`. Pour un salon privé, ajouter d'abord le bot au salon.
- **Inviter l'équipe dans le salon Rocket.Chat** : rattrape les membres qui n'avaient pas encore de compte.
- **Publication des événements** choisis par l'administrateur et **point du matin** (jours ouvrés, heure de Talk).
- Le bouton **Salon Rocket.Chat** de l'en-tête du projet ouvre le salon.
- **Commande `!projet`** : mêmes commandes que le bot Talk (`!projet statut`, `!projet tâche Titre @bob 05/12`,
  `!projet fait 12`, `!projet échéances`, `!projet mes-tâches`, `!projet aide`), exécutées avec les droits de
  l'auteur. Rocket.Chat n'ayant pas de commandes slash personnalisées, elle passe par un **webhook sortant** ; la
  réponse est publiée dans le salon par le bot. Les messages des bots ne déclenchent jamais de réponse.
- **Boutons d'action** sous les événements des tâches ouvertes (✅ Terminer, 🙋 Je m'en occupe, 📅 Reporter d'une
  semaine) : chacun envoie la commande `!projet` correspondante dans le salon (webhook `!projet` requis).

### Configuration
1. Dans Rocket.Chat, *Administration → Utilisateurs* : créer un compte pour le bot (par exemple `gestionprojets`,
   rôle *bot*). Connecté avec ce compte, *Mon compte → Jetons d'accès personnels* : créer un jeton et noter le
   **jeton** et l'**identifiant** (« Your user Id ») affichés. Pour retrouver les membres par adresse e-mail, le bot
   doit pouvoir voir les informations complètes des utilisateurs (rôle *admin*, ou permission
   *view-full-other-user-info*).
2. Dans *Paramètres d'administration → Gestion de projets → Rocket.Chat* : activer l'intégration, saisir l'adresse du
   serveur, l'identifiant et le jeton du bot (stocké comme valeur sensible), choisir les événements, puis
   **Tester la connexion**.
3. Commande `!projet` (facultatif) : *Administration → Intégrations → Nouvelle → Webhook sortant*, événement
   *Message envoyé*, mot déclencheur `!projet`, adresse affichée dans les paramètres de Gestion de projets
   (`https://cloud…/index.php/apps/gestionprojets/api/v1/rocketchat/webhook`), publier en tant que le bot ; copier
   le **jeton** du webhook dans le champ « Jeton du webhook !projet ». Sans ce jeton, la commande est refusée.

## Langues
L'interface est rédigée en français et traduite en **anglais** (`l10n/en.json`, `l10n/en_GB.json`) : menus, vues,
paramètres, notifications et flux d'activité suivent la langue de chaque utilisateur. Les contenus saisis (titres,
descriptions, commentaires) ne sont pas traduits, ni pour l'instant les messages des bots et les textes de
l'historique interne du projet.

- `python3 scripts/l10n_extraire.py . chaines.json` : extrait toutes les chaînes à traduire ;
- `python3 scripts/l10n_verifier.py` : liste celles qui n'ont pas encore de traduction (avertissement dans la CI) ;
- `python3 scripts/l10n_francais.py` : régénère le catalogue français (`l10n/fr.json`) après l'ajout de chaînes.

Le catalogue français reprend les chaînes sources telles quelles : sans lui, Nextcloud considérait l'app comme
non traduite en français et servait aux utilisateurs réglés en français la langue de leur navigateur (souvent
l'anglais). Un utilisateur sans langue choisie reçoit le français si son navigateur est en français.

## Prérequis
- Nextcloud **30 à 35**
- PHP **8.1** ou plus récent
- Recommandé : applications Activité et Notifications activées ; Talk pour les conversations de projet

## Installation

### Nextcloud AIO : installation et mises à jour en une commande
Chaque version est publiée dans les [releases GitHub](https://github.com/infoaicinformatique/gestionprojets/releases)
avec son archive, son empreinte SHA-256 et le script `maj-gestionprojets-aio.sh`. En root, sur la machine qui
héberge Docker :

```bash
wget -O maj-gestionprojets-aio.sh https://github.com/infoaicinformatique/gestionprojets/releases/latest/download/maj-gestionprojets-aio.sh && chmod +x maj-gestionprojets-aio.sh
sudo ./maj-gestionprojets-aio.sh
```

Le script télécharge la dernière version, vérifie son empreinte, sauvegarde la version en place
(`/var/backups/gestionprojets`, 5 dernières), l'installe dans `custom_apps` et lance `occ upgrade`. Autres usages :
- `sudo ./maj-gestionprojets-aio.sh 1.24.0` : une version précise ;
- `sudo ./maj-gestionprojets-aio.sh gestionprojets-1.24.0.tar.gz` : une archive déjà copiée sur le serveur ;
- `sudo ./maj-gestionprojets-aio.sh --retour` : retour à la version d'avant ;
- `sudo ./maj-gestionprojets-aio.sh --auto 03:00` : mise à jour automatique chaque nuit (`--auto-retrait` pour
  l'arrêter) ;
- `-c NOM` : autre nom de conteneur que `nextcloud-aio-nextcloud`.

### Depuis une archive
1. Récupérer l'archive `gestionprojets-x.y.z.tar.gz` (artefact « gestionprojets-archive » de la CI GitHub,
   ou générée avec `make appstore`).
2. La décompresser dans le dossier `apps/` (ou `custom_apps/`) du serveur Nextcloud :
   ```bash
   tar -xzf gestionprojets-1.0.0.tar.gz -C /var/www/nextcloud/custom_apps/
   chown -R www-data:www-data /var/www/nextcloud/custom_apps/gestionprojets
   ```
3. Activer l'application :
   ```bash
   sudo -u www-data php occ app:enable gestionprojets
   ```

### Depuis les sources
```bash
cd /var/www/nextcloud/custom_apps
git clone https://github.com/infoaicinformatique/gestionprojets.git
cd gestionprojets
make deps build      # nécessite composer, Node.js 20+ et npm
sudo -u www-data php ../../occ app:enable gestionprojets
```

## Configuration
*Paramètres d'administration → Gestion de projets* :
- groupes autorisés à créer des projets et à gérer les ressources (vide = tout le monde) ;
- création et partage automatiques du dossier de projet, dossier racine ;
- heures de travail par jour, jours ouvrés, devise, délai des rappels d'échéance ;
- activation de Talk.

## Vérifier toutes les intégrations

La CI GitHub lance cette vérification complète à chaque PR sur un Nextcloud **30, 32 et 35** neuf, l'application
installée dans `custom_apps` comme sur Nextcloud AIO (`tests/integration/ci.sh`, rapport en artefact). Pour la même
vérification en local : `tests/integration/ci.sh 35 /tmp/gp-ci` (après `npm run build`, avec PHP, Node et Playwright).

Un script contrôle **toutes les intégrations en une seule passe** sur une instance de test (jamais en production :
il crée puis supprime une tâche de contrôle, des fichiers, une note, une carte Deck, une ligne Tables, une réponse au
formulaire…). Chaque ligne du tableau des intégrations est vérifiée de bout en bout, dans les deux sens quand
l'intégration l'est (Deck, Tables, Notes, Agenda…), avec un second compte membre du projet :

```bash
python3 tests/integration/verifier_integrations.py --url https://cloud.exemple.fr --project 1 \
    --user gestionnaire:motdepasse --member membre:motdepasse --ui
```

- Options pour aller plus loin :
  - `--smtp-log` : journal d'un serveur SMTP de test, pour vérifier les e-mails ;
  - `--matrix-log` : journal d'un faux serveur Matrix, pour les salons Element ;
  - `--mattermost-log` : journal du faux serveur Mattermost (`tests/integration/fake_mattermost.py`), pour les
    publications ; `--mattermost-url`, `--mattermost-token` et `--mattermost-command-token` : commande `/projet` ;
  - `--rocketchat-log` : journal du faux serveur Rocket.Chat (`tests/integration/fake_rocketchat.py`) ;
    `--rocketchat-url`, `--rocketchat-user-id`, `--rocketchat-token` et `--rocketchat-webhook-token` : commande
    `!projet` ;
  - `--webmail-account` : agenda du webmail ;
  - `--widget` et `--widget-token` : panneau du chat Element ;
  - `--ui` : toutes les vues de l'interface, avec Playwright ;
  - `--json` : rapport détaillé.
- Une intégration non reliée au projet est signalée « ignorée ». Le code de sortie vaut 1 dès qu'une vérification
  échoue.

## Développement

```bash
make deps          # dépendances PHP (dev) et JS
npm run watch      # compilation continue du front-end
make test          # tests unitaires PHPUnit
make lint          # lint PHP + analyse statique Psalm
make appstore      # archive installable dans build/
```

### Architecture
```
appinfo/        info.xml (déclarations : activité, réglages, tâches de fond) et routes.php
lib/
  AppInfo/      Application : enregistrement des intégrations
  Controller/   API REST JSON (/apps/gestionprojets/api/v1/…) et flux iCal public
  Db/           Entités et mappers (tables gp_*)
  Service/      Logique métier (permissions, planification, ressources, fichiers…)
  Activity/  Notification/  Search/  Dashboard/  Reference/  Listener/  BackgroundJob/  Settings/
  Migration/    Schéma de base de données
src/            Interface Vue 2 + @nextcloud/vue
tests/          Tests unitaires
```

Le cœur de la planification (`lib/Service/SchedulingService.php` : propagation des dépendances, détection de
cycles, chemin critique) est indépendant de Nextcloud et couvert par des tests unitaires.

### API
Toutes les routes sont sous `/index.php/apps/gestionprojets/api/v1` et renvoient du JSON :
`projects`, `projects/{id}/tasks`, `tasks/{id}`, `projects/{id}/dependencies`, `tasks/{id}/comments`,
`projects/{id}/attachments`, `tasks/{id}/time-entries`, `resources`, `resources/workload`, `my-tasks`,
`projects/{id}/events`… (voir `appinfo/routes.php`).

## Licence
AGPL-3.0-or-later
