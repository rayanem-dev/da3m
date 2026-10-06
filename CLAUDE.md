# da3m — habitudes du projet

- **Langue :** répondre et écrire les commits en français. Interface en trois langues : français (source), arabe (de droite à gauche), anglais.
- **Livraison :** pousser sur la branche de travail ; ne créer une pull request que si le propriétaire le demande.
- **Vérification avant livraison :** `cd appscript && node --test dev/*.test.js` (serveur, droits, facturation, notifications, traductions, structure). Pour voir l'interface : `node dev/server.js 5057` puis `http://localhost:5057/?c=AMAL` (comptes dans l'en-tête de `dev/server.js`) ; parcours automatique : `node dev/ui-e2e.js`.
- **Version :** à chaque livraison, incrémenter `CFG.VERSION` (`appscript/Config.gs`, format `AAAA.MM.JJ.n`).
- **Traductions :** toute phrase passée à `t('…')` (ou marquée `_('…')`) doit exister dans `appscript/dev/i18n/*.json` (`[français, arabe, anglais]`), puis `node dev/gen-i18n.js` régénère `I18n.html`. Les messages d'erreur serveur (`httpErr_('…')`) aussi. Un test échoue sinon.
- **Nouveau fichier dans `appscript/` :** l'ajouter à `files.json` (un test le vérifie) et, pour un `.gs`, à `ORDER` dans `dev/load.js`.
- **Semaine :** elle commence le **dimanche**.
- **Vocabulaire :** une **session** = un paquet de N séances payé d'un coup (jamais « cycle » dans l'interface) ; une **séance** = un cours ; « mois » seulement pour la facturation mensuelle et les statistiques. Côté école, les paiements sont des **encaissements** (« encaissé », « à encaisser ») ; côté parent : « payé », « reste à payer ».
- **Tarif libre :** groupe ou inscription « à tarif libre » (gestes ponctuels, cas spécial) : jamais d'échéance ni d'impayé ; « Pas cette fois » = paiement de 0 DA en mode « Aucun geste ».
- **Sécurité :** jamais de `innerHTML` avec des données (tout passe par `h()` / `textContent`) ; chaque action serveur déclare ses rôles dans `HANDLERS` et contrôle les droits (`Users.has`) et le périmètre (élèves / groupes visibles) ; tout texte saisi est neutralisé avant écriture dans une feuille (`Format.cell`, via `Store`). Après une écriture directe dans un classeur, appeler `Store.reset()`.
- **Isolation :** un classeur par école ; l'annuaire (`Clients`) et le compte suprême vivent dans le classeur principal ; la session fixe l'école (`Tenants.use`) et la licence est vérifiée à chaque appel.
- **Pied de page, langue, thème clair / sombre :** bibliothèque `basdepage` de `rayanem-dev/lib` (copiée telle quelle dans `appscript/BasDePage.html` et inlinée dans `index.html`) ; ne pas la recoder ni changer son design. Clés de stockage `d3-lang` / `d3-theme`. Les couleurs de l'école sont portées par `data-skin` (le `data-theme` est réservé à basdepage : `light` / `dark`).
- **`version.json`** (racine, publié avec la page d'accueil) doit toujours égaler `CFG.VERSION` (un test le vérifie) : l'éditeur voit ✓ / ⚠ dans le pied de page.
- **Publication :** `appscript\deploy.ps1` (Apps Script) puis `publier-site.ps1` (page d'accueil dans le dépôt public `da3m-site`, régénère `version.json`).
