# Vidéo « reel » de Siraj (arabe, 1080×1920, ≈ 51 s)

Livrables : `siraj-reel-ar.mp4` (avec musique), `siraj-reel-ar-sans-musique.mp4`, `musique-seule.wav`, `voix-off-ar.txt` (texte du commentaire, minuté) et `voix-off-ar.srt` (sous-titres).

Le commentaire est écrit **à l'écran** (légendes animées, comme dans la vidéo modèle). La musique et les effets sont **synthétisés par script** : pour un rendu de pub plus riche, remplacez la piste par un morceau libre de droits et enregistrez la voix off avec `voix-off-ar.txt`.

## Régénérer
```
node kit/video/record.js        # enregistre l'application de démonstration, scène par scène (kit/video/scenes.js)
python3 -I kit/video/assets.py  # fond, cadres (fenêtre, téléphone)
node kit/video/captions.js      # légendes arabes (kit/video/captions.json)
node kit/video/introoutro.js    # introduction et conclusion animées
python3 -I kit/video/build.py   # montage ffmpeg + musique -> kit/video/out/siraj-reel-ar.mp4
```
Prérequis : Playwright (Chromium), ffmpeg, Python (numpy, Pillow). Police : Cairo (licence OFL, dossier `fonts/`). Les fichiers intermédiaires (`out/`) ne sont pas versionnés.
