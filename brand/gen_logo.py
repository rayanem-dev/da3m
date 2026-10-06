"""Génère les logos da3m (chemins SVG) : calligraphie arabe « دعم » (Amiri) + « da3m » (Fraunces italique).
Usage : python3 gen_logo.py <dossier des polices>   (les polices Amiri.ttf et Fraunces.ttf sont libres, Google Fonts)"""
import sys, json, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from textpath import text_path
F = sys.argv[1] if len(sys.argv) > 1 else '.'
ar, ab, aw = text_path(os.path.join(F, 'Amiri.ttf'), 'دعم', 'rtl', 'Arab', 'ar', 200)
la, lb, lw = text_path(os.path.join(F, 'Fraunces.ttf'), 'da3m', 'ltr', 'Latn', 'fr', 200)
def box(b): return dict(x=b[0], y=b[1], w=b[2]-b[0], h=b[3]-b[1])
out = {'ar': {'d': ar, **box(ab)}, 'la': {'d': la, **box(lb)}}
json.dump(out, open('paths.json', 'w'))
A, L = out['ar'], out['la']

def star(cx, cy, r, fill):  # étoile à 8 branches (rub el hizb) : deux carrés superposés
    return f'<g transform="translate({cx} {cy})" fill="{fill}"><rect x="{-r}" y="{-r}" width="{2*r}" height="{2*r}"/><rect x="{-r}" y="{-r}" width="{2*r}" height="{2*r}" transform="rotate(45)"/></g>'
GOLD = '<linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFE9A8"/><stop offset=".55" stop-color="#E8B84A"/><stop offset="1" stop-color="#B9852A"/></linearGradient>'
def mark(size=512, pad=0.0, rx=112):
    s = size
    sc = (s * (0.62 - pad)) / A['w']
    tx = (s - A['w'] * sc) / 2 - A['x'] * sc
    ty = s * 0.62 - (A['y'] + A['h']) * sc * 0 - (A['y'] * sc) - A['h'] * sc / 2 + 0  # centre vertical approx
    ty = s * 0.585 - (A['y'] + A['h'] / 2) * sc
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {s} {s}" width="{s}" height="{s}">
<defs>{GOLD}<radialGradient id="bg" cx=".5" cy=".25" r=".95"><stop offset="0" stop-color="#1B2F66"/><stop offset=".6" stop-color="#0E1B40"/><stop offset="1" stop-color="#070E26"/></radialGradient></defs>
<rect width="{s}" height="{s}" rx="{rx}" fill="url(#bg)"/>
{star(s/2, s*0.2, s*0.034, 'url(#g)')}
<path transform="translate({tx:.2f} {ty:.2f}) scale({sc:.4f})" d="{A['d']}" fill="url(#g)"/>
<rect x="{s*0.36}" y="{s*0.83}" width="{s*0.28}" height="{s*0.012}" rx="{s*0.006}" fill="url(#g)" opacity=".7"/>
</svg>'''
open('mark.svg', 'w').write(mark())
open('mark-maskable.svg', 'w').write(mark(512, 0.10, 0))
def wordmark(light):
    h = 120; sa = 110 / A['h']; sl = 92 / L['h']
    wa = A['w'] * sa; wl = L['w'] * sl; gap = 36; W = wa + gap + wl + 4; 
    c1 = '#C9962F' if light else 'url(#g)'; c2 = '#0E1B40' if light else '#FFFFFF'
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W:.0f} {h}" height="{h}">
<defs>{GOLD}</defs>
<path transform="translate({-A['x']*sa:.2f} {h/2 - (A['y']+A['h']/2)*sa:.2f}) scale({sa:.4f})" d="{A['d']}" fill="{c1}"/>
<path transform="translate({wa+gap-L['x']*sl:.2f} {h/2 - (L['y']+L['h']/2)*sl + 4:.2f}) scale({sl:.4f})" d="{L['d']}" fill="{c2}"/>
</svg>'''
open('logo-dark.svg', 'w').write(wordmark(False)); open('logo-light.svg', 'w').write(wordmark(True))
print(A, L)
