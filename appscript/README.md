# Siraj — application Apps Script

## Installation (10 minutes)

1. Créez un **Google Sheet** vide (c'est le *classeur principal* : annuaire des écoles + votre compte). **Extensions → Apps Script**.
2. Déploiement du code avec **clasp** (recommandé) :
   ```bash
   npm install -g @google/clasp && clasp login
   cd appscript
   echo '{"scriptId":"<ID_DU_SCRIPT>","rootDir":"."}' > .clasp.json
   ./deploy.sh new          # envoie les fichiers et crée le déploiement ; ensuite : ./deploy.sh
   ```
   Sous **Windows (PowerShell)** : `.\deploy.ps1` (envoie le code **et** met à jour le déploiement existant : l'adresse `/exec` ne change jamais) ; `.\deploy.ps1 -New` crée un nouveau déploiement (nouvelle adresse).
   (L'ID du script : Paramètres du projet. Activez l'API Apps Script : <https://script.google.com/home/usersettings>.)
3. Dans l'éditeur → ⚙ **Paramètres du projet → Propriétés du script**, ajoutez :
   `OWNER_EMAIL` (votre e-mail), `OWNER_PASSWORD` (≥ 6 caractères, provisoire), éventuellement `OWNER_EMAILS` (éditeurs ayant accès aux classeurs des écoles).
4. Lancez la fonction **`installDa3m`** (▶) et acceptez les autorisations (Sheets, Drive, e-mail, déclencheurs). Elle crée la structure et votre compte suprême.
5. **Déployer → Nouveau déploiement → Application Web** — *Exécuter en tant que : moi* ; *Accès : tout le monde* (l'accès est protégé par identifiant et mot de passe). Copiez l'adresse `/exec` dans `exec.json` (racine du dépôt).
6. Connectez-vous (code **ADMIN**, votre e-mail) → **Réglages → Activer les rappels automatiques** (déclencheur toutes les 15 min : rappels la veille et 1 h avant, relances de paiement, génération des séances).
7. **Écoles → Nouvelle école** : le directeur reçoit un e-mail d'invitation (et vous obtenez le message à transmettre par WhatsApp / SMS).

**Page d'accueil** : c'est la version PHP / MySQL, publiée sur `https://siraj.jawladev.com/` par le workflow `Déployer Siraj (PHP / FTP)` (voir `php/README.md`). Après un changement de `appscript/`, lancer `node dev/gen-php.js`.

**Mises à jour** : `git pull` puis `.\deploy.ps1` (Windows) ou `./deploy.sh` (l'adresse `/exec` ne change pas ; les données ne sont pas touchées). Les colonnes ajoutées par une nouvelle version sont créées au besoin (`Setup.repairStructure`).

## Déploiement automatique (GitHub → Apps Script)

À chaque mise à jour de `appscript/` sur la branche principale, le workflow `.github/workflows/deploy.yml` lance les tests, envoie le code dans Apps Script (`clasp push`) et publie une nouvelle version du déploiement existant : **l'adresse `/exec` ne change pas** et `deploy.ps1` n'est plus nécessaire. Si un test échoue, rien n'est envoyé.

Configuration, une seule fois (Settings → Secrets and variables → Actions → New repository secret) :
- `CLASPRC_JSON` : contenu de `~/.clasprc.json` (le même que pour Darsy+ si c'est le même compte Google) ;
- `SIRAJ_SCRIPT_ID` : ID du script (Apps Script → Paramètres du projet) ;
- `SIRAJ_DEPLOYMENT_ID` : ID du déploiement (fichier `appscript/.deployment-id`, ou Déployer → Gérer les déploiements).

Sans ces trois secrets, le workflow fait les tests et ignore l'envoi, avec un avertissement.

## Limites Google à connaître

* E-mails : ~100/jour (compte gratuit) — Siraj s'arrête à 90/jour et par école ; les notifications dans l'application ne sont pas limitées.
* Une exécution Apps Script est limitée à 6 minutes ; un classeur Google Sheets confortable jusqu'à quelques centaines d'élèves par école.
* Notifications « push » du téléphone : non incluses en bêta (les alertes passent par la boîte de notifications, l'e-mail et l'abonnement agenda avec alarme).

## Modèle de facturation (résumé)

* Un **groupe** a un tarif et un mode : *session* (paquet de N séances), *mois*, *séance* ou *tarif libre*.
* Les **cycles** se calculent sur les séances non annulées du groupe : annuler / ajouter une séance décale les sessions automatiquement.
* Un élève qui arrive en cours de session paye **au prorata des séances restantes** (réglable) ; la session suivante est entière.
* Les paiements (espèces, virement, CCP, BaridiMob, chèque) sont enregistrés à la main, avec **reçu numéroté** ; un paiement sans échéance choisie solde la plus ancienne session impayée, l'excédent se reporte.
* Règle d'absence au choix de l'école (toute absence compte / justifiée = rattrapage / tout se rattrape).

## Fichiers

`Config` (tables, rôles) · `Store` (Sheets + cache) · `Tenants` (écoles, licences) · `Auth` / `Users` · `Groups` · `Seances` · `Presences` · `Students` · `Billing` · `Accounting` · `Notify` · `Annonces` · `Messages` · `Suivi` · `Files` · `Ical` · `Archive` · `Main` (dispatcher). Interface : `App.html` (noyau) + `Views*.html`, `Style.html`, `I18n.html` (généré).
