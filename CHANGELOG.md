# Journal des versions

## 2026.12.26.1 — Android : contrôle de lancement sur émulateur
- job `lancement` (mode essai) : émulateur Android 14, installation de l'APK, lancement, échec si FATAL EXCEPTION dans logcat (astuce de Nadi)

## 2026.12.25.5 — Android : minSdk 24, mode APK d'essai
- `minSdkVersion` 24 ; option `cle_de_test` du workflow Android : clé jetable créée dans le run, aucun secret, artefact « siraj-android-ESSAI » inutilisable pour le Play Store

## 2026.12.25.4 — Android : enableSiteSettingsShortcut = true
- Sans lui Bubblewrap 1.28.1 ne déclare pas `ManageDataLauncherActivity` et l'application plante au lancement (retour de Sijil, testé sur téléphone) ; contrôle ajouté au workflow

## 2026.12.25.3 — workflow Android : R8 désactivé
- `minifyEnabled true` → `false` après `bubblewrap update` (l'APK plantait au lancement : « Component class R.u does not exist », retour de Sijil sur téléphone), avec contrôle bloquant

## 2026.12.25.2 — workflow Android : jcenter remplacé par mavenCentral après `bubblewrap update`

## 2026.12.25.1 — workflow Android durci (retours de Boutika)
- liens bin/ et lib/ à la racine du SDK, 3 essais contre les 429 de Maven, résumé `aapt2 dump badging`

## 2026.12.24.2 — application Android : première compilation réussie
- APK + AAB compilés et signés avec une clé de test jetable (hors dépôt) : paquet `com.jawladev.siraj`, version 2026.12.24.2, nom « Siraj »
- Correction : la clé Bubblewrap est `appVersion` (et non `appVersionName`, qui laissait le nom de version vide) — configuration, workflow et test

## 2026.12.24.1 — préparation de l'application Android (TWA)
- `android/` : configuration Bubblewrap (`com.jawladev.siraj`) et pas à pas ; workflow `android.yml` (manuel, secrets du propriétaire, ne publie rien) ; `/.well-known/assetlinks.json` (vide, rempli au déploiement par la variable `ANDROID_SHA256`) servi par `.htaccess` ; test `appscript/dev/android.test.js`
- Non vérifié : la compilation de l'APK / AAB (pas d'Android SDK ni de clé ici) ; à valider par un premier lancement chez le propriétaire

## 2026.12.23.2 — aucun chevauchement entre éléments flottants
- Mobile : le bouton Naïm et les réglages langue / thème se placent au-dessus de la barre d'onglets, dont la hauteur est mesurée (`--tb`, profil éditeur : 72 px au lieu de 55 px)
- Nouveau test `php/tests/flottants-e2e.js` : mesure par rectangles, tous profils, tous écrans, FR / AR / EN, clair / sombre, 390 px et 1280 px, démo comprise

## 2026.12.23.1 — brique lib `naim` 1.3.0
- `naim.js` recopié tel quel de `lib` main (pastille d'icône, action « Essayer gratuitement ») ; options et règles d'hôte inchangées

## 2026.12.22.5 — bouton de l'assistant Naïm (brique lib `naim` 1.0.0)
- `naim.js` copié tel quel de `lib`, monté par `index.php` (`Naim.monter({app:'siraj'})`, en bas à gauche, au-dessus de la barre d'onglets sur mobile) ; la pastille Installer l'évite ; CSP déjà couverte (`*.jawladev.com`)

## 2026.12.22.4 — base de passages pour l'assistant Naïm
- `naim-kb.json` publié à la racine du site, GÉNÉRÉ depuis l'aide intégrée (`kit/aide.json`) par `appscript/dev/gen-naim-kb.js` (schéma 1, 84 passages fr / ar / en, `version` = version.json, jamais le rôle éditeur) ; un test échoue s'il est périmé : à régénérer à chaque livraison
- Liens profonds `https://siraj.jawladev.com/#aide-<guide>` : après connexion, l'aide s'ouvre sur le bon guide
- `.htaccess` : `naim-kb.json` en JSON UTF-8, sans cache ; workflow PHP : fichier publié

## 2026.12.22.3 — plus de dépôt public de demandes d'essai
- Retiré : appel public `api.php?prospect=` (PHP) / `?prospect=` (Apps Script), `Prospects::soumettre`, formulaire d'`essai.html` (page et démo conservées). Tous les prospects passent par la vitrine ; fiches déjà reçues et console conservées.

## 2026.12.22.2 — lien « Essayer gratuitement »
- Le lien (connexion, bandeau de démo, kit, QR codes) mène directement au formulaire : https://jawladev.com/#siraj/essai

## 2026.12.22.1 — parcours de vente unique (décision du propriétaire, via JawlaDev)
- Écran de connexion : connexion seulement ; plus de bouton « Essayer la démo » ni de lien d'évaluation, remplacés par un lien discret « Pas encore client ? Essayer gratuitement » vers https://jawladev.com/#siraj
- `essai.html` conservée (lien envoyé par la vitrine après inscription) mais `noindex` et plus liée depuis l'application ; remise à zéro nocturne inchangée
- Kit : adresses et QR codes vers https://jawladev.com/#siraj (sources des générateurs)

## 2026.12.21.1 — pastille « Installer » : brique `boutoninstaller` 1.3.0
- `boutoninstaller.js` 1.3.0 copié tel quel de `lib` (commit 4004900) ; option `evite: ['.topbar .iconbtn']` : la pastille ne recouvre plus aide / profil / notifications

## 2026.12.20.2 — thème saisonnier 1.1.0 (mode travail intermédiaire)
- `themedynamique.js` / `.css` 1.1.0 copiés tels quels de `lib` (commit 364ffd8) : en mode travail, guirlande, vœux d'une ligne, neige et étoiles très légères

## 2026.12.20.1 — thème saisonnier (brique lib `themedynamique` 1.0.0) et sauvegardes 3.0.3
- `themedynamique.js` / `.css` copiés tels quels de `lib` : guirlande, vœux (fr / en / ar), neige légère et étoiles selon la fête (toutes les fêtes). Mode `accueil` sur la connexion et les pages publiques, mode `travail` (très discret, sans neige ni étoiles) dès que l'écran connecté est affiché ; langue suivie par `<html lang>` (`maj`) ; couleurs de l'application (`--p`, `--p2`, `--a`). Interrupteur facultatif `themedynamique.json` à la racine du site (non livré, jamais écrasé par le déploiement). Aperçu : `?decor=ramadan`.
- Sauvegardes : adaptateur de la brique 3.0.3 (points d'appui `CLE_URL = 'app_url'`, `nomAffiche` via `inClient`) et phrases de la brique.

## 2026.12.19.2 — sauvegardes : adoption de la brique `lib/sauvegardes` 3.0.2 (comme les autres multisites)
- **Cœur `Sauvegardes.php` copié tel quel** de `lib` + adaptateur `AdaptateurSiraj.php` (adapté : `inClient`, `app_url`) et moteur `Backup.php` de la brique. Fichiers `.sbk` chiffrés AES-256-GCM (`SBK1`) rangés dans `data/sauvegardes/<ESPACE>/<id>.sbk` + `.json`, clé `SIRAJ_BACKUP_KEY` / `backup_key` sinon `data/sauvegardes/.cle`, manifeste (application, espace, portée, version, schéma, date, SHA-256), journal `journal.log`.
- **Espaces** : `ADMIN` (portée `editeur` : réglages communs, jamais l'annuaire des clients) + chaque école (portée `espace`) ; la démonstration est exclue. « tous » = un fichier par espace. Rotation par espace : 7 quotidiennes + dernière de chaque mois sur 366 jours, 10 manuelles, `avant_restauration` 30 jours.
- **Console** : routes signées et codes d'erreur de la brique (400 / 404 / 409 / 422), lien `/telechargement/<jeton 32 hex>` (`expire_le`), `prochaine` = minuit d'Alger. **Aucune tâche planifiée locale** (retrait du repli de 36 h et de l'appel dans `cron.php`).
- **Direction** : écran de la brique (liste, « Sauvegarder maintenant », télécharger, restaurer en retapant le nom, supprimer) ; **plus d'import libre ni d'« Tout effacer »** ; l'éditeur n'a plus le réglage de durée de conservation.
- Les anciens fichiers `siraj-*.zip` restent sur le disque (hors liste, chiffrés avec l'ancienne clé `data/.cle-sauvegardes`).

## 2026.12.19.1 — pastille « Installer » (brique lib `boutoninstaller` 1.2.0)
- `pwa-install.js` remplacé par `boutoninstaller.js` copié tel quel de `lib` : pastille arrondie avec l'icône de Siraj (`icon-192.png`), un clic = installation directe (Chrome / Edge / Android) ou infobulle de consigne (iPhone, autres navigateurs), masquée une fois installée, fr / ar / en suivant `d3-lang`. `manifest.json` et `sw.js` inchangés.

## 2026.12.12.1 — alignement sur la brique `sauvegardes` 3.0.0 (lib)
- **Un fichier par école** : l'ordre « tous » de la console (et le repli local, si aucune nuit depuis 36 h) crée une sauvegarde `auto` PAR école (portée `espace`), jamais la démonstration ; réponse `{sauvegardes:[…], echecs:[…]}` (et `sauvegarde` pour une seule école). Les anciennes nuits « toutes écoles » restent lisibles (direction) mais ne se restaurent plus par la console (409 `espace`).
- **Rotation par école** : 7 quotidiennes + la dernière de chaque mois sur 366 jours ; `avant_restauration` 30 jours ; manuelles et importées selon la durée réglée. `derniere_ok` = la plus ancienne dernière nuit parmi les écoles (null si une école n'en a aucune) ; `prochaine` = minuit d'Alger.
- **Codes d'erreur** : 400 corps / confirmation, 404 `introuvable` / `espace`, 409 `espace` / `alteree`, 422 `schema`. Confirmation : nom ou code de l'école, accents et casse ignorés.
- **Lien de téléchargement** : `/jawla-admin/v1/telechargement/<jeton 32 hex>` (usage unique, 5 minutes), champ `expire_le` (et `expire`).
- **Direction** : ses nuits portent désormais une taille et peuvent être téléchargées / restaurées comme ses autres fichiers ; elles ne se suppriment pas (rotation).

## 2026.12.11.1 — sauvegardes de la console JawlaDev et bandeau « Installer »
- **Règle commune des applications multisites (JawlaDev)** : routes signées sous `/jawla-admin/v1/` — `GET /sauvegardes` (liste : id, espace, type auto | manuelle | avant_restauration, portée espace | application, date, taille, sha256, version_app, statut, garde ; plus `derniere_ok`, `prochaine`, `rotation`), `POST /sauvegarde {espace | "tous"}` (idempotente, `X-JD-Idem`), `GET /sauvegardes/<id>/fichier` (lien à usage unique, 5 minutes, servi par `GET /fichier/<jeton>`), `POST /restauration {id, espace, confirme}`.
- **Programmation par la console** (minuit, heure d'Alger) ; la tâche planifiée locale ne garde qu'un repli (aucune nuit depuis 36 h) et applique la rotation.
- **Rotation** : 7 quotidiennes + la dernière de chaque mois (12 mois) ; manuelles et importées selon la durée réglée (30 jours par défaut) ; copies « avant restauration / effacement » au moins 30 jours.
- **Fichiers chiffrés au repos** (AES-256-GCM, clé `SIRAJ_BACKUP_KEY` / `backup_key`, sinon `data/.cle-sauvegardes`), manifeste avec SHA-256 du contenu et version de schéma ; empreinte vérifiée à chaque téléchargement et restauration ; fichier altéré, schéma plus récent ou autre application refusés.
- **Restauration** : un seul espace, nom de l'espace retapé, copie « avant restauration » faite d'abord ; fichier d'une autre école refusé ; une nuit (toutes écoles) n'est restaurée que pour l'espace visé (extraction) : l'annuaire n'est jamais touché.
- **Direction** : bouton « Sauvegarder maintenant » (5 manuelles au plus) ; la restauration demande de retaper le nom de l'école.
- **Bandeau « Installer »** : toujours visible tant que l'application n'est pas installée (plus de report de 7 jours), repli « Menu du navigateur → Installer l'application » quand le navigateur ne propose rien, consigne Safari sur iPhone, trois langues ; disparaît une fois installée (`display-mode: standalone`).

## 2026.12.08.1 — notes de version publiques
- `nouveautes.json` (à la racine du site, comme `version.json`) : notes de version en français, anglais et arabe, lues par la vitrine. Généré par `node appscript/dev/gen-nouveautes.js` depuis `nouveautes.src.json` ; un test vérifie qu'il est à jour.

## 2026.12.06.5 — « évaluation » à la place de « essai »
- Dans la démonstration (barre du haut, écran de connexion) et sur la page publique : « Demander une évaluation gratuite ».

## 2026.12.06.4 — une seule sauvegarde, la vôtre ; la direction restaure et efface
- **Une sauvegarde par nuit pour toutes les écoles**, réglée par l'éditeur (30 jours par défaut). Plus de sauvegarde par école ni de création par la direction.
- **Direction** (Réglages → Sauvegardes) : voit les nuits en lecture seule ; **télécharge** (uniquement les données de son école), **importe** un fichier déjà téléchargé, **restaure** (taper RESTAURER) ou **efface toutes les données de l'école** (taper EFFACER ; le compte de la direction, les réglages et le catalogue sont gardés).
- **Copie de sécurité automatique** avant chaque restauration ou effacement, téléchargeable et restaurable, effacée avec la même durée.
- Licence expirée (grâce) : lecture et téléchargement seulement.

## 2026.12.06.3 — sauvegardes d'école : espace limité
- Les sauvegardes d'une école (automatiques, manuelles de la direction, « avant restauration ») sont effacées d'elles-mêmes après la durée réglée (30 jours par défaut, réglable par l'éditeur) ; les 3 plus récentes restent toujours.

## 2026.12.06.2 — sauvegardes par école, recherche, rapports
- **Sauvegardes à leur nom** : chaque école a désormais ses propres sauvegardes, nommées d'après l'école (fichier `siraj-<école>-…`, nom lisible dans la console). Chaque nuit : une sauvegarde de l'ensemble et une par école. L'éditeur peut aussi sauvegarder ou restaurer UNE seule école sans toucher aux autres.
- **Conservation réglable** : 30 jours par défaut, modifiable par l'éditeur (3 à 365 jours) ; les sauvegardes sont effacées au fur et à mesure, les 3 plus récentes restent toujours.
- **Direction** : nouvel onglet « Sauvegardes » dans les Réglages : dernière sauvegarde, « Sauvegarder maintenant », téléchargement. La restauration reste faite par l'éditeur.
- **Recherche instantanée** : la loupe (ou la touche « / ») trouve un élève, un parent, un groupe ou un écran.
- **Centre de rapports** : tous les exports (Excel / CSV) au même endroit, selon vos droits, avec choix du mois.
- **Montants et dates** : un montant négatif, nul, absurde ou une date impossible est refusé avec un message clair au lieu d'être corrigé en silence.
- **Anti double-clic** : un même enregistrement n'est jamais envoyé deux fois.
- **Droits des pages** : le menu et l'accès à chaque écran viennent d'une seule liste.
- **Démonstration** : la page d'essai propose de voir ce que voit la secrétaire, un professeur ou un parent.

## 2026.12.06.1 — sauvegardes, sécurité et journal d'activité
- **Sauvegardes** (console éditeur, nouvel onglet) : sauvegarde de toutes les écoles et de leurs fichiers en un clic, téléchargement, import, restauration (taper RESTAURER ; une sauvegarde « avant restauration » est faite d'abord). Une sauvegarde automatique par jour (les 14 dernières gardées) par la tâche planifiée.
- **Période de grâce** : après la fin de licence, l'école reste ouverte 7 jours en lecture seule (un bandeau l'explique) avant la suspension.
- **Connexion** : plus de blocage de 15 minutes. Les échecs ralentissent (2, 4, 8… jusqu'à 5 minutes) sans jamais verrouiller un compte : personne ne peut plus empêcher le directeur de se connecter.
- **Mot de passe changé** : les autres appareils connectés sont déconnectés (celui qui change le mot de passe reste ouvert).
- **Journal d'activité** (Réglages → Outils, direction) : qui a fait quoi et quand, sans jamais garder le contenu saisi.
- **E-mails** (Réglages éditeur) : « Vérifier » explique pourquoi un message ne part pas (sans afficher de mot de passe) et envoie un e-mail d'essai.
- Fiabilité : une requête mal formée est refusée proprement ; contrôle d'affichage sur téléphone (390 px) de tous les écrans de tous les profils.

## 2026.12.05.2 — console JawlaDev : actions
- La console JawlaDev peut maintenant créer une école d'essai (le directeur reçoit un e-mail avec un lien pour choisir son mot de passe) et agir sur la licence d'une école : prolonger, fixer la fin, suspendre, réactiver, passer en licence payante. Rien n'est jamais supprimé, une action ne touche qu'une école, chaque action est journalisée, et un même ordre reçu deux fois n'est exécuté qu'une fois.
- Un lien d'invitation (`?c=CODE&reset=…&k=…`) ouvre directement le choix du mot de passe.

## 2026.12.05.1 — console JawlaDev
- Nouvelle adresse de lecture, protégée par une clé secrète, qui permet à la console JawlaDev de voir la liste des écoles et l'état de leur licence ; rien n'est modifié par elle.

## Déploiement automatique
- Nouveau workflow GitHub `deploy.yml` : tests puis envoi dans Apps Script et nouvelle version du déploiement existant, à chaque mise à jour de `appscript/` (secrets `CLASPRC_JSON`, `SIRAJ_SCRIPT_ID`, `SIRAJ_DEPLOYMENT_ID`, voir `appscript/README.md`). `deploy.ps1` reste disponible.

## 2026.10.11.1 — retrouver une adresse e-mail partout
- Nouvelles fonctions à lancer depuis l'éditeur Apps Script : `chercherEmail('adresse')` (liste tous les endroits où l'adresse est gardée : propriétés du script, compte principal, annuaire des écoles, utilisateurs et réglages de chaque école) et `remplacerEmail('ancienne', 'nouvelle')`. Utile quand des e-mails partent encore vers une ancienne adresse.

## 2026.10.08.1 — écran noir à l'ouverture
- Plus aucune séquence « <? » dans les fichiers HTML (le générateur .xlsx en contenait une, que le moteur d'Apps Script peut prendre pour un scriptlet) ; un test le vérifie.
- Le message de secours s'affiche après 8 secondes au lieu de 12.

## 2026.10.07.17 — filet de sécurité contre l'écran noir
- Si l'application ne s'affiche pas (erreur de script ou chargement bloqué), un message lisible avec le détail de l'erreur et un bouton « Recharger » remplace l'écran noir après 12 secondes.

## 2026.10.07.16 — marges d'impression garanties
- Les marges du document sont désormais dessinées par le document lui-même (cadre à haut et bas répétés sur chaque page, 12 mm sur les côtés) : elles tiennent même si la boîte d'impression du navigateur est réglée sur « Marges : Aucune » ou sur un autre format de papier ; plus d'en-têtes / pieds de page du navigateur.

## 2026.10.07.15 — contrôle de l'argent
- Accueil du directeur : « Santé financière » (jour et mois, résultat, taux d'encaissement, alertes) avec graphiques : encaissements par jour, encaissé / sorties sur 6 mois, répartition par mode, taux d'encaissement par groupe.
- Comptabilité → Journal de caisse (qui a encaissé, qui a dépensé, solde, espèces à retrouver, clôtures) et État de la période ; impression / PDF et Excel ; bilan de caisse envoyé chaque soir à 19 h à la direction.
- Secrétaire : « Ma caisse du jour » (ses seuls encaissements), clôture de caisse avec écart signalé à la direction.
- Annulation de paiement réservée à la direction ; la secrétaire fait une demande de dérogation motivée (accordée ou refusée par la direction, traçable).

## 2026.10.07.14 — impression maîtrisée
- Les documents s'ouvrent dans un onglet dédié (aperçu blanc, barre « Imprimer / PDF » / « Fermer », marges de 12 mm fixées par la page elle-même) au lieu d'imprimer depuis l'application ; reçu et fiche de paie sur A4 (moitié haute, trait de coupe), plus de dépendance à une imprimante A5.

## 2026.10.07.13 — pied de page pour tous, copyright JawlaDev
- ✓ / ⚠ / ? affichés pour tout le monde (corrige : le symbole était ignoré quand la version n'était pas un lien, et la comparaison ne lisait que 3 nombres sur 4). basdepage mis à jour dans la bibliothèque `rayanem-dev/lib` (3.32.2).
- Copyright « © 2026 JawlaDev » avec lien vers le portfolio (application, accueil, conditions, confidentialité, kit).
- Règle « kitcom » enregistrée dans la bibliothèque.

## 2026.10.07.10 — état de la version et guide de la passerelle SMS
- Pied de page : le ✓ (à jour) / ⚠ (à déployer) s'affiche aussi pour l'éditeur connecté dans une école ou en mode gérant ; « ? » si version.json est illisible (basdepage mis à jour, correctif à reporter dans la bibliothèque : `brand/basdepage-comparer.patch`).
- Guide détaillé d'installation du téléphone passerelle SMS : `kit/guide-passerelle-sms.md`.

## 2026.10.07.9 — impressions propres et exports Excel
- Impression / PDF réécrits : document dédié (iframe), A5 pour le reçu, A4 pour les listes, texte arabe de droite à gauche, fond blanc ; reçu, relevé d'élève, échéances, historique des paiements, feuille de présence, emploi du temps, comptabilité du mois, fiche de paie du professeur.
- Exports Excel (.xlsx) réels (en-têtes traduits, RTL en arabe) : élèves, paiements, échéances, présences, comptabilité, dépenses, paie, séances, élèves d'un groupe, notes ; CSV conservé dans Réglages → Outils.

## 2026.10.07.8 — SMS automatiques par téléphone passerelle
- Réglages → Notifications → SMS automatiques (désactivés par défaut) : adresse / identifiant / mot de passe de la passerelle (secret jamais renvoyé à l'interface), types de messages choisis par le directeur, plafond par tranche de 6 h, SMS de test.
- Chaque personne choisit ses canaux (e-mail, SMS) dans son profil ; la cloche reste toujours active.
- Invitation d'un nouveau compte envoyée par SMS si le directeur l'a cochée.

## 2026.10.07.5 — kit commercial
- Aide intégrée : bouton « ? » en haut à droite, guides pas à pas avec captures par rôle (fr / ar / en).
- Kit commercial (`kit/`) : démonstration simulée avec captures, manuels PDF (fr / ar / en), présentation PowerPoint (fr / ar), e-mails HTML prêts à envoyer (fr / ar / en), flyer A5 recto-verso avec QR code.
- Tableaux défilants sur mobile (Mes revenus).

## 2026.10.06.1 — première bêta
- Console éditeur (écoles, licences mensuelle / annuelle / unique, essais, mode gérant, activité).
- Écoles : groupes et séances automatiques, élèves et comptes famille, appel, sessions et prorata, paiements et reçus, relances, comptabilité, paie des profs (heure / forfait par élève / fixe / %), annonces ciblées, messages, suivi pédagogique, fichiers, calendrier unique + abonnement iCal.
- Profs jumelés (plusieurs écoles, revenus cumulés).
- Interface FR / AR / EN, 8 thèmes, logo personnalisable, PWA installable.
