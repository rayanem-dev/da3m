"""Convertit les captures utilisées par kit/aide.json en aide/<langue>/*.webp (publiées avec la page d'accueil). Usage : python3 -I kit/gen-aide-images.py"""
import json, os
from PIL import Image
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
d = json.load(open(os.path.join(ROOT, 'kit', 'aide.json'), encoding='utf-8'))
used = {i for r in d['roles'].values() for t in r for i in t['img']}
for l in ('fr', 'ar', 'en'):
    os.makedirs(os.path.join(ROOT, 'aide', l), exist_ok=True)
    for n in used:
        im = Image.open(os.path.join(ROOT, 'kit', 'captures', l, n + '.png')).convert('RGB'); w = 900 if im.width > 800 else 560
        im.resize((w, int(im.height * w / im.width)), Image.LANCZOS).save(os.path.join(ROOT, 'aide', l, n + '.webp'), quality=78, method=6)
print(len(used), 'captures x 3 langues')
