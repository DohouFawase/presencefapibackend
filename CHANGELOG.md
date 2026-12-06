# Journal des changements

## 2026-12-06 — API RH, paie et organisation des équipes

### Ajouté

- Demandes RH employé (démission, augmentation, demande diverse), décisions motivées, notifications et journalisation.
- Application d’une augmentation approuvée dans l’historique de rémunération à la date d’effet choisie.
- Gestion du suivi des paiements de paie, génération par période, validation par une seconde personne, reports motivés et notifications privées à l’employé.
- Profil employé complet, préférences de notification, photo, département et tâches d’intégration/de départ.
- Affectations d’horaires réutilisables via modèles; valeur initiale de 08 h 30 à 18 h 00 avec 15 minutes de grâce.
- Missions, messages et demandes de congé pour l’espace employé.
- Exports XLSX des rapports de présence et de l’estimation de paie, ainsi que journal d’audit RH.

### Amélioré

- Les retards sont déterminés à partir de l’horaire affecté et du délai de grâce; le pointage est conservé comme présence.
- La paie reste une estimation mensuelle brute à salaire fixe; le statut de paiement est suivi sans initier de virement bancaire.
- Les endpoints de demandes RH sont disponibles aux employés, RH et admins selon leurs rôles.

### Base de données

- Ajout des migrations de suivi des paiements, du processus de double validation et des demandes RH. Exécuter `php artisan migrate` après mise à jour.

### Documentation

- README backend réécrit avec installation, modules, services de fond et limites fonctionnelles.
- Cycle d’intégration et de départ détaillé dans le cahier des charges, avec les étapes automatiques, le suivi RH et les limites du processus.
- Guide d’intégration frontend actualisé avec les parcours de compte, RH, checklist, paie, pointage et notifications.
