# Siraj — version PHP / MySQL (jawladev.com/siraj)

Miroir de la version Apps Script : mêmes écrans (`public/app.html`, généré), même logique métier (`src/*.php`, un fichier par module `.gs`).

- **Une seule base MySQL** pour toutes les écoles : tables communes `siraj_clients`, `siraj_prospects`, `siraj_cache`, `siraj_props`, et un jeu de tables par école `siraj_c_<code>_…` (créé à la création de l'école). Le préfixe `table_prefix` permet de partager la base avec Sijil.
- **Fichiers** déposés : dossier `data/fichiers/<code>/` du dossier privé (fermé par `.htaccess`).
- **Installation** : déposer (workflow `deploy-php.yml`), créer `config.php` (modèle `config.sample.php`), ouvrir `install.php` (crée les tables communes et le compte éditeur, code `ADMIN`), le supprimer. Cron : `*/15 * * * * php …/cron.php` (rappels et notifications).
- **Après chaque évolution de `appscript/`** : `node appscript/dev/gen-php.js`, reporter la logique dans `src/`, puis `SIRAJ_CONFIG=/tmp/siraj_test_config.php php php/tests/scenario.php` (MariaDB local).
- Différences : déclencheurs Apps Script remplacés par le cron ; lien d'agenda `api.php?ical=…` ; e-mail par `mail()` ou SMTP (`config.php`).
