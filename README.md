# سراج — دعم

**Gestion d'école de soutien**, 100 % Google (Google Sheets = base de données, Apps Script = serveur, site statique installable = PWA), sans hébergement à payer. Même socle que *Sijil* et *Coursup*.

* **Vous (éditeur)** : un compte suprême vend le logiciel à des **écoles** : création en un clic (ou depuis une demande d'essai), plan mensuel / annuel / paiement unique, essai 30 jours, suspension, renouvellement, tableau de bord global, activité, et **mode gérant** (voir l'espace d'une école comme son directeur).
* **École (directeur, secrétaires à droits à la carte)** : groupes (normal / semi-VIP) avec créneaux hebdomadaires → séances générées, élèves et comptes famille (invitation par e-mail + WhatsApp/SMS), appel, **paiements par sessions** (prorata automatique, reçus numérotés, relances), comptabilité, paie des profs, annonces ciblées, messages, thèmes de couleurs, logo, vacances.
* **Professeurs** : leurs groupes, appel, dépôt de fichiers, notes et évaluations mensuelles, messages aux parents, demandes de changement d'horaire, **revenus cumulés** s'ils enseignent dans plusieurs écoles (compte jumelé).
* **Parents / élèves** : calendrier, présences, notes et suivi, fichiers, paiements et reçus, annonces, messages à l'administration, notifications.
* **Un seul calendrier par école**, aussi disponible en abonnement (Google Agenda / Android / iPhone) avec alarme 1 h avant.
* **FR · العربية · EN**, mode clair / sombre.

## Structure

| Dossier | Contenu |
|---|---|
| `index.html`, `manifest.json`, `sw.js`, `icon-*.png` | page d'accueil installable (PWA) : code école, demande d'essai, installation sur l'écran d'accueil |
| `appscript/` | application Apps Script (`*.gs` serveur, `*.html` interface) — voir [`appscript/README.md`](appscript/README.md) |
| `brand/` | logo « دعم / سراج » (calligraphie Amiri + Fraunces), générateur d'icônes |

## Essayer en local (sans Google)

```bash
cd appscript
node dev/server.js 5057        # simulateur Google + vraie interface
# http://localhost:5057/?c=AMAL  →  directeur@amal.dz / admin1234
# code ADMIN → owner@Siraj.dz / owner1234 ; profs : karim@amal.dz / demo1234 ; parents : amina@famille.dz / demo1234
node --test dev/*.test.js      # tests
```

## Mise en ligne

1. **Apps Script** : voir [`appscript/README.md`](appscript/README.md) (10 minutes).
2. **Page d'accueil** (dépôt privé : GitHub Pages gratuit exige un dépôt public) : créez un dépôt public `da3m-site` contenant seulement `index.html`, `manifest.json`, `sw.js`, `exec.json`, `confidentialite.html`, `conditions.html` et les icônes (`icon-*.png`, `apple-touch-icon.png`, `favicon-32.png`), puis *Settings → Pages* → « Deploy from a branch » `main`, dossier `/ (root)`. Renseignez l'adresse `/exec` dans `exec.json` (`{ "url": "https://script.google.com/macros/s/…/exec" }`) ; `CFG.APP_SHELL_URL` (`appscript/Config.gs`) doit être l'adresse Pages (`https://<compte>.github.io/da3m-site/`).
3. Créez votre première école depuis la console (code `ADMIN`), partagez le lien d'invitation `…/da3m-site/?c=CODE&go`.

© 2026 [JawlaDev](https://rayanem-dev.github.io/JawlaDev/) — Tous droits réservés.
