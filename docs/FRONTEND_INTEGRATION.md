# Guide d’intégration frontend — API de présence

Ce guide décrit les routes et le comportement de l’API Laravel actuellement
disponible. Le backend ne contient pas l’application web/mobile ni le lecteur
QR : le frontend doit appeler les routes ci-dessous et afficher les réponses.

## 1. Environnements et accès

La base des routes API est `/api`.

| Environnement | Base URL exemple |
| --- | --- |
| Backend local | `http://127.0.0.1:8000/api` |
| Production | `https://<domaine-api>/api` |

La valeur de production doit utiliser HTTPS. Dans le frontend, gardez la base
URL dans une variable d’environnement (par exemple `VITE_API_BASE_URL`), pas
répétée dans les composants.

Pour les appels JSON, envoyez :

```http
Accept: application/json
Content-Type: application/json
```

Les routes authentifiées nécessitent en plus :

```http
Authorization: Bearer <access_token>
```

La documentation interactive Scramble est disponible en local à
`/docs/api`; le document OpenAPI est à `/docs/api.json`.

## 2. Deux façons de pointer

### Mode recommandé : badge QR et borne

L’employé ne se connecte pas. Il présente son QR individuel à la borne. La
borne envoie au backend le contenu du badge et sa clé secrète de site. Le
backend identifie l’employé, vérifie que le site et l’horaire conviennent, puis
enregistre l’arrivée ou le départ.

La borne n’envoie pas de latitude/longitude : elle est liée à un site connu par
le backend. Ce mécanisme évite de faire confiance à des coordonnées fournies
par le téléphone d’un employé.

### Mode téléphone avec JWT

Les anciennes routes `/attendance/check-in` et `/attendance/check-out` restent
disponibles. Elles exigent un JWT et des coordonnées GPS. Elles conviennent à
un frontend où l’employé possède une session, mais ne sont pas nécessaires pour
le parcours borne/QR.

## 3. Parcours QR à implémenter

### Étape A — L’administrateur se connecte

`POST /login`

```json
{
  "email": "admin@example.com",
  "password": "mot-de-passe"
}
```

Réponse `200` :

```json
{
  "message": "Connexion réussie",
  "user": {
    "uuid": "uuid-utilisateur",
    "name": "Aminata",
    "last_name": "Mensah",
    "email": "admin@example.com",
    "role": "admin",
    "is_active": true,
    "email_verified_at": null,
    "last_login_at": "2026-12-03T11:00:00+00:00"
  },
  "access_token": "<jwt>",
  "token_type": "bearer",
  "expires_in": 3600
}
```

La durée exacte est celle renvoyée par `expires_in` (en secondes). Pour les
routes admin, envoyer `Authorization: Bearer <access_token>`. Si le token est
refusé, l’interface doit demander une nouvelle connexion.

### Étape B — L’administrateur crée l’employé

La création publique de compte est désactivée. L’admin doit d’abord créer chaque
employé; le frontend ne doit pas proposer d’inscription libre.

Lister les employés :

```http
GET /api/v1/admin/users
Authorization: Bearer <access_token>
```

La réponse est paginée et contient les utilisateurs de rôle `employee`,
actifs et inactifs. Chaque ressource indique son état avec `is_active`.

Créer un employé :

```http
POST /api/v1/admin/users
Authorization: Bearer <access_token>
Content-Type: application/json
```

```json
{
  "name": "Aminata",
  "last_name": "Mensah",
  "email": "aminata@example.com"
}
```

Réponse `201` : une ressource utilisateur sous `data`, incluant son `uuid`,
`role: "employee"` et `is_active: true`. Le serveur génère un mot de passe
aléatoire qui n’est pas renvoyé : le pointage QR ne demande pas de connexion
employé. Le frontend ne doit pas envoyer de champ `role`; le serveur refuse ce
champ et fixe lui-même le rôle employé. En cas d’e-mail déjà utilisé ou
d’entrée invalide, le serveur renvoie `422` avec les erreurs de validation.

Utiliser le `uuid` reçu pour émettre le badge à l’étape suivante.

Modifier les champs du profil :

```http
PATCH /api/v1/admin/users/{user_uuid}
Authorization: Bearer <access_token>
Content-Type: application/json
```

Le corps peut contenir un ou plusieurs champs parmi `name`, `last_name` et
`email`. L’e-mail doit rester unique. Si l’e-mail change, `email_verified_at`
est remis à `null`. Le rôle ne peut pas être modifié via cette route.

Désactiver un employé sans supprimer son historique :

```http
DELETE /api/v1/admin/users/{user_uuid}
Authorization: Bearer <access_token>
```

Le compte devient inactif (`is_active: false`), son badge est révoqué et les
notifications d’absence cessent. Les horaires et les pointages sont conservés.
Les sessions JWT existantes sont refusées tant que le compte est inactif. Si un
pointage est encore ouvert, l’API répond `409`; l’employé doit d’abord pointer
son départ.

Réactiver un employé :

```http
PATCH /api/v1/admin/users/{user_uuid}/activate
Authorization: Bearer <access_token>
```

La réponse contient une ressource utilisateur avec `is_active: true`. Les
horaires restent en place, mais le badge ayant été révoqué n’est pas réactivé :
émettre un nouveau badge QR avant son prochain pointage.

### Étape C — L’administrateur émet le badge de l’employé

```http
POST /api/v1/admin/users/{user_uuid}/attendance-badge
Authorization: Bearer <access_token>
```

Aucun corps JSON n’est nécessaire. Réponse `201` :

```json
{
  "message": "Badge QR créé. Le code ne sera plus affiché après cette réponse.",
  "badge_qr_payload": "<secret-hexadécimal-de-64-caractères>"
}
```

Le frontend admin doit convertir **la valeur entière** de `badge_qr_payload`
en image QR, puis permettre de l’imprimer ou de la remettre à l’employé. Ce
secret n’est volontairement pas récupérable ensuite : si le badge est perdu,
réémettre un badge remplace immédiatement l’ancien. Seul un hash du secret est
conservé en base.

### Étape D — L’administrateur configure la borne du site

```http
POST /api/v1/admin/work-sites/{work_site_uuid}/attendance-kiosk
Authorization: Bearer <access_token>
```

Aucun corps JSON n’est nécessaire. Réponse `201` :

```json
{
  "message": "Clé de borne créée. Elle ne sera plus affichée après cette réponse.",
  "kiosk_token": "<secret-hexadécimal-de-64-caractères>"
}
```

Configurer cette clé sur la borne et la garder secrète. Elle n’est pas le QR
de l’employé et ne doit pas être imprimée avec les badges. Une nouvelle
émission remplace la clé précédente pour ce site.

> **Important pour le frontend :** ne mettez pas `kiosk_token` dans un bundle
> web public ni dans le QR de l’employé. Le frontend de borne doit être exécuté
> sur un appareil contrôlé et conserver sa clé dans une configuration locale
> protégée, ou passer par un backend de borne qui la garde côté serveur.

### Étape E — Scanner le badge et pointer

Après lecture du QR, le scanner obtient exactement la chaîne
`badge_qr_payload`. Pour l’arrivée :

```http
POST /api/v1/attendance/qr/check-in
Accept: application/json
Content-Type: application/json
```

```json
{
  "badge_token": "<contenu-lu-dans-le-QR-employe>",
  "kiosk_token": "<clé-configurée-sur-la-borne>"
}
```

Cette route QR n’utilise pas d’en-tête JWT et n’accepte pas de coordonnées.
Pour le départ, appeler `POST /api/v1/attendance/qr/check-out` avec le même
format de corps.

Exemple de réponse d’arrivée `201` ou de départ `200` :

```json
{
  "data": {
    "uuid": "uuid-pointage",
    "user_id": "uuid-employe",
    "work_site_id": "uuid-site",
    "work_schedule_id": "uuid-horaire",
    "attendance_date": "2026-12-03",
    "checked_in_at": "2026-12-03T08:30:12+01:00",
    "check_in_location": {
      "latitude": 6.368758,
      "longitude": 2.439743,
      "distance_meters": 0
    },
    "checked_out_at": null,
    "check_out_location": {
      "latitude": null,
      "longitude": null,
      "distance_meters": null
    },
    "work_site": {
      "uuid": "uuid-site",
      "name": "Site principal",
      "address": "Cotonou",
      "latitude": 6.368758,
      "longitude": 2.439743,
      "radius_meters": 200,
      "timezone": "Africa/Porto-Novo",
      "is_active": true
    },
    "work_schedule": {
      "uuid": "uuid-horaire",
      "user_id": "uuid-employe",
      "work_site_id": "uuid-site",
      "weekday": 4,
      "start_time": "08:30",
      "end_time": "18:00",
      "grace_period_minutes": 15,
      "is_active": true
    }
  },
  "message": "Pointage d’arrivée enregistré.",
  "employee": {
    "name": "Amadou",
    "last_name": "Diallo"
  }
}
```

Les valeurs de l’exemple sont indicatives. L’API demeure la source de vérité :
le frontend ne doit pas décider seul qu’un employé a pointé parce que le
scanner a lu un QR. Afficher le succès seulement après une réponse réussie du
serveur.

### Étape F — Traiter les erreurs de pointage QR

| HTTP | Signification / action frontend |
| --- | --- |
| `401` | Badge ou clé de borne inconnue/révoquée. Demander de vérifier le badge ou contacter l’administrateur. |
| `409` | Arrivée déjà enregistrée ou encore ouverte. Afficher le message serveur; ne pas créer un deuxième pointage. |
| `422` | Aucun horaire actif compatible, ou corps invalide. Afficher `message` et les erreurs de validation. |
| `429` | Limite de requêtes atteinte (120/minute par borne/IP sur les routes QR). Réessayer après un court délai. |
| `500` | Erreur serveur; ne pas afficher de succès et proposer une nouvelle tentative plus tard. |

En cas de réponse `422` de validation, Laravel renvoie généralement :

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "badge_token": ["The badge token field is required."]
  }
}
```

Les messages peuvent être localisés ou évoluer; privilégier le code HTTP et
les clés de `errors` plutôt qu’une comparaison exacte du texte.

## 4. Authentification et routes utilisateur

Le JWT sert à l’administration, à l’historique employé et aux notifications.
Il n’est pas nécessaire au pointage par borne.

| Méthode | Route | Authentification | Usage |
| --- | --- | --- | --- |
| `POST` | `/api/login` | Aucune | Connexion et récupération d’un JWT |
| `POST` | `/api/refresh` | JWT | Remplacer le JWT avant son expiration |
| `POST` | `/api/logout` | JWT | Invalider le JWT |
| `GET` | `/api/me` | JWT | Lire le profil courant |
| `POST` | `/api/forgot-password` | Aucune | Demander un lien de réinitialisation (`email`) |
| `POST` | `/api/reset-password` | Aucune | Réinitialiser avec `token`, `email`, `password`, `password_confirmation` |
| `GET` | `/api/email/verify/{id}/{hash}` | URL signée | Vérification via le lien envoyé par e-mail |
| `POST` | `/api/email/verification-notification` | JWT | Renvoyer l’e-mail de vérification |

Pour les appels authentifiés, ajouter le JWT à chaque requête. L’endpoint
`GET /api/me` renvoie un objet `user`. Le profil contient `uuid`, `name`,
`last_name`, `email`, `role`, `is_active`, `email_verified_at` et
`last_login_at`. Un compte inactif ne peut plus se connecter; ses requêtes
authentifiées reçoivent `403`.

L’inscription publique `/api/register` n’est pas exposée. Un administrateur
crée obligatoirement les employés avec `POST /api/v1/admin/users`; ne branchez
pas d’écran d’inscription publique.

## 5. Pointage depuis un téléphone avec GPS (option JWT)

Les deux routes suivantes nécessitent un JWT d’employé et une position obtenue
par les API de géolocalisation du navigateur ou du téléphone :

```http
POST /api/v1/attendance/check-in
POST /api/v1/attendance/check-out
```

Corps commun :

```json
{
  "latitude": 6.368758,
  "longitude": 2.439743
}
```

Le serveur compare les coordonnées au site assigné à l’horaire et refuse un
pointage au-delà de `radius_meters` (200 mètres par défaut). Le serveur vérifie
le jour de la semaine dans le fuseau horaire du site, que l’horaire soit actif,
et qu’une arrivée n’ait pas déjà été enregistrée pour cet horaire/date.
L’heure de départ ferme le pointage ouvert pour cet employé.

Réponses : arrivée `201`; départ `200`. Si la position est hors du périmètre,
la réponse est `403` avec `code: "outside_work_site_geofence"` et les champs
`distance_meters` et `allowed_radius_meters`. Le téléphone doit demander la
permission de localisation et gérer le refus de permission avant l’appel.

## 6. API d’administration

Toutes ces routes exigent un JWT d’administrateur (`role: "admin"`).

### Employés

| Méthode | Route | Usage |
| --- | --- | --- |
| `GET` | `/api/v1/admin/users` | Lister les employés (20 par page) |
| `POST` | `/api/v1/admin/users` | Créer un employé |
| `PATCH` | `/api/v1/admin/users/{user}` | Modifier nom, prénom ou e-mail |
| `DELETE` | `/api/v1/admin/users/{user}` | Désactiver et conserver l’historique |
| `PATCH` | `/api/v1/admin/users/{user}/activate` | Réactiver un employé |

`DELETE` ne supprime pas la ligne utilisateur. Il met `is_active` à `false` et
révoque le badge. Si un pointage est ouvert, la réponse est `409` et rien n’est
modifié. Les horaires et les pointages historiques sont conservés. Le
planificateur ignore les employés inactifs pour les alertes d’absence. À la
réactivation, les horaires conservés redeviennent utilisables, mais
l’administrateur doit émettre un nouveau badge.

### Sites

| Méthode | Route |
| --- | --- |
| `GET` | `/api/v1/admin/work-sites` |
| `POST` | `/api/v1/admin/work-sites` |
| `GET` | `/api/v1/admin/work-sites/{work_site}` |
| `PUT` / `PATCH` | `/api/v1/admin/work-sites/{work_site}` |
| `DELETE` | `/api/v1/admin/work-sites/{work_site}` |

Exemple de création :

```json
{
  "name": "Site principal",
  "address": "Cotonou",
  "latitude": 6.368758,
  "longitude": 2.439743,
  "radius_meters": 200,
  "timezone": "Africa/Porto-Novo",
  "is_active": true
}
```

`name`, `latitude`, `longitude` et `timezone` sont requis à la création. Le
rayon doit être entre 1 et 10 000 mètres. Les modifications `PATCH` peuvent
envoyer seulement les champs à changer. La suppression renvoie `409` si des
horaires utilisent encore le site.

### Horaires employés

| Méthode | Route |
| --- | --- |
| `GET` | `/api/v1/admin/work-schedules` |
| `POST` | `/api/v1/admin/work-schedules` |
| `GET` | `/api/v1/admin/work-schedules/{work_schedule}` |
| `PUT` / `PATCH` | `/api/v1/admin/work-schedules/{work_schedule}` |
| `DELETE` | `/api/v1/admin/work-schedules/{work_schedule}` |

Exemple de création :

```json
{
  "user_id": "uuid-employe",
  "work_site_id": "uuid-site",
  "weekday": 4,
  "start_time": "08:30",
  "end_time": "18:00",
  "grace_period_minutes": 15,
  "is_active": true
}
```

`weekday` suit la norme ISO : lundi `1`, mardi `2`, …, dimanche `7`.
Les heures sont au format 24 heures `HH:mm`; l’heure de fin doit être après
l’heure de début. Le délai de grâce est compris entre 0 et 180 minutes.
La suppression renvoie `409` si l’horaire a déjà des pointages.

### Consulter les pointages

```http
GET /api/v1/admin/attendances?user_id=<uuid>&date=2026-12-03
GET /api/v1/admin/attendances?from=2026-12-01&to=2026-12-31
```

Filtres possibles : `user_id`, `date`, `from`, `to`. Pour les employés
authentifiés, `GET /api/v1/attendance` renvoie seulement leur propre historique.
Les listes sont paginées; Laravel renvoie `data`, `links` et `meta`.

## 7. Notifications d’absence

Les notifications exigent un JWT :

| Méthode | Route | Usage |
| --- | --- | --- |
| `GET` | `/api/v1/notifications` | Lister les notifications du compte courant |
| `PATCH` | `/api/v1/notifications/{notificationId}/read` | Marquer une notification comme lue |

Une absence est signalée après l’heure de début de l’horaire plus
`grace_period_minutes`. Le planificateur backend doit exécuter
`attendance:notify-absences`. La notification d’absence a le type
`employee_absence` et contient `employee_id`, `employee_name`, `work_site`,
`attendance_date`, `notified_at` et `message`.

Le temps réel utilise Reverb et le canal privé
`App.Models.User.{uuid}`; l’événement est `employee.absence.alert`. Le client
doit être authentifié pour s’abonner au canal. Les notifications push natives
FCM/APNs ne sont pas configurées.

## 8. Format des réponses et erreurs

- Les ressources simples sont généralement enveloppées dans `data`.
- Les listes paginées ont les clés `data`, `links` et `meta`.
- Les réponses de pointage ajoutent un `message` au niveau supérieur.
- Les dates sont des chaînes ISO 8601; `attendance_date` est `YYYY-MM-DD`.
- Les heures d’horaire sont `HH:mm`.
- Les réponses d’erreur contiennent au minimum `message`; une erreur de
  validation peut aussi contenir `errors`, et une erreur métier peut contenir
  `code` et des détails.

Gérez les erreurs selon le statut HTTP et affichez le texte fourni par l’API.
Ne supposez pas que toutes les erreurs ont exactement la même structure.

## 9. Démarrage local et limites actuelles

1. Configurer `.env` et la base de données du backend.
2. Exécuter `php artisan migrate --seed` pour préparer la base et les données de
   démonstration (les mots de passe et e-mails de seed doivent être configurés).
3. Démarrer l’API avec `php artisan serve`.
4. Ouvrir `/docs/api` pour explorer les schémas générés par Scramble.

À noter pour planifier l’interface :

- Il n’y a pas de suppression définitive : la route `DELETE` désactive le
  compte et conserve l’historique.
- Le backend renvoie le contenu QR, pas une image QR. Le frontend admin doit
  générer l’image à partir de `badge_qr_payload`.
- Un badge QR est une preuve de possession, pas une vérification biométrique :
  une photo ou un badge prêté peut permettre à une autre personne de pointer
  depuis la borne. Un PIN ou une vérification visuelle par le responsable
  serait une évolution séparée.
- L’historique employé nécessite un JWT; le parcours QR seul n’offre pas
  actuellement d’écran d’historique sans connexion.
