"""Vidéo Siraj — étape 2 : fonds et cadres (PIL). Sortie : out/assets/*.png"""
import os, random
import numpy as np
from PIL import Image, ImageDraw, ImageFilter
HERE = os.path.dirname(os.path.abspath(__file__)); OUT = os.path.join(HERE, 'out', 'assets'); os.makedirs(OUT, exist_ok=True)
W, H = 1080, 1920
# fond : bleu nuit presque noir, halo doré derrière l'écran, halo bleu en haut, petits points lumineux (comme la vidéo modèle, aux couleurs de Siraj)
yy, xx = np.mgrid[0:H, 0:W].astype(np.float32)
base = np.zeros((H, W, 3), np.float32); base[:] = (7, 10, 24)
def glow(cx, cy, r, col, k):
    d = np.sqrt((xx - cx) ** 2 + (yy - cy) ** 2) / r; a = np.clip(1 - d, 0, 1) ** 2 * k
    return a[..., None] * np.array(col, np.float32)
img = base + glow(540, 1180, 900, (232, 184, 74), 0.30) + glow(540, 120, 800, (31, 52, 112), 0.85) + glow(980, 1850, 600, (31, 52, 112), 0.5)
im = Image.fromarray(np.clip(img, 0, 255).astype(np.uint8)); d = ImageDraw.Draw(im, 'RGBA'); random.seed(7)
for _ in range(90):
    x, y = random.randint(0, W), random.randint(0, H); r = random.choice([1, 1, 2, 2, 3]); d.ellipse((x - r, y - r, x + r, y + r), fill=(255, 235, 190, random.randint(35, 110)))
im.save(os.path.join(OUT, 'bg.png'))
def rr_mask(w, h, r):
    m = Image.new('L', (w, h), 0); ImageDraw.Draw(m).rounded_rectangle((0, 0, w - 1, h - 1), r, fill=255); return m
# fenêtre « bureau »
WW, WH = 960, 1132; rr_mask(WW, WH, 34).save(os.path.join(OUT, 'win_mask.png'))
pad = 120; sh = Image.new('RGBA', (WW + 2 * pad, WH + 2 * pad), (0, 0, 0, 0)); sd = ImageDraw.Draw(sh)
sd.rounded_rectangle((pad - 4, pad - 4, pad + WW + 4, pad + WH + 4), 40, fill=(232, 184, 74, 150)); sh = sh.filter(ImageFilter.GaussianBlur(34))
sd2 = ImageDraw.Draw(sh); sd2.rounded_rectangle((pad - 3, pad - 3, pad + WW + 3, pad + WH + 3), 37, outline=(244, 208, 120, 255), width=3)
sh.save(os.path.join(OUT, 'win_glow.png'))
# téléphone
PW_, PH_ = 531, 1150; bez = 14; fw, fh = PW_ + 2 * bez, PH_ + 2 * bez
fr = Image.new('RGBA', (fw + 240, fh + 240), (0, 0, 0, 0)); g = Image.new('RGBA', fr.size, (0, 0, 0, 0)); gd = ImageDraw.Draw(g); gd.rounded_rectangle((120, 120, 120 + fw, 120 + fh), 78, fill=(232, 184, 74, 140)); g = g.filter(ImageFilter.GaussianBlur(38))
gd2 = Image.new('L', fr.size, 0); gd2.paste(255, (120, 120), rr_mask(fw, fh, 78)); g.paste((0, 0, 0, 0), (0, 0), gd2); fr = Image.alpha_composite(fr, g)  # le halo reste à l'extérieur de l'appareil (sinon l'écran est teinté de jaune)
body = Image.new('RGBA', (fw, fh), (0, 0, 0, 0)); bd = ImageDraw.Draw(body); bd.rounded_rectangle((0, 0, fw - 1, fh - 1), 78, fill=(14, 16, 28, 255), outline=(244, 208, 120, 255), width=3)
hole = rr_mask(PW_, PH_, 64); body.paste((0, 0, 0, 0), (bez, bez), hole); bd.rounded_rectangle((fw // 2 - 70, bez + 14, fw // 2 + 70, bez + 40), 13, fill=(14, 16, 28, 255))
fr.alpha_composite(body, (120, 120)); fr.save(os.path.join(OUT, 'phone_frame.png')); rr_mask(PW_, PH_, 64).save(os.path.join(OUT, 'phone_mask.png'))
print('assets ok', fr.size)
