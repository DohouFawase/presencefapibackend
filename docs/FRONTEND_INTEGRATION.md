# Guide d’intégration frontend — API Gestion de présence

Ce document décrit comment le frontend `presenceapp` échange avec l’API Laravel de `backapi`. Les routes métier sont sous `/api/v1`; les routes d’authentification sont sous `/api`. Le backend reste la source de vérité pour les rôles, horaires, pointages, demandes RH et paiements.

## 1. Environnements et requêtes

| Environnement | Base de l’API |
|---|---|
| Développement local | `http://127.0.0.1:8000/api` |
| Production | `https://<domaine-api>/api` |

Configurez l’URL dans l’environnement du serveur frontend (`API_BASE_URL`). Toutes les requêtes JSON envoient `Accept: application/json`; les mutations JSON envoient aussi `Content-Type: application/json`. Les photos et fichiers utilisent `multipart/form-data`.

Le frontend Next transmet les appels via ses routes serveur. Le JWT est conservé dans un cookie `HttpOnly`; ne le placez ni dans `localStorage`, ni dans Redux, ni dans une URL. Pour les autres clients, utilisez l’en-tête suivant après connexion :

```http
Authorization: Bearer <access_token>
```

Les requêtes métier authentifiées exigent un compte actif. Une réponse `401` signifie que la session est absente ou invalide; `403` indique un compte inactif ou un rôle insuffisant. Les erreurs de validation retournent généralement `422` avec `message` et `errors`.

La documentation générée par Scramble est disponible sur `/docs/api` et `/docs/api.json` selon la configuration de l’environnement.

## 2. Rôles et espaces

| Rôle | Parcours principaux |
|---|---|
| `employee` | Profil, pointages, horaires, tâches et missions, congés, demandes RH, notifications et suivi des paiements. |
| `hr` | Dossiers employés, départements, horaires, demandes RH, rémunérations, paie et parcours d’intégration/départ via les routes `/v1/hr/*`. |
| `admin` | Administration générale et mêmes fonctions RH via les routes `/v1/admin/*`. |

Le frontend peut adapter la navigation au rôle retourné par `/me`, mais il ne remplace jamais les contrôles d’accès backend. Les utilisateurs inactifs ne peuvent pas ouvrir de session.

Dans les exemples suivants, `{role}` représente deux routes distinctes : remplacer par `admin` ou `hr` selon le compte connecté. Ce texte n’est pas un segment littéral de l’URL.

## 3. Authentification, profil et préférences

### Connexion

```http
POST /api/login
Content-Type: application/json
```

```json
{ "email": "employe@entreprise.example", "password": "mot-de-passe" }
```

La réponse contient l’utilisateur, `access_token`, `token_type` et `expires_in`. Le frontend doit conserver le jeton côté serveur dans le cookie de session HttpOnly. Utilisez `POST /api/refresh` pour renouveler le jeton et `POST /api/logout` pour terminer la session.

### Routes du compte

| Méthode | Route | Usage |
|---|---|---|
| `GET` | `/api/me` | Lire l’utilisateur courant et son rôle. |
| `PATCH` | `/api/v1/account/profile` | Modifier les coordonnées du profil; accepte aussi une photo en multipart. |
| `PATCH` | `/api/v1/account/password` | Changer le mot de passe avec `current_password`, `password`, `password_confirmation`. |
| `GET` | `/api/v1/account/notification-preferences` | Charger les préférences. |
| `PUT` | `/api/v1/account/notification-preferences` | Enregistrer les préférences de notifications. |

Les préférences disponibles comprennent les absences, retards, congés, anniversaires, paie et demandes RH. Lors d’une mise à jour, envoyer les booléens requis par la validation API et préserver les préférences optionnelles déjà chargées.

## 4. Création d’un employé et cycle d’intégration

La création libre de compte n’est pas disponible. Un admin ou un RH crée un employé via `POST /api/v1/admin/users` ou `POST /api/v1/hr/users`. La requête attend notamment :

```json
{
  "name": "Aminata",
  "last_name": "Mensah",
  "job_title": "Assistante",
  "hired_at": "2026-12-01",
  "email": "aminata@entreprise.example",
  "phone": "+229 00 00 00 00",
  "address": "Cotonou",
  "birth_date": "1998-04-15",
  "work_site_id": "uuid-du-site",
  "department_id": "uuid-du-departement",
  "workdays": [1, 2, 3, 4, 5]
}
```

`department_id` est facultatif; `workdays` peut être omis (lundi à vendredi par défaut). La photo est facultative et s’envoie en multipart. Le serveur fixe le rôle à `employee`, génère le mot de passe initial et un badge QR, puis les transmet par courriel. Le backend exige un SMTP configuré pour créer le compte; une erreur de livraison doit être présentée comme un échec, sans prétendre que le dossier est prêt.

À la création, les listes **Arrivée** et **Départ** sont initialisées avec des étapes standard :

- Arrivée : signer les documents d’embauche, créer les accès professionnels, présenter les règles, prévoir la formation initiale.
- Départ : récupérer le matériel, désactiver les accès professionnels, transmettre les dossiers, finaliser les documents de départ.

Le RH ou l’admin suit ces listes depuis le dossier employé. Il peut ajouter une étape, la marquer terminée, la rouvrir ou la supprimer. Une étape terminée expose `completed_at`, `completed_by` et, si chargé, `completed_by_name`. Les modifications sont inscrites à l’historique RH.

Routes disponibles pour chaque rôle (remplacer le préfixe par `admin` ou `hr`) :

| Méthode | Route | Corps / action |
|---|---|---|
| `GET` | `/api/v1/{role}/users/{user}/lifecycle-tasks` | Charger les listes des deux phases. |
| `POST` | `/api/v1/{role}/users/{user}/lifecycle-tasks` | Ajouter `{ "phase": "onboarding", "title": "Préparer le poste" }`. Phase : `onboarding` ou `offboarding`. |
| `PATCH` | `/api/v1/{role}/lifecycle-tasks/{task}` | Définir `{ "completed": true }` ou `false`. |
| `DELETE` | `/api/v1/{role}/lifecycle-tasks/{task}` | Supprimer l’étape. |

Une démission approuvée n’entraîne pas la désactivation automatique du compte. Afficher la décision et la date d’effet dans le suivi de la demande, puis laisser le RH organiser le départ avec la checklist. La désactivation du compte est une action distincte. Le système n’envoie pas encore de rappels de checklist et ne révoque pas les accès à des services externes.

## 5. Badge QR et pointage sur borne

### Émission des secrets

Lors de la création d’un employé, le backend envoie le badge QR et le mot de passe initial par courriel. La réponse de création inclut également `badge_qr_payload` pour permettre au frontend autorisé d’afficher et d’imprimer la carte une seule fois. Ne journalisez pas ce secret. Pour renouveler ou émettre un badge, seul l’admin dispose actuellement de la route :

```http
POST /api/v1/admin/users/{user}/attendance-badge
```

La réponse affiche `badge_qr_payload` une seule fois. Convertissez la chaîne entière en QR imprimable et ne l’écrivez pas dans les logs. Une nouvelle émission invalide l’ancien badge.

Émettre une clé de borne pour le site :

```http
POST /api/v1/admin/work-sites/{workSite}/attendance-kiosk
```

La clé `kiosk_token` est un secret distinct, affiché une seule fois. Conservez-la dans la configuration serveur de la borne; ne l’incluez jamais dans un bundle navigateur public ni dans le QR de l’employé. Le renouvellement remplace la clé précédente.

### Arrivée et départ

Le lecteur transmet les deux secrets au backend :

```http
POST /api/v1/attendance/qr/check-in
Content-Type: application/json
Accept: application/json
```

```json
{
  "badge_token": "<contenu-du-QR-employe>",
  "kiosk_token": "<secret-de-la-borne>"
}
```

Utilisez le même corps pour `POST /api/v1/attendance/qr/check-out`. Ces routes ne prennent ni JWT ni coordonnées GPS. La borne détermine le site; le backend applique le planning et la fenêtre de grâce. Un pointage fait après l’heure de début et le délai de grâce est accepté comme présence et indiqué en retard. Avec l’horaire standard 08 h 30–18 h 00 et 15 minutes de grâce, une arrivée après 08 h 45 est tardive.

Afficher un succès uniquement après la réponse positive de l’API. Un QR décodé par la caméra n’est pas encore un pointage confirmé.

### Pointage avec session et GPS (optionnel)

```http
POST /api/v1/attendance/check-in
POST /api/v1/attendance/check-out
```

Corps : `{ "latitude": 6.368758, "longitude": 2.439743 }`. Ce mode requiert un JWT employé et la permission de géolocalisation. Le backend vérifie le site, le rayon et l’horaire. Ne déduisez pas l’acceptation du pointage côté client.

## 6. Demandes RH et congés

### Demandes RH

L’employé peut déposer une demande via `POST /api/v1/employee/hr-requests` :

```json
{
  "type": "salary_increase",
  "reason": "Je souhaite discuter de ma rémunération au regard de mes responsabilités actuelles.",
  "requested_effective_date": "2027-01-01",
  "requested_monthly_amount": 250000
}
```

Valeurs de `type` : `resignation`, `salary_increase`, `other`. Le motif doit compter au moins 20 caractères. Démission et augmentation exigent une date future; l’augmentation exige aussi un montant mensuel positif. L’employé consulte ses demandes avec `GET /api/v1/employee/hr-requests`.

Admin et RH utilisent `GET /api/v1/{role}/hr-requests` (filtres `status`, `type`, `search`) puis examinent une demande :

```http
PATCH /api/v1/{role}/hr-requests/{request}/review
```

Corps requis : `status` (`approved` ou `rejected`) et `review_response` (réponse motivée). Pour une augmentation approuvée, fournir également `approved_monthly_amount` et `approved_effective_date`. La date et le montant approuvés mettent à jour l’historique de rémunération. Une demande déjà examinée renvoie `409`. L’API notifie l’employé et inscrit la décision à l’historique RH.

Les congés utilisent `GET/POST /api/v1/leave-requests` pour l’employé et `GET/PATCH /api/v1/{role}/leave-requests` pour leur examen.

## 7. Horaires, missions, tâches et sites

- `GET /api/v1/work-schedules/mine` retourne le planning de l’employé courant.
- Admin/RH gèrent les horaires sous `/api/v1/{role}/work-schedules` et les affectations via `/api/v1/{role}/work-schedule-plans` et `/api/v1/{role}/users/{user}/work-schedule-plan`.
- Admin/RH gèrent des modèles sous `/api/v1/{role}/schedule-templates`; un modèle peut être appliqué à un employé ou à un département.
- Les horaires initiaux sont 08 h 30–18 h 00 avec 15 minutes de grâce. Les jours de travail sont affectés par employé; ne supposez pas que chaque employé travaille cinq jours.
- Les tâches quotidiennes de l’employé utilisent `/api/v1/daily-tasks`. Les missions attribuées sont sous `/api/v1/employee/assigned-tasks`; l’administration les attribue via `/api/v1/admin/assigned-tasks`. RH peut utiliser `/api/v1/hr/mission-suggestions` pour obtenir des suggestions.
- Les messages privés sont envoyés par l’administration via `/api/v1/admin/employee-messages` et consultés sous `/api/v1/employee/messages`.
- L’administration gère les sites sous `/api/v1/admin/work-sites`; RH dispose d’une consultation via `GET /api/v1/hr/work-sites`.

Pour les listes paginées, conserver `meta` et `links`, et ne pas supposer qu’une liste ou ses métadonnées sont toujours présentes en cas d’erreur ou de réponse partielle.

## 8. Rémunération et suivi des paiements

La rémunération est un montant mensuel brut fixe avec devise et dates d’effet. Admin/RH consultent et modifient l’historique sous `/api/v1/{role}/users/{user}/compensation`. L’estimation mensuelle se lit sur `/api/v1/{role}/payroll/estimate?month=YYYY-MM`; il s’agit d’un brut, sans retenues, cotisations ni net calculé.

Le suivi des paiements :

- Admin/RH génèrent une période via `POST /api/v1/{role}/payroll/payments/generate` avec `month` (`YYYY-MM`) et `scheduled_on` (`YYYY-MM-DD`).
- Les listes filtrées sont sous `GET /api/v1/{role}/payroll/payments?month=YYYY-MM`.
- Une seconde personne valide via `PATCH /api/v1/{role}/payroll/payments/{payment}/approve`. La personne ayant généré le paiement ne peut pas le valider.
- Un report utilise `PATCH /api/v1/{role}/payroll/payments/{payment}/delay` avec `expected_on`, `employee_message` et `internal_reason`. Le message est envoyé à l’employé; le motif interne reste réservé au RH et à l’admin.
- Après le paiement réel effectué hors de l’application, un utilisateur autorisé confirme avec `PATCH /api/v1/{role}/payroll/payments/{payment}/paid`.
- L’employé consulte ses paiements sur `GET /api/v1/employee/payroll/payments`.

Ces endpoints suivent le paiement et ses approbations; ils ne déclenchent pas de virement bancaire.

## 9. Notifications

| Méthode | Route | Usage |
|---|---|---|
| `GET` | `/api/v1/notifications` | Lister les notifications du compte. |
| `PATCH` | `/api/v1/notifications/{notificationId}/read` | Marquer une notification comme lue. |

Les notifications incluent notamment les absences, retards, congés, demandes RH, anniversaires et événements de paie. Elles sont persistées en base. Reverb peut diffuser les événements en temps réel sur le canal privé du compte; le frontend peut conserver une actualisation périodique comme secours. Les notifications natives FCM/APNs ne sont pas configurées.

## 10. Réponses, erreurs et dates

- Ressource simple : généralement `{ "data": { ... } }`.
- Collection : `{ "data": [...], "links": { ... }, "meta": { ... } }`.
- Validation : `422`, avec `message` et parfois les champs sous `errors`.
- Conflit métier (par exemple demande déjà examinée) : `409`.
- Limitation de débit : `429`.
- Les erreurs peuvent avoir des formes différentes; se baser d’abord sur le code HTTP et présenter `message` si disponible.
- Les dates d’effet et dates calendaires sont des chaînes `YYYY-MM-DD`; les horodatages sont ISO 8601; les heures d’horaire sont `HH:mm`.
- Pour afficher une date sans décalage de fuseau, traiter les dates calendaires comme des dates locales de calendrier plutôt que comme un instant UTC.

## 11. Configuration et démarrage local

Dans `backapi`, configurez la base MySQL, les secrets d’application/JWT et le SMTP. Puis :

```bash
php artisan migrate --seed
php artisan serve
```

Dans `presenceapp`, définissez `API_BASE_URL=http://127.0.0.1:8000/api`, installez les dépendances et lancez `pnpm dev`. Pour les notifications temps réel, configurez Reverb dans le backend et les variables publiques de connexion Reverb dans le frontend. La clé secrète de borne reste côté serveur.

Pour les commandes planifiées, lancez `php artisan schedule:work`; pour les événements en file, lancez `php artisan queue:work`. Consultez également le [cahier des charges backend](cahier-des-charges-backend.md) et le [README du frontend](../../presenceapp/README.md).
