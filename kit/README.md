# Kit commercial Siraj

| Étape | Livrable | Commande |
|---|---|---|
| 0 | Démonstration simulée + captures (`kit/captures/<langue>/`, non versionnées) | `cd appscript && node dev/kit-shots.js fr` (puis `ar`, `en`) |
| 1 | Aide dans l'application (bouton « ? ») | `node dev/gen-aide.js`, images : voir ci-dessous |
| 2 | Manuels PDF `Siraj-manuel-fr/ar/en.pdf` | `node kit/gen-manuel.js` |
| 3 | `Siraj-presentation.pptx` | `python3 -I kit/gen-presentation.py` |
| 4 | `mail-prospect.md` (fr / ar / en, relance, message court) | — |

Source unique des textes d'aide et du manuel : `aide.json` (triplets `[français, arabe, anglais]`).
Images de l'aide : après `kit-shots.js`, `aide/<langue>/<capture>.webp` (largeur 900 px, 560 px pour le mobile) est généré par `python3 -I kit/gen-aide-images.py` ; `publier-site.ps1` copie le dossier `aide/` avec la page d'accueil.
