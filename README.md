# Gestion de présence — API Laravel

API REST Laravel pour l’application web [`presenceapp`](../presenceapp/README.md). Elle gère l’authentification, les droits par rôle, les employés, les horaires, les pointages et les fonctions RH.

## Prérequis

- PHP 8.3 ou supérieur
- Composer
- MySQL (ou une base prise en charge par Laravel)
- Node.js est facultatif pour compiler les ressources Vite du backend

## Installation locale

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```

Configurer la connexion à la base dans `.env`, puis exécuter :

```bash
php artisan migrate --seed
php artisan serve
```

La commande de seed peut créer des comptes de démonstration. Configurez les variables attendues par les seeders et utilisez des mots de passe locaux robustes; ne réutilisez pas ces comptes en production. Pour démarrer sans données de démonstration, exécutez `php artisan migrate`.

L’API est disponible sous `/api/v1`. La documentation interactive Scramble est exposée sur `/docs/api` lorsque l’environnement le permet.

## Modules

- **Comptes et employés** : création et gestion des profils, rôles admin/RH/employé, photos, activation et désactivation.
- **Pointage** : arrivée et départ via session, ou badge QR combiné à une clé de borne par site; vérification du site et du rayon autorisé.
- **Horaires** : modèles de planning réutilisables et affectations individuelles. Les horaires initiaux utilisent 08 h 30–18 h 00 et 15 minutes de grâce; les jours ouvrés sont configurables par employé.
- **Espace employé** : tâches et missions affectées, messages, demandes de congé, historique de paie et demandes RH.
- **Gestion RH** : demandes de démission, d’augmentation et demandes diverses; décision motivée, notifications et journal d’audit. Une augmentation approuvée crée un historique de salaire à sa date d’effet. Une démission approuvée ne désactive pas automatiquement le compte.
- **Rémunération et paie** : historique de salaires mensuels fixes, estimation brute, génération et suivi des paiements, validation à deux personnes, report avec motif privé et notification à l’employé.
- **Rapports** : filtres de présence, export XLSX et journal RH.
- **Notifications et cycle de vie** : notifications de présence, retards, congés, demandes RH et paie; listes de contrôle d’intégration et de départ.

## Limites actuelles de la paie

Le calcul utilise un salaire mensuel fixe et produit une estimation brute. Les retenues, cotisations et heures supplémentaires ne sont pas calculées. Le suivi du statut « payé » est une confirmation saisie dans l’application : aucun virement bancaire réel n’est initié. Configurez un fournisseur de paiement avant toute automatisation bancaire.

## Services en arrière-plan

Pour les e-mails, configurez un mailer SMTP dans `.env`. Pour les notifications temps réel, configurez Reverb (`BROADCAST_CONNECTION=reverb` et variables `REVERB_*`). En développement, lancez les processus requis :

```bash
php artisan reverb:start
php artisan queue:work
php artisan schedule:work
```

En production, gérez ces processus avec un superviseur et configurez le cron Laravel pour exécuter `php artisan schedule:run` chaque minute.

Les exports XLSX nécessitent l’extension PHP `zip` (`ZipArchive`).

## Documentation complémentaire

- [Contrat d’intégration frontend](docs/FRONTEND_INTEGRATION.md)
- [Cahier des charges backend](docs/cahier-des-charges-backend.md)
- [Journal des changements](CHANGELOG.md)

Les routes protégées exigent un JWT valide. Les routes RH et admin vérifient également le rôle; la validation des permissions reste faite par le backend, même si le frontend masque certaines pages.
