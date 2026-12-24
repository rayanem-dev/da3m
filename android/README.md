# Siraj pour Android (TWA)

Première version de l'application Android : un **habillage TWA** (Trusted Web Activity, généré par [Bubblewrap](https://github.com/GoogleChromeLabs/bubblewrap)) autour de la PWA publiée sur `https://siraj.jawladev.com/`. Aucun code n'est réécrit : l'application affiche le vrai site en plein écran Chrome, donc **chaque mise à jour du site est visible sans republier l'application**. Les briques de la bibliothèque (Naïm, Installer, thème, pied de page) restent celles du site.

- Identifiant du paquet : `com.jawladev.siraj` — nom affiché : Siraj
- Rien n'est publié sur le Play Store sans l'accord du propriétaire.
- **Aucune clé de signature, aucun mot de passe dans le dépôt** (`.gitignore` bloque `*.keystore`, `*.jks`, `*.aab`, `*.apk`).

## Ce que le propriétaire fait (une seule fois)
1. Créer un compte développeur Google Play (frais uniques) : <https://play.google.com/console>.
2. Créer la **clé de signature** (elle reste chez lui, jamais envoyée dans une conversation) :
   `keytool -genkeypair -v -keystore siraj-android.keystore -alias siraj -keyalg RSA -keysize 2048 -validity 10000`
   Noter les deux mots de passe. Conserver le fichier en lieu sûr (sauvegarde hors ligne).
3. Ajouter dans GitHub → Settings → Secrets and variables → Actions :
   - **Secrets** : `ANDROID_KEYSTORE_BASE64` (`base64 -w0 siraj-android.keystore`), `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_PASSWORD` (et `ANDROID_KEY_ALIAS` si l'alias n'est pas `siraj`).
   - **Variable** `ANDROID_SHA256` : l'empreinte SHA-256 du certificat (publique, pas un secret), obtenue avec
     `keytool -list -v -keystore siraj-android.keystore -alias siraj | grep SHA256`
     Plusieurs empreintes possibles, séparées par une virgule (clé de téléversement + clé Play App Signing de la console).
4. Relancer le déploiement du site (Actions → « Déployer Siraj (PHP / FTP) » → Run workflow) : il publie `/.well-known/assetlinks.json` avec l'empreinte.
5. Lancer **Actions → « Android (TWA) » → Run workflow** : il produit le paquet de test `siraj-release.apk` et le paquet pour le Play Store `siraj-release.aab` (artefacts du run, conservés 14 jours). Rien n'est envoyé au Play Store par ce workflow.
6. Installer l'APK sur un téléphone, vérifier qu'**aucune barre d'adresse** n'apparaît (sinon l'empreinte `assetlinks.json` ne correspond pas à la clé), puis seulement envoyer l'AAB dans la console Play (piste « Test interne » d'abord).
7. Fiche Play : descriptions fr / ar / en, captures, **politique de confidentialité** `https://siraj.jawladev.com/confidentialite.html`, classification du contenu, formulaire « Sécurité des données ».

## Ce que fait le dépôt
- `android/twa-manifest.json` : configuration Bubblewrap (sans secret). Le numéro de version Android (`appVersionCode`) est calculé par le workflow (n° d'exécution) ; le nom de version est la version de Siraj (`version.json`).
- `.github/workflows/android.yml` : build **manuel seulement**, uniquement avec les secrets du propriétaire ; échoue clairement s'ils manquent.
- `php/public/.well-known/assetlinks.json` : publié vide (`[]`, il n'autorise rien) ; le déploiement du site le remplit avec `ANDROID_SHA256`. Règle `.htaccess` : servi en JSON UTF-8, sans cache.
- Test : `cd appscript && node --test dev/android.test.js` ; contrôle en ligne : `curl -s https://siraj.jawladev.com/.well-known/assetlinks.json`.

## Différences avec la PWA
| Sujet | Android (TWA) |
|---|---|
| Notifications | Pas de notifications push web dans Siraj aujourd'hui (notifications dans l'application + e-mail / SMS) : rien à porter. `enableNotifications` est désactivé. |
| Caméra / QR | Non utilisés. |
| Hors ligne | Identique à la PWA : le service worker est volontairement sans cache, l'application demande le réseau. |
| Impression / téléchargements | Gérés par Chrome (impression d'un PDF, enregistrement des CSV / reçus) : **à vérifier sur un téléphone**. |
| Liens externes (vitrine, e-mail, téléphone) | S'ouvrent hors de l'application, comme attendu. |
| Pastille « Installer » | Masquée automatiquement (mode standalone). |
| Boutons flottants | Inchangés : Naïm, langue / thème et barre d'onglets ne se chevauchent pas (test `php/tests/flottants-e2e.js`). |

## Limites connues
- Le build n'a **pas pu être exécuté** dans l'environnement de développement de Claude (pas d'Android SDK ni de clé) : le workflow est écrit d'après la documentation de Bubblewrap et doit être validé par un premier lancement chez le propriétaire.
