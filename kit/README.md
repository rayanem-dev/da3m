# Kit commercial Siraj

| Étape | Livrable | Commande |
|---|---|---|
| 0 | Démonstration simulée + captures (`kit/captures/<langue>/`, non versionnées) | `cd appscript && node dev/kit-shots.js fr` (puis `ar`, `en`) |
| 1 | Aide dans l'application (bouton « ? ») | `node dev/gen-aide.js` puis `python3 -I kit/gen-aide-images.py` |
| 2 | Manuels PDF `Siraj-manuel-fr/ar/en.pdf` | `node kit/gen-manuel.js` |
| 3 | `Siraj-presentation-fr.pptx` et `-ar.pptx` | `python3 -I kit/gen-presentation.py` |
| 4 | E-mails HTML prêts à envoyer : `emails/index.html` (+ `mail-prospect.md` en texte) | `python3 -I kit/gen-emails.py` |
| 5 | Flyer A5 recto fr / verso ar : `Siraj-flyer.pdf` | `node kit/gen-flyer.js` |

Source unique des textes d'aide et du manuel : `aide.json` (triplets `[français, arabe, anglais]`). Les images des e-mails (`mail/`) et de l'aide (`aide/`) sont publiées avec la page d'accueil par le workflow `deploy-php.yml` (dossier `aide/`).
| 5b | Dépliant A4 à deux plis (6 volets) : `Siraj-depliant-fr.pdf`, `-ar.pdf` — recto-verso, retournement bord court | `node kit/gen-depliant.js` |
