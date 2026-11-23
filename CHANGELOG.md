# Journal des modifications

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
