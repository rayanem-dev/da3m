"""Génère les logos Siraj à partir de siraj-paths.json (tracé du logo fourni) : icônes, mot-symbole, et appscript/Brand.html.
Usage : python3 -I gen_logo.py   puis   node render_icons.js (PNG des icônes)"""
import json, os
D = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.join(D, '..')
P = json.load(open(os.path.join(D, 'siraj-paths.json'))); M, W = P['mark'], P['word']
GOLD = '<linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFE9A8"/><stop offset=".5" stop-color="#E8B84A"/><stop offset="1" stop-color="#B9852A"/></linearGradient>'
def flame(cx, cy, h, fill='url(#g)'):
    s = h / M['h']; w = M['w'] * s
    return f'<path transform="translate({cx - w / 2:.1f} {cy - h / 2:.1f}) scale({s:.5f})" d="{M["d"]}" fill="{fill}" fill-rule="evenodd"/>'
def mark(size=512, rx=112, h=0.66):
    s = size
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {s} {s}" width="{s}" height="{s}">
<defs>{GOLD}<radialGradient id="bg" cx=".5" cy=".25" r=".95"><stop offset="0" stop-color="#1B2F66"/><stop offset=".6" stop-color="#0E1B40"/><stop offset="1" stop-color="#070E26"/></radialGradient></defs>
<rect width="{s}" height="{s}" rx="{rx}" fill="url(#bg)"/>{flame(s / 2, s * 0.5, s * h)}</svg>'''
def bare(fill='url(#g)', light=False):  # flamme seule, fond transparent
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {M["w"]} {M["h"]}"><defs>{GOLD}</defs><path d="{M["d"]}" fill="{fill}" fill-rule="evenodd"/></svg>'
def word(fill='url(#g)'):
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W["w"]} {W["h"]}"><defs>{GOLD}</defs><path d="{W["d"]}" fill="{fill}" fill-rule="evenodd"/></svg>'
def w(path, s): open(os.path.join(ROOT, path), 'w').write(s)
w('brand/mark.svg', mark()); w('brand/mark-maskable.svg', mark(512, 0, 0.52))
w('brand/flame.svg', bare()); w('brand/wordmark.svg', word()); w('brand/flame-light.svg', bare('#B9852A')); w('brand/wordmark-light.svg', word('#B9852A'))
w('siraj-mark.svg', bare()); w('siraj-word.svg', word())   # publiés avec la page d'accueil
w('appscript/Brand.html', '<script>window.BRAND = ' + json.dumps({'mark': mark(256, 56), 'flame': bare(), 'word': word()}).replace('</', '<\\/') + ';</script>\n')
print('logos générés')
