# Siraj — version PHP / MySQL (siraj.jawladev.com)

Miroir de la version Apps Script : mêmes écrans (`public/app.html`, généré), même logique métier (`src/*.php`, un fichier par module `.gs`).

- **Une seule base MySQL** pour toutes les écoles : tables communes `siraj_clients`, `siraj_prospects`, `siraj_cache`, `siraj_props`, et un jeu de tables par école `siraj_c_<code>_…` (créé à la création de l'école). Le préfixe `table_prefix` permet de partager la base avec Sijil.
- **Fichiers** déposés : dossier `data/fichiers/<code>/` du dossier privé (fermé par `.htaccess`).
- **Installation** : déposer (workflow `deploy-php.yml`), créer `config.php` (modèle `config.sample.php`), ouvrir `install.php` (crée les tables communes et le compte éditeur, code `ADMIN`), le supprimer. Cron : `*/15 * * * * php …/cron.php` (rappels et notifications).
- **Après chaque évolution de `appscript/`** : `node appscript/dev/gen-php.js`, reporter la logique dans `src/`, puis `SIRAJ_CONFIG=/tmp/siraj_test_config.php php php/tests/scenario.php` (MariaDB local).
- Différences : déclencheurs Apps Script remplacés par le cron ; lien d'agenda `api.php?ical=…` ; e-mail par `mail()` ou SMTP (`config.php`).

## Démonstration en un clic et page d'essai
- **Démo** : école fictive `DEMO` (comptes `demo` / `demo`, `demo-secretaire`, `demo-prof`, `demo-parent`, tous avec le mot de passe `demo`), données relatives à la date du jour (`src/Demo.php`). Bouton « Essayer la démo en un clic » sur l'écran de connexion, ou lien direct `https://siraj.jawladev.com/?demo=directeur` (`secretaire`, `prof`, `parent`). Bandeau « Démonstration » avec changement de profil.
- **Remise à zéro chaque nuit** : au premier accès de la journée (`demoStart`, connexion `DEMO`) et par `cron.php`.
- **Garde-fous** : aucun e-mail ni SMS ne part de l'école `DEMO` ; pas de dépôt de fichiers, de changement de mot de passe, de message à l'éditeur ni de réglage SMS ; limite de 60 démarrages par heure et par adresse IP ; l'école est exclue des statistiques de la console éditeur.
- **Page « essai gratuit »** : `essai.html` (FR / AR / EN) : bouton démo + formulaire de demande d'essai (reçue dans la console éditeur, « Demandes d'essai »).
- **Tests** : `SIRAJ_CONFIG=… php php/tests/scenario.php` (démo comprise) puis, serveur lancé (`php -S localhost:8099 -t php/public`), `node php/tests/demo-e2e.js` (4 profils, tous les écrans, FR / AR / EN, clair / sombre, mobile).


## API d'administration JawlaDev (lecture seule)
`GET /jawla-admin/v1/ping` et `GET /jawla-admin/v1/clients` : liste des écoles et de leur licence pour la console JawlaDev (appel de serveur à serveur). Signature HMAC-SHA256 (`X-JD-Time`, `X-JD-Nonce`, `X-JD-Sig`) avec la clé secrète **`JAWLA_ADMIN_KEY`** (≥ 32 caractères, variable d'environnement de l'hébergement ou, à défaut, `jawla_admin_key` dans `config.php` ; jamais dans le dépôt) ; sans clé, 503. HTTPS seulement (jamais de redirection), `Cache-Control: no-store`, pas de CORS, 30 appels par minute, nonces à usage unique 5 minutes, journal `data/jawla-admin.log` (date et résultat). Code : `src/JawlaAdmin.php`, `public/jawla-admin.php` ; test : `SIRAJ_CONFIG=… php tests/jawla-admin.php`.
