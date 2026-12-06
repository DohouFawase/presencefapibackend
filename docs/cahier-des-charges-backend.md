# Cahier des charges détaillé — Backend de gestion de présence

**Projet :** Gestion de présence et de tâches des employés  
**Périmètre :** API Laravel du dossier `backapi`  
**Version du document :** 1.3
**Date :** 6 décembre 2026

## 1. Objet du document

Ce document décrit les besoins fonctionnels et techniques du backend qui alimente l’application de gestion de présence. Il sert de référence pour le développement, les évolutions, les tests d’acceptation et le déploiement.

Le cahier des charges distingue le comportement déjà présent dans le code des exigences à maintenir ou à vérifier. Les règles décrites comme « en place » ont été relevées dans les routes, contrôleurs, modèles, commandes et migrations Laravel du projet.

## 2. Contexte et objectifs

Le système doit permettre à un administrateur de gérer les employés, les sites, les horaires, les tâches et les demandes de congé. Un employé doit pouvoir pointer sa présence, suivre son planning et ses missions, effectuer ses tâches quotidiennes et communiquer avec l’administration.

Le backend doit notamment :

- centraliser et protéger les données RH et de présence ;
- vérifier les pointages selon le site, le périmètre GPS et l’horaire assigné ;
- reconnaître une arrivée tardive après la période de grâce sans perdre le pointage ;
- notifier les administrateurs des retards, absences et demandes à traiter ;
- fournir des données structurées et paginées au frontend ;
- limiter les abus sur l’authentification et les points d’entrée de pointage.

## 3. Périmètre fonctionnel

### Inclus

- Authentification et gestion de session par API.
- Profils administrateur et employé.
- Création, mise à jour, activation et suppression d’employés.
- Gestion des photos et coordonnées de contact des employés.
- Gestion des sites, coordonnées GPS, rayon, fuseau horaire et kiosque QR.
- Horaires par employé, par jour de semaine et par site.
- Pointage d’arrivée et de départ par géolocalisation ou QR/kiosque.
- Calcul du retard et alertes d’absence.
- Historique et rapports de présence.
- Demandes de congé et décisions administratives.
- Tâches quotidiennes, missions attribuées et messages privés administrateur-employé.
- Notifications et rapport quotidien envoyé par courriel.
- Gestion des départements et rattachement des employés.
- Gestion évoluée des emplois du temps et de leurs affectations.
- Parcours RH d’intégration et de départ avec listes de contrôle par employé.
- Demandes RH des employés, avec décision et suivi de la réponse.
- Estimation et suivi des paiements de paie à partir du salaire mensuel fixe.
- Export Excel des rapports autorisés.

### Hors périmètre de la version actuellement implémentée

- Émission d’un bulletin de paie légal ou paiement des salaires.
- Gestion des contrats, des documents légaux ou des sanctions RH.
- Application mobile native distincte du frontend web.
- Synchronisation avec un logiciel de paie ou un système externe.

## 4. Acteurs et droits

| Acteur | Droits principaux |
|---|---|
| Visiteur non connecté | Connexion, demande de réinitialisation du mot de passe et réinitialisation via jeton. |
| Employé actif | Consulter son compte, son planning, ses pointages, ses tâches et messages; pointer; créer et suivre ses demandes de congé et demandes RH. |
| Administrateur actif | Consulter et administrer les employés, sites, horaires, pointages, rapports, absences, congés, tâches attribuées, messages et parcours RH. |
| RH actif | Gérer les dossiers employés, demandes RH, rémunérations, plannings et listes d’intégration/de départ selon les routes RH dédiées. |
| Planificateur système | Déclencher les commandes planifiées d’alerte d’absence et de rapport journalier. |

Les routes privées utilisent les middlewares d’authentification et de compte actif. Les routes `/admin/*` sont protégées par le middleware administrateur. Un utilisateur inactif ne doit pas accéder aux routes authentifiées.

## 5. Architecture et principes techniques

- **Framework :** Laravel, API JSON versionnée sous `/api/v1` (avec les routes d’authentification historiques à la racine `/api`).
- **Authentification API :** JWT via le guard `api`; le projet contient aussi la migration Laravel des jetons personnels.
- **Données :** Eloquent, identifiants UUID, migrations dans `database/migrations`.
- **Organisation :** contrôleurs HTTP versionnés, Form Requests, Resources JSON, modèles Eloquent, contrats de repositories et implémentations Eloquent.
- **Notifications :** notifications Laravel, courriel pour le rapport quotidien et certains échanges opérationnels.
- **Planification :** scheduler Laravel, commandes exécutées chaque minute; le serveur doit exécuter `php artisan schedule:run` chaque minute ou un processus `schedule:work`.
- **Réponse API :** JSON, codes HTTP standards et validation Laravel. Les collections paginées doivent utiliser `data`, `links` et `meta` de manière cohérente.

## 6. Modules et règles métier

### 6.1 Comptes et employés

Un compte comporte au minimum un prénom, nom, courriel, mot de passe haché, rôle et statut actif. Un profil employé contient également téléphone, adresse, date de naissance et photo facultative.

Règles en place :

- Le rôle et le statut actif ne sont pas modifiables via les champs génériques de création/mise à jour d’un employé.
- Le courriel doit être unique et valide.
- La date de naissance doit précéder la date du jour.
- La photo accepte JPG, JPEG, PNG ou WEBP, jusqu’à 5 Mo.
- La création d’employé accepte un site et jusqu’à cinq jours travaillés du lundi au vendredi.
- L’administrateur peut activer un compte par action dédiée; la suppression doit respecter les contraintes de clés étrangères et de conservation des pointages.
- Le mot de passe ne doit jamais apparaître dans les réponses API ni les logs.

### 6.2 Sites de travail

Chaque site possède un UUID, un nom, une adresse facultative, une latitude, une longitude, un rayon de pointage en mètres, un fuseau horaire, un statut actif et, si configuré, un secret de kiosque stocké sous forme de hash.

Règles en place : coordonnées GPS valides, rayon de 1 à 10 000 mètres, fuseau horaire valide. La suppression d’un site associé à des horaires est refusée. Le statut inactif doit empêcher son affectation et son utilisation pour un nouveau pointage.

### 6.3 Horaires

Un horaire associe un employé, un site, un jour ISO (1=lundi à 5=vendredi), une heure de début, une heure de fin, une marge de retard en minutes et un statut actif.

Règles métier :

- Un employé peut avoir plusieurs jours de travail et ceux-ci peuvent varier selon les besoins.
- Les horaires assignés déterminent les jours où un pointage est attendu.
- Les valeurs utilisées par défaut lors de la création des horaires sont 08:30, 18:00 et 15 minutes de marge.
- L’administrateur peut personnaliser les heures et la marge par employé depuis son plan hebdomadaire.
- L’heure de fin doit être après l’heure de début; la marge est comprise entre 0 et 180 minutes dans le plan hebdomadaire.
- La limite d’arrivée à l’heure est `heure_de_début + marge`. Après cette limite, le pointage est conservé et classé en retard.
- Les jours désactivés ne génèrent pas d’attente de pointage ni d’alerte d’absence.

### 6.4 Pointages

Un pointage stocke l’employé, le site, l’horaire, la date de présence, les dates d’arrivée et de départ, les coordonnées GPS et la distance au site.

Deux parcours sont prévus :

1. **Pointage géolocalisé :** l’utilisateur connecté transmet ses coordonnées; le backend vérifie le site et le rayon autorisé.
2. **Pointage QR/kiosque :** le terminal fournit son jeton de kiosque et le badge de l’employé; le backend résout les identités puis enregistre le pointage.

Règles :

- Un employé doit avoir un horaire actif correspondant au jour et au site pour pointer.
- Un employé peut être pointé même après l’heure limite; la réponse retourne le statut de retard et son seuil réel.
- Le pointage de départ complète le pointage ouvert correspondant.
- Les actions invalides (badge, kiosque, horaire, périmètre ou pointage incompatible) retournent une erreur JSON explicite.
- Le calcul horaire utilise le fuseau du site.

### 6.5 Absences et notifications

La commande `attendance:notify-absences`, exécutée chaque minute, parcourt les horaires actifs. Après l’heure de fin locale du site, elle crée une alerte si l’employé est actif, n’a pas de pointage et n’a pas de congé approuvé couvrant la journée. Une même alerte ne doit être créée qu’une fois par employé, horaire et date. Les administrateurs sont notifiés.

Les notifications visibles par un compte doivent être filtrables et marquables comme lues. Les types et contenus doivent correspondre aux événements réellement enregistrés.

### 6.6 Congés

L’employé peut créer et consulter ses demandes. L’administrateur consulte la liste globale et peut accepter ou refuser une demande, enregistrer la personne décisionnaire, la date de décision et un commentaire.

Une demande comporte le type, les dates de début et de fin, un motif, un statut et les champs de revue. Les dates doivent former un intervalle cohérent; une demande approuvée supprime l’attente d’absence pour les dates couvertes.

### 6.7 Tâches et missions

- Les tâches quotidiennes sont rattachées à un employé et à une date; elles comportent titre, description facultative et état de complétion.
- L’administrateur peut attribuer une mission à un employé actif avec titre, description facultative et échéance facultative.
- L’employé consulte ses missions et peut les marquer terminées ou les rouvrir.
- L’administrateur peut filtrer les missions par employé, statut ou texte de recherche.
- L’employé ne peut modifier que ses propres missions.

### 6.8 Messages privés

L’administrateur peut envoyer un sujet et un corps de message à un employé actif. L’employé ne consulte que ses messages et peut marquer un message comme lu. L’identité du destinataire et de l’expéditeur est conservée.

### 6.9 Rapport quotidien

La commande `daily-tasks:send-report` vérifie chaque minute l’heure locale `Africa/Porto-Novo`. À partir de 17:45, elle construit le rapport du jour pour les employés actifs, avec les tâches, descriptions, états de complétion et heures de complétion. Le rapport est envoyé aux administrateurs actifs.

La table `daily_task_report_runs` empêche l’envoi en double pour une date. L’échec d’envoi est journalisé et la commande échoue afin de permettre le diagnostic et une nouvelle tentative.

### 6.10 Rapports de présence

L’administrateur peut consulter un rapport filtré de présence et les options de filtres (employés et sites). Le rapport doit distinguer les présences, retards, absences et congés selon les règles de calcul du backend; les agrégats retournés doivent être cohérents avec la période sélectionnée.

### 6.11 Départements

Le système doit permettre à l’administrateur de créer, consulter, modifier, désactiver et supprimer un département. Un département comprend au minimum un nom unique, une description facultative, un statut actif et les dates de création/mise à jour.

- Un employé peut être rattaché à un département; un département peut contenir plusieurs employés.
- La création et la modification d’un employé permettent de sélectionner son département.
- Les listes d’employés, plannings, estimations de paie et rapports de présence peuvent être filtrés par département.
- Un département ayant encore des employés ne doit pas être supprimé directement : l’API doit demander leur réaffectation ou appliquer une règle de transfert validée.
- Un département inactif ne peut pas recevoir de nouvelle affectation; les employés existants conservent leur historique et peuvent être réaffectés.

### 6.12 Emplois du temps et modèles

Les horaires hebdomadaires par employé et site restent la source des règles de pointage. L’administration peut désormais gérer des modèles réutilisables et les appliquer immédiatement à un employé ou à tous les employés actifs d’un département.

Un modèle définit le nom, la description, le site, les jours de la semaine, l’heure de début et de fin, la marge de retard et son statut actif. Les pauses et dates d’effet ne sont pas encore gérées.

- Un modèle appliqué remplace les jours actifs du planning de la cible.
- Les anciens horaires liés à des pointages sont conservés et désactivés; leurs heures ne sont pas écrasées par l’application du modèle.
- Les affectations de département sont effectuées dans une transaction.
- Tenir compte des congés approuvés, jours non travaillés et fuseaux horaires lors du calcul des attentes de pointage.
- Garder le comportement existant de pointage : une arrivée tardive reste enregistrée puis classée selon la marge effective.
- Les pauses, dates d’effet, heures de nuit, jours fériés et cycles variables restent à développer.

### 6.13 Calcul automatique des salaires

Le module produit actuellement une **estimation mensuelle brute fixe**, à partir du montant et de la devise renseignés pour chaque employé. Il ne produit pas de net à payer ni de bulletin légal.

Fonctions en place :

- Enregistrer un montant mensuel brut fixe, une devise ISO à trois lettres, une date d’effet et une fin facultative; toute évolution est conservée dans l’historique.
- Estimer le montant brut du mois si une rémunération active couvre toute la période; signaler les employés sans salaire correspondant.
- Filtrer les estimations par département et exporter les résultats en XLSX.
- Réserver les endpoints et écrans de rémunération aux administrateurs.
- Afficher explicitement que le net et les retenues ne sont pas calculés.

Le calcul net demeure en attente de la juridiction, de la devise par défaut, des cotisations, retenues, primes, règles de congés et absences et des paramètres fiscaux/socialement applicables. Les dispositions doivent être validées avant d’activer un calcul net ou un bulletin légal.

### 6.14 Export Excel des rapports

Les rapports de présence et estimations brutes de paie peuvent être exportés au format `.xlsx` depuis l’API, avec les filtres appliqués dans l’écran. Les exports de congés et missions restent à ajouter.

- L’export reprend les filtres appliqués (dates, employé, site, département et statut) et indique les paramètres de génération.
- Les colonnes sont nommées et typées; les dates/heures suivent un format cohérent et la devise est explicite dans les exports de paie.
- L’export doit être limité au rôle administrateur, à une période et à un volume raisonnables.
- Les valeurs textuelles sont écrites dans le classeur comme chaînes, jamais comme formules.
- Les exports contenant des données de rémunération doivent être séparés des exports généraux, journalisés et accessibles aux seuls administrateurs habilités.
- Les exports ne doivent pas exposer de jetons, mots de passe, coordonnées GPS précises ou autres données non nécessaires au rapport.

### 6.15 Parcours d’intégration et de départ du salarié

Chaque dossier employé comprend deux listes de contrôle distinctes : **Arrivée (onboarding)** et **Départ (offboarding)**. Elles permettent au RH et à l’administration de suivre les étapes opérationnelles du cycle de vie. Elles ne représentent pas un statut contractuel et ne calculent pas de paie.

#### Initialisation à la création

Lorsqu’un compte employé est créé, l’application ajoute automatiquement les étapes standard des deux phases. Cette initialisation est idempotente : la relancer ne crée pas de doublons.

| Phase | Étapes standard créées |
|---|---|
| Arrivée | Signer les documents d’embauche; créer les accès professionnels; présenter les règles et procédures; prévoir la formation initiale. |
| Départ | Récupérer le matériel confié; désactiver les accès professionnels; transmettre les dossiers en cours; finaliser les documents de départ. |

La création du compte permet aussi de renseigner le profil, le département, le site et les jours travaillés, puis d’émettre les accès et le badge de pointage. Le planning doit être vérifié ou attribué selon les jours réellement travaillés par la personne.

#### Suivi des étapes

- Le RH ou l’administration consulte les deux listes depuis le dossier de l’employé.
- Une personne autorisée peut ajouter une étape personnalisée à l’arrivée ou au départ, la marquer comme terminée, la rouvrir ou la supprimer.
- Chaque étape est liée à un employé et à une phase. Sa complétion enregistre la date et l’utilisateur responsable.
- Les ajouts, changements d’état et suppressions sont conservés dans l’historique d’audit RH.
- La checklist est un suivi manuel : une étape incomplète ne bloque pas la paie, la connexion ni les autres opérations; aucun rappel automatique n’est envoyé pour le moment.

#### Traitement d’un départ

Une demande de démission est examinée par le RH ou l’administration. Une approbation et la date d’effet convenue sont conservées et communiquées à l’employé. La demande approuvée ne désactive pas automatiquement son compte. Le RH prépare le départ avec la liste de contrôle; un utilisateur autorisé désactive séparément le compte à la date décidée. Les pointages et historiques existants restent conservés.

Le système ne calcule pas automatiquement le dernier jour, ne génère pas les documents de sortie, ne révoque pas les accès à des services externes et ne démarre pas automatiquement les étapes de départ à l’approbation. Ces actions doivent être effectuées par les personnes responsables et suivies dans la checklist.

#### Accès API

Les listes de contrôle sont exposées sous `/v1/admin` et `/v1/hr`, et protégées par authentification et rôle correspondant. Seuls les comptes employés peuvent être la cible de ces listes. L’ajout, la mise à jour et la suppression sont journalisés.

## 7. Catalogue des routes API

Toutes les routes ci-dessous sont préfixées par `/api`, sauf mention contraire. Les endpoints métier sont sous `/v1`.

### Authentification — publiques, sauf routes indiquées

| Méthode | Route | Fonction |
|---|---|---|
| POST | `/login` | Authentifier un utilisateur et retourner les informations de session. |
| POST | `/forgot-password` | Demander un lien de réinitialisation. |
| POST | `/reset-password` | Réinitialiser le mot de passe à l’aide du jeton. |
| GET | `/email/verify/{id}/{hash}` | Vérifier une adresse via URL signée. |
| POST | `/email/verification-notification` | Renvoyer le courriel de vérification; utilisateur authentifié. |
| POST | `/logout` | Révoquer la session courante. |
| POST | `/refresh` | Renouveler le jeton. |
| GET | `/me` | Obtenir l’utilisateur courant. |
| PATCH | `/v1/account/password` | Changer le mot de passe du compte courant. |

### Employé / routes authentifiées

| Méthode | Route | Fonction |
|---|---|---|
| GET | `/v1/work-schedules/mine` | Horaires actifs du compte courant. |
| GET, POST | `/v1/leave-requests` | Lister et créer ses demandes de congé. |
| GET | `/v1/attendance` | Historique personnel des pointages. |
| POST | `/v1/attendance/check-in` | Pointer l’arrivée par coordonnées. |
| POST | `/v1/attendance/check-out` | Pointer le départ par coordonnées. |
| GET, POST | `/v1/daily-tasks` | Consulter et créer ses tâches journalières. |
| PATCH, DELETE | `/v1/daily-tasks/{dailyTask}` | Modifier l’état ou supprimer une tâche autorisée. |
| GET | `/v1/employee/assigned-tasks` | Consulter ses missions attribuées. |
| PATCH | `/v1/employee/assigned-tasks/{assignedTask}` | Terminer ou rouvrir sa mission. |
| GET | `/v1/employee/messages` | Consulter ses messages privés. |
| PATCH | `/v1/employee/messages/{employeeMessage}/read` | Marquer un message comme lu. |
| GET | `/v1/users/{user}/photo` | Lire la photo selon les règles d’accès. |
| GET | `/v1/notifications` | Lire ses notifications. |
| PATCH | `/v1/notifications/{notificationId}/read` | Marquer une notification comme lue. |

### Pointage QR — publiques avec jetons dédiés

| Méthode | Route | Fonction |
|---|---|---|
| POST | `/v1/attendance/qr/check-in` | Pointage d’arrivée avec badge employé et jeton kiosque. |
| POST | `/v1/attendance/qr/check-out` | Pointage de départ avec badge employé et jeton kiosque. |

### Administration — utilisateur authentifié avec rôle administrateur

| Méthode | Route | Fonction |
|---|---|---|
| GET, POST | `/v1/admin/users` | Lister et créer des employés. |
| GET, PATCH, DELETE | `/v1/admin/users/{user}` | Consulter, modifier ou supprimer un employé. |
| PATCH | `/v1/admin/users/{user}/activate` | Activer un employé. |
| GET | `/v1/admin/work-schedule-plans` | Lister les employés et leurs plannings. |
| PUT | `/v1/admin/users/{user}/work-schedule-plan` | Affecter jours, site, heures et marge à un employé. |
| GET, POST | `/v1/admin/work-sites` | Lister et créer des sites. |
| GET, PATCH, DELETE | `/v1/admin/work-sites/{workSite}` | Consulter, modifier ou supprimer un site. |
| GET, POST | `/v1/admin/work-schedules` | Lister et créer des horaires. |
| GET, PUT/PATCH, DELETE | `/v1/admin/work-schedules/{workSchedule}` | Gérer un horaire. |
| GET | `/v1/admin/attendances` | Consulter et filtrer les pointages de l’entreprise. |
| GET | `/v1/admin/reports/attendance` | Produire un rapport de présence. |
| GET | `/v1/admin/reports/filters` | Obtenir les choix de filtres du rapport. |
| GET, PATCH | `/v1/admin/leave-requests`, `/v1/admin/leave-requests/{leaveRequest}` | Consulter et examiner les demandes de congé. |
| GET, POST | `/v1/admin/assigned-tasks` | Lister et attribuer des missions. |
| POST | `/v1/admin/employee-messages` | Envoyer un message privé à un employé. |
| POST, DELETE | `/v1/admin/users/{user}/attendance-badge` | Émettre ou révoquer un badge de pointage. |
| POST, DELETE | `/v1/admin/work-sites/{workSite}/attendance-kiosk` | Émettre ou révoquer un jeton kiosque. |

### Routes des modules ajoutés

| Méthode | Route | Fonction |
|---|---|---|
| GET, POST | `/v1/admin/departments` | Lister et créer des départements. |
| GET, PATCH, DELETE | `/v1/admin/departments/{department}` | Consulter, modifier, désactiver ou supprimer un département selon ses dépendances. |
| GET, POST | `/v1/admin/schedule-templates` | Lister et créer les modèles d’emplois du temps. |
| GET, PATCH, DELETE | `/v1/admin/schedule-templates/{scheduleTemplate}` | Consulter, modifier ou supprimer un modèle. |
| POST | `/v1/admin/schedule-templates/{scheduleTemplate}/apply` | Appliquer le modèle à un employé ou à un département. |
| GET | `/v1/admin/users/{user}/compensation` | Consulter l’historique des rémunérations mensuelles brutes. |
| POST | `/v1/admin/users/{user}/compensation` | Enregistrer une rémunération et sa date d’effet. |
| GET, POST | `/v1/admin/users/{user}/lifecycle-tasks` | Consulter les étapes du parcours ou en ajouter une. |
| PATCH, DELETE | `/v1/admin/lifecycle-tasks/{task}` | Modifier l’état d’une étape ou la supprimer. |
| GET, POST | `/v1/hr/users/{user}/lifecycle-tasks` | Consulter les étapes ou en ajouter une en tant que RH. |
| PATCH, DELETE | `/v1/hr/lifecycle-tasks/{task}` | Modifier l’état d’une étape ou la supprimer en tant que RH. |
| GET | `/v1/admin/payroll/estimate?month=YYYY-MM` | Produire l’estimation mensuelle brute, filtrable par département. |
| GET | `/v1/admin/payroll/estimate/export?month=YYYY-MM` | Exporter l’estimation en XLSX. |
| GET | `/v1/admin/reports/attendance/export?from=YYYY-MM-DD&to=YYYY-MM-DD` | Exporter le rapport de présence filtré en XLSX. |

## 8. Contrats de données principaux

Les ressources retournées par l’API doivent exposer les UUID plutôt que les clés internes de base de données.

| Entité | Champs principaux |
|---|---|
| Utilisateur | `uuid`, `name`, `last_name`, `email`, `phone`, `address`, `birth_date`, `photo`, `role`, `is_active`, `last_login_at`. |
| Site | `uuid`, `name`, `address`, `latitude`, `longitude`, `radius_meters`, `timezone`, `is_active`. |
| Horaire | `uuid`, `user_id`, `work_site_id`, `weekday`, `start_time`, `end_time`, `grace_period_minutes`, `is_active`. |
| Pointage | `uuid`, identifiants d’utilisateur/site/horaire, date, heures d’entrée/sortie, coordonnées, distance, indicateur de retard. |
| Congé | `uuid`, utilisateur, type, intervalle, motif, statut, informations de revue. |
| Tâche quotidienne | `uuid`, utilisateur, date, titre, description, date de complétion. |
| Mission | `uuid`, employé, auteur, titre, description, échéance, date de complétion. |
| Message | `uuid`, destinataire, expéditeur, sujet, corps, date de lecture. |
| Département | `uuid`, `name`, `description`, `is_active`, nombre d’employés. |
| Modèle d’emploi du temps | `uuid`, nom, jours, heures, site, marge et statut. |
| Rémunération | Employé, montant mensuel brut, devise, dates d’application, administrateur créateur. |
| Estimation de paie | Mois, montant brut estimé, devise et état (`gross_only` ou `missing_compensation`); net non calculé. |

Les collections paginées utilisent la forme :

```json
{
  "data": [],
  "links": { "first": null, "last": null, "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 0 }
}
```

Une mutation de ressource utilise généralement `{"data": {...}}`; une erreur de validation utilise le format JSON Laravel avec `message` et `errors`.

## 9. Sécurité, confidentialité et résilience

### Exigences de sécurité

- Hacher les mots de passe et ne jamais retourner les secrets de badge ou kiosque en clair après leur émission.
- Stocker les jetons de badge et de kiosque sous forme de hash; utiliser HTTPS en production.
- Appliquer les contrôles de rôle, d’état actif et de propriété de ressource à chaque endpoint.
- Ne permettre à un employé d’accéder qu’à ses propres pointages, tâches, messages et congés.
- Valider côté serveur toutes les entrées, dates, UUID, coordonnées, fichiers et filtres.
- Protéger les routes sensibles par limitation de débit.
- Éviter d’enregistrer dans les logs les mots de passe, jetons JWT, badges, kiosques et données personnelles non nécessaires.
- Contrôler les fichiers téléversés par type, taille et stockage; empêcher l’exécution de contenu dans le répertoire d’upload.

### Limites de débit actuellement configurées

- API générale : 180 requêtes/minute par utilisateur authentifié ou adresse IP.
- Connexion : 30 requêtes/minute par IP et 8 par courriel normalisé.
- Réinitialisation : 10 requêtes/minute par IP et 3 par courriel normalisé.
- QR : 60 requêtes/minute par IP et 10 par badge.
- Pointage géolocalisé : 10 requêtes/minute sur les routes d’arrivée et de départ.

### Résilience

- En cas d’indisponibilité de base de données, les routes API doivent renvoyer une erreur JSON HTTP 503 et `Retry-After` lorsque l’erreur correspond à une défaillance de connexion.
- Les commandes planifiées doivent être sans chevauchement et idempotentes.
- Les notifications et courriels échoués doivent être journalisés sans divulguer de secrets.
- Les opérations liées à l’enregistrement d’un pointage et à la création de son alerte doivent être transactionnelles lorsque nécessaire.

## 10. Exigences non fonctionnelles

- Toutes les réponses d’erreur API doivent rester en JSON, y compris pour les erreurs 401, 403, 404, 419, 422, 429 et 5xx.
- Les endpoints de listes doivent être paginés et accepter des filtres validés lorsque la volumétrie le justifie.
- Les recherches doivent être limitées à des longueurs raisonnables et les tris doivent utiliser des colonnes autorisées.
- Les relations Eloquent nécessaires aux listes doivent être chargées à l’avance pour éviter le problème N+1.
- Les dates et heures retournées doivent avoir un format documenté; les calculs de présence doivent respecter le fuseau du site.
- Les exports Excel doivent prévenir l’injection de formules et contrôler les permissions avant de lire les données.
- Les rémunérations et résultats de paie sont des données sensibles : accès minimal, traçabilité des lectures et modifications, chiffrement en transit et sauvegardes protégées.
- Les migrations doivent pouvoir être exécutées sur une base vide et les contraintes doivent protéger l’intégrité référentielle.
- Les logs doivent permettre de diagnostiquer une erreur par date, endpoint et identifiant de corrélation sans exposer de données sensibles.
- Les environnements local, test et production doivent utiliser des secrets distincts et des configurations d’envoi de courriel explicites.

## 11. Critères d’acceptation

1. Un visiteur peut se connecter et recevoir un jeton valide; un utilisateur inactif ne peut pas appeler les endpoints privés.
2. Un employé ne peut ni lire ni modifier les ressources privées d’un autre employé en changeant un UUID dans l’URL.
3. L’administrateur peut créer un employé avec ses informations de profil et ses jours de travail; les entrées invalides renvoient un 422 JSON explicite.
4. L’administrateur peut créer un site et modifier ses coordonnées, son rayon et son fuseau; un site avec horaires associés ne peut pas être supprimé.
5. Un employé peut avoir deux, trois ou cinq jours de travail; aucun pointage n’est attendu sur les autres jours.
6. Un pointage avant ou à la fin de la marge est enregistré à l’heure; un pointage après la marge est enregistré et marqué tardif avec le seuil du planning concerné.
7. Un pointage hors périmètre est refusé et l’erreur JSON indique clairement le motif.
8. Le badge QR et le jeton kiosque révoqués ne permettent plus de pointer.
9. Une absence avec congé approuvé ne produit pas d’alerte; une absence sans pointage après la fin de la journée produit au plus une alerte par jour et par horaire.
10. L’employé peut créer et terminer ses tâches; l’administrateur peut attribuer une mission et consulter son état.
11. Le rapport du jour est envoyé une seule fois à partir de 17:45, heure de Porto-Novo, aux administrateurs actifs.
12. Les listes administratives retournent des métadonnées de pagination complètes et cohérentes; le frontend ne plante pas si une réponse est vide ou partielle.
13. Les limites de débit renvoient HTTP 429 avec une réponse JSON.
14. Les employés sont filtrables par département et les employés d’un département ne peuvent pas être perdus lors d’une désactivation ou suppression.
15. L’application d’un modèle d’emploi du temps à un employé ou département met à jour les horaires actifs sans modifier les heures d’un horaire déjà référencé par des pointages.
16. Une estimation de paie affiche le salaire mensuel brut et sa devise, ou signale le salaire manquant; le frontend ne présente pas de montant net fictif.
17. Les exports Excel reprennent les filtres sélectionnés, exigent une session administrateur et n’exécutent pas les valeurs textuelles comme formules.

## 12. Vérification et qualité

Le projet doit conserver une couverture automatisée pour les parcours critiques :

- authentification, autorisation admin/employé et compte inactif ;
- création et mise à jour d’employé, site et horaire ;
- calcul de retard à la limite exacte et après la limite ;
- géorepérage, QR, double pointage et révocation des secrets ;
- demandes de congé et exclusions des alertes d’absence ;
- complétion des tâches et autorisation de propriété ;
- pagination/filtres et format des erreurs JSON ;
- idempotence, heure locale et échec du rapport quotidien.

Avant livraison : exécuter les migrations sur une base de test, lancer la suite PHPUnit, vérifier `php artisan route:list`, contrôler les configurations d’environnement et confirmer le fonctionnement du scheduler et du transport mail.

## 13. Déploiement et exploitation

Le déploiement doit prévoir :

1. PHP et extensions compatibles avec la version Laravel du projet, Composer, base de données et serveur web.
2. Variables d’environnement pour l’application, la base de données, JWT, stockage, CORS, courriel, timezone et proxies de confiance. Les valeurs secrètes restent hors du dépôt.
3. Installation des dépendances, génération/configuration de la clé d’application, migrations, création du lien de stockage public si nécessaire et caches de configuration/routes en production.
4. HTTPS et configuration correcte des proxies de confiance.
5. Exécution permanente du scheduler toutes les minutes; configuration de queue/workers si les notifications ou mails sont déplacés vers les files.
6. Sauvegardes chiffrées de la base et des photos, politique de rétention, supervision de l’espace disque et tests réguliers de restauration.
7. Surveillance des erreurs 5xx, échecs de mail, commandes planifiées, retards de scheduler et saturation des connexions base de données.

## 14. Éléments à confirmer avant une version contractuelle définitive

- Durée de conservation légale des pointages, demandes et journaux.
- Politique de suppression/anonymisation d’un employé ayant un historique de présence.
- Types de congé autorisés et règles de chevauchement/solde.
- Précision et tolérance GPS selon les appareils et les sites.
- Durée de validité et procédure de renouvellement des badges et kiosques.
- Destinataires supplémentaires des rapports et format éventuel CSV/PDF.
- Politique de sauvegarde, délai de reprise (RTO) et perte de données maximale (RPO).
- Fuseau horaire applicable si des sites sont situés dans plusieurs régions.
- Pays, régime légal, devise, fréquence de paie et règles de rémunération/majoration à appliquer.
- Pauses rémunérées ou non, politique d’heures supplémentaires, retards, absences, retenues et primes.
- Structure hiérarchique des départements et rôle des responsables de département.
- Modèles d’emploi du temps nécessaires (cycles, pauses, jours fériés, horaires de nuit).
- Formats Excel attendus, volumes d’export, durée de conservation et rôles autorisés pour les fichiers de paie.

---

**Référence d’implémentation :** `routes/V1`, `app/Http/Controllers/V1`, `app/Http/Requests`, `app/Models`, `app/Repositories`, `app/Services`, `app/Console/Commands`, `routes/console.php` et `database/migrations`.
