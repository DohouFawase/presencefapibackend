<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## API de gestion de présence

Les routes de présence sont sous `/api/v1`. Les routes administrateur et
l’historique employé nécessitent un jeton JWT dans `Authorization: Bearer <token>`.
Les comptes administrateurs doivent avoir le rôle `admin`; les autres comptes
ont le rôle `employee` par défaut.

### Documentation OpenAPI

Scramble expose l’interface interactive sur `/docs/api` et le document OpenAPI
JSON sur `/docs/api.json`. La documentation est limitée à l’environnement local
par défaut. Le titre est « API de gestion des présences » et sa version peut
être définie avec `API_VERSION` (valeur par défaut : `1.0.0`).

### Départements, modèles d’horaires, paie estimative et Excel

Les migrations de ces modules doivent être appliquées avant de les utiliser :

```bash
php artisan migrate
```

L’administration peut gérer les départements (`/api/v1/admin/departments`),
les modèles d’horaires (`/api/v1/admin/schedule-templates`) et les appliquer à
un employé ou à un département. Les employés peuvent être affectés à un
département lors de leur création ou modification; les filtres employés et
rapports acceptent `department_id`.

La paie actuellement fournie est une estimation mensuelle **brute fixe** :
enregistrez le montant, la devise et sa date d’effet dans
`/api/v1/admin/users/{user}/compensation`, puis demandez
`/api/v1/admin/payroll/estimate?month=YYYY-MM`. Les retenues, cotisations,
heures supplémentaires et le net à payer ne sont pas calculés.

Les rapports de présence et l’estimation de paie disposent d’un export XLSX
administrateur. Le backend utilise PHP `ZipArchive`; l’extension `zip` doit être
activée sur l’environnement serveur.

Le cahier des charges détaillé est disponible dans
[docs/cahier-des-charges-backend.md](docs/cahier-des-charges-backend.md).

Le guide détaillé de connexion du frontend, avec les flux JWT, QR/borne,
payloads, réponses et erreurs, se trouve dans
[docs/FRONTEND_INTEGRATION.md](docs/FRONTEND_INTEGRATION.md).

### Routes

| Méthode                     | Route                             | Accès            | Description                                               |
| --------------------------- | --------------------------------- | ---------------- | --------------------------------------------------------- |
| `GET`                       | `/api/v1/attendance`              | Employé          | Historique de ses pointages                               |
| `POST`                      | `/api/v1/attendance/check-in`     | Employé          | Enregistrer l’arrivée                                     |
| `POST`                      | `/api/v1/attendance/check-out`    | Employé          | Enregistrer le départ                                     |
| `PATCH`                     | `/api/v1/account/password`        | Authentifié      | Modifier son mot de passe                                 |
| `POST`                      | `/api/v1/attendance/qr/check-in`  | Badge QR + borne | Pointer l’arrivée sans session                            |
| `POST`                      | `/api/v1/attendance/qr/check-out` | Badge QR + borne | Pointer le départ sans session                            |
| `GET`                       | `/api/v1/notifications`           | Authentifié      | Lire ses notifications                                    |
| `PATCH`                     | `/api/v1/notifications/{id}/read` | Authentifié      | Marquer une notification comme lue                        |
| `GET` | `/api/v1/admin/users` | Admin | Lister les employés |
| `GET` | `/api/v1/admin/users/{user}` | Admin | Lire un employé avant modification |
| `POST` | `/api/v1/admin/users` | Admin | Créer un employé |
| `PATCH` | `/api/v1/admin/users/{user}` | Admin | Modifier un employé |
| `DELETE` | `/api/v1/admin/users/{user}` | Admin | Désactiver un employé |
| `PATCH` | `/api/v1/admin/users/{user}/activate` | Admin | Réactiver un employé |
| `GET/POST/PUT/PATCH/DELETE` | `/api/v1/admin/work-sites`        | Admin            | Gérer les sites et leur rayon GPS                         |
| `GET/POST/PUT/PATCH/DELETE` | `/api/v1/admin/work-schedules`    | Admin            | Gérer les horaires des employés                           |
| `GET`                       | `/api/v1/admin/attendances`       | Admin            | Consulter les pointages (`user_id`, `date`, `from`, `to`) |

La création publique de compte est désactivée : seul un administrateur peut
créer un employé via `POST /api/v1/admin/users`. Le serveur génère son mot de
passe initial et son badge QR, puis envoie les deux dans le même courriel. Le
mot de passe n’est jamais renvoyé dans la réponse API et seul son hash est
conservé en base. `badge_qr_payload` est renvoyé à l’administrateur pour
afficher ou imprimer la carte; seul son hash est aussi conservé en base.

Configurez un serveur SMTP dans `backapi/.env` (`MAIL_MAILER=smtp`,
`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` et
`MAIL_FROM_ADDRESS`) avant de créer un employé; les mailers `log` et `array` ne
distribuent pas de courriels. La création est annulée si l’envoi échoue.
`POST /api/v1/admin/users/{user}/attendance-badge` renouvelle ensuite le QR,
envoie la nouvelle carte et invalide l’ancien code sans modifier le mot de
passe. `DELETE` sur la même route révoque le badge.

Après connexion, l’employé est dirigé vers son espace personnel, où il peut
consulter ses pointages et modifier son mot de passe avec son mot de passe
actuel. `PATCH /api/v1/account/password` valide le mot de passe actuel et
conserve uniquement le hash du nouveau.

Chaque salarié ne peut enregistrer qu’une arrivée et un départ par journée
locale, même si plusieurs sites ou horaires lui sont associés. Le QR est un
secret porteur : le serveur attribue le pointage au propriétaire du badge, mais
ne peut pas vérifier l’identité physique de la personne qui le présente.

`PATCH /api/v1/admin/users/{user}` modifie le nom, le prénom ou l’e-mail.
`DELETE /api/v1/admin/users/{user}` désactive le compte sans effacer l’historique
et révoque son badge. Un pointage ouvert doit être clôturé avant le retrait.
Les sessions JWT et les alertes d’absence sont bloquées pour un compte inactif.
`PATCH /api/v1/admin/users/{user}/activate` réactive le compte; un nouveau badge
QR doit alors être émis.

La borne doit aussi recevoir une clé propre au site via
`POST /api/v1/admin/work-sites/{workSite}/attendance-kiosk`. Elle n’est affichée
qu’une fois; une nouvelle émission remplace la clé précédente et `DELETE` la
révoque. La borne envoie les deux secrets (`badge_token` et `kiosk_token`) à
`/attendance/qr/check-in` ou `/attendance/qr/check-out`, sans JWT ni coordonnées
fournies par l’employé. Le pointage est associé au site enregistré pour cette
borne. Gardez les QR et la clé de la borne confidentiels; révoquez-les s’ils
sont perdus ou copiés.

Les routes de pointage JWT contiennent `latitude` et `longitude`; le serveur
refuse une position qui dépasse le rayon configuré. Les routes QR utilisent le
site associé à la borne et n’acceptent pas de coordonnées envoyées par l’employé.

Les réponses API sont formatées par les ressources dans `app/Http/Resources/V1`.
Les collections paginées suivent le format Laravel `data`, `links` et `meta`;
les heures sont renvoyées en `HH:mm`, les horodatages en ISO 8601 et les
coordonnées de pointage sont regroupées dans les objets `check_in_location` et
`check_out_location`.

Les alertes d’absence sont déclenchées après le délai de grâce de l’horaire,
enregistrées en base et diffusées en temps réel sur le canal privé
`App.Models.User.{uuid}` comme notification Laravel de type
`employee.absence.alert`. Pour activer la diffusion, configurez
`BROADCAST_CONNECTION=reverb` et les variables `REVERB_*`, puis lancez
`php artisan reverb:start`. Le planificateur doit aussi tourner avec
`php artisan schedule:work` (ou la tâche cron Laravel en production).

Cette diffusion Reverb fournit les notifications temps réel dans l’application;
l’envoi de notifications natives push Android/iOS (FCM/APNs) n’est pas encore
configuré.

### Organisation des repositories

Les contrôleurs valident les requêtes et formattent les réponses. Les contrats
sont dans `app/Repositories/Contracts`, leurs implémentations Eloquent dans
`app/Repositories/Eloquent`, et leurs liaisons sont déclarées dans
`app/Providers/AppServiceProvider.php`.

### Données de démonstration

Après avoir configuré `ADMIN_SEED_EMAIL`, `ADMIN_SEED_PASSWORD` et
`DEMO_EMPLOYEE_PASSWORD` dans `.env`, lancez :

```bash
php artisan migrate --seed
```

Le seeder crée l’admin, cinq employés de démonstration, le site de Dédokpo aux
coordonnées configurées et des horaires pour chaque employé (lundi-vendredi,
08:30-18:00, délai de grâce de 15 minutes). Les employés utilisent le mot de
passe défini par `DEMO_EMPLOYEE_PASSWORD`. Les mots de passe doivent contenir au
moins 8 caractères. Le seeder est idempotent et refuse l’environnement
`production`.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).




ADMIN_SEED_EMAIL=admin@votre-entreprise.bj
ADMIN_SEED_PASSWORD=password123
DEMO_EMPLOYEE_PASSWORD=password123
