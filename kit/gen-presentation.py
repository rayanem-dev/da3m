"""Kit commercial : présentation PowerPoint du produit (kit/Siraj-presentation.pptx), captures issues de kit/captures/fr.
Usage : python3 -I kit/gen-presentation.py"""
import os
from pptx import Presentation
from pptx.util import Inches, Pt, Emu
from pptx.dml.color import RGBColor
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR

HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE); CAP = os.path.join(HERE, 'captures', 'fr')
NAVY, DEEP, GOLD, CREAM, INK, MUTED, WHITE = (RGBColor.from_string(x) for x in ('0E1B40', '1F3470', 'E8B84A', 'F5F1E6', '1B2233', '6B7385', 'FFFFFF'))
HEAD, BODY = 'Cambria', 'Calibri'
prs = Presentation(); prs.slide_width = Inches(13.333); prs.slide_height = Inches(7.5)
BLANK = prs.slide_layouts[6]
W, H = 13.333, 7.5


def bg(slide, color):
    f = slide.background.fill; f.solid(); f.fore_color.rgb = color


def text(slide, x, y, w, h, s, size=16, bold=False, color=INK, font=BODY, align=PP_ALIGN.LEFT, anchor=MSO_ANCHOR.TOP, italic=False):
    tb = slide.shapes.add_textbox(Inches(x), Inches(y), Inches(w), Inches(h)); tf = tb.text_frame; tf.word_wrap = True; tf.vertical_anchor = anchor
    tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0
    lines = s if isinstance(s, list) else [s]
    for i, line in enumerate(lines):
        p = tf.paragraphs[0] if i == 0 else tf.add_paragraph(); p.alignment = align
        r = p.add_run(); r.text = line; r.font.size = Pt(size); r.font.bold = bold; r.font.italic = italic; r.font.color.rgb = color; r.font.name = font
        if i: p.space_before = Pt(size * 0.45)
    return tb


def card(slide, x, y, w, h, fill=WHITE, shadow=True, radius=0.08):
    s = slide.shapes.add_shape(MSO_SHAPE.ROUNDED_RECTANGLE, Inches(x), Inches(y), Inches(w), Inches(h)); s.adjustments[0] = radius
    s.fill.solid(); s.fill.fore_color.rgb = fill; s.line.fill.background()
    if not shadow: s.shadow.inherit = False
    return s


def badge(slide, x, y, label, d=0.62, fill=GOLD, color=NAVY, size=20):
    o = slide.shapes.add_shape(MSO_SHAPE.OVAL, Inches(x), Inches(y), Inches(d), Inches(d)); o.fill.solid(); o.fill.fore_color.rgb = fill; o.line.fill.background(); o.shadow.inherit = False
    tf = o.text_frame; tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0; tf.vertical_anchor = MSO_ANCHOR.MIDDLE
    p = tf.paragraphs[0]; p.alignment = PP_ALIGN.CENTER; r = p.add_run(); r.text = label; r.font.size = Pt(size); r.font.bold = True; r.font.color.rgb = color; r.font.name = BODY


def pic(slide, name, x, y, w=None, h=None, frame=True):
    path = os.path.join(CAP, name + '.png'); kw = {}
    if w: kw['width'] = Inches(w)
    if h: kw['height'] = Inches(h)
    p = slide.shapes.add_picture(path, Inches(x), Inches(y), **kw)
    if frame: p.line.color.rgb = RGBColor.from_string('D9D3C0'); p.line.width = Pt(0.75)
    return p


def title(slide, s, dark=False):
    text(slide, 0.7, 0.45, 11.9, 0.9, s, size=36, bold=True, color=WHITE if dark else NAVY, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)


def footer(slide, n, dark=False):
    c = RGBColor.from_string('9FB4FF') if dark else MUTED
    text(slide, 0.7, 7.05, 6, 0.3, 'Siraj · سراج', size=11, color=c); text(slide, W - 1.7, 7.05, 1.0, 0.3, str(n), size=11, color=c, align=PP_ALIGN.RIGHT)


def notes(slide, s): slide.notes_slide.notes_text_frame.text = s


def bullets(slide, x, y, w, items, size=17, gap=0.62, num=False):
    yy = y - gap * (1.0 if items[0][1] else 0.7)
    for i, (head, desc) in enumerate(items):
        yy += gap * (1.0 if desc else 0.7)
        badge(slide, x, yy, str(i + 1) if num else '✓', d=0.42, size=14)
        text(slide, x + 0.62, yy - 0.02, w - 0.62, 0.6, head, size=size, bold=True, color=NAVY)
        if desc: text(slide, x + 0.62, yy + 0.3, w - 0.62, 0.5, desc, size=size - 3, color=MUTED)


n = 0
# 1 — couverture
s = prs.slides.add_slide(BLANK); n += 1; bg(s, NAVY)
s.shapes.add_picture(os.path.join(ROOT, 'icon-512.png'), Inches(0.9), Inches(1.5), height=Inches(2.4))
text(s, 4.0, 1.5, 8.6, 1.3, 'SIRAJ  سراج', size=60, bold=True, color=GOLD, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)
text(s, 4.0, 2.9, 8.4, 1.2, 'La gestion de votre école de soutien, simple et claire', size=28, color=WHITE, font=HEAD)
text(s, 4.0, 4.55, 8.4, 0.9, 'إدارة ذكية وبسيطة لمدارس الدعم : الدروس، الحصص، التلاميذ، المدفوعات، التقييم، والجداول الزمنية المشتركة', size=18, color=RGBColor.from_string('CADCFC'), align=PP_ALIGN.LEFT)
text(s, 0.9, 6.5, 11, 0.4, 'Cours · élèves · paiements · évaluations · calendrier partagé — en français, arabe et anglais', size=14, color=RGBColor.from_string('9FB4FF'))
notes(s, 'Présentation de Siraj aux directeurs d\'écoles de soutien. 12 minutes environ, démonstration en direct possible à la fin.')

# 2 — le constat
s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, 'Aujourd\'hui, la gestion se fait « à la main »')
for i, (h1, d) in enumerate([('Des cahiers et des feuilles Excel', 'Présences et inscriptions dispersées, difficiles à retrouver'), ('Des paiements suivis de mémoire', 'Oublis, impayés découverts trop tard, reçus faits à la main'), ('Des messages WhatsApp partout', 'Changements d\'horaire noyés dans les groupes, parents mal informés'), ('Peu de visibilité sur les comptes', 'Combien est encaissé ? Combien reste dû ? Que gagne chaque professeur ?')]):
    x = 0.7 + (i % 2) * 6.1; y = 1.75 + (i // 2) * 2.35
    card(s, x, y, 5.8, 2.0); badge(s, x + 0.35, y + 0.4, str(i + 1)); text(s, x + 1.2, y + 0.35, 4.3, 0.5, h1, size=20, bold=True, color=NAVY); text(s, x + 1.2, y + 0.95, 4.3, 0.9, d, size=16, color=MUTED)
text(s, 0.7, 6.55, 11.9, 0.4, 'Résultat : du temps perdu, des impayés, et des parents qui se sentent mal informés.', size=17, italic=True, color=DEEP)
footer(s, n)

# 3 — la solution
s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, 'Siraj : un seul espace pour toute l\'école')
for i, (h1, d) in enumerate([('Directeur', 'Pilote l\'école : élèves, groupes, comptes'), ('Secrétaire', 'Inscrit, encaisse, fait l\'appel — avec les droits que vous choisissez'), ('Professeur', 'Voit ses groupes, dépose ses cours, suit ses revenus'), ('Parent', 'Suit présences, paiements, résultats, depuis son téléphone')]):
    x = 0.7 + i * 3.05
    card(s, x, 1.8, 2.85, 3.5); badge(s, x + 1.12, 2.1, ['D', 'S', 'P', 'F'][i], d=0.62, fill=NAVY, color=GOLD)
    text(s, x + 0.2, 3.0, 2.45, 0.5, h1, size=20, bold=True, color=NAVY, align=PP_ALIGN.CENTER); text(s, x + 0.25, 3.6, 2.35, 1.6, d, size=15, color=MUTED, align=PP_ALIGN.CENTER)
text(s, 0.7, 5.75, 11.9, 0.9, 'Chacun se connecte avec son compte et ne voit que ce qui le concerne. Un seul calendrier partagé, des notifications automatiques, et vos données restent dans le classeur de votre école.', size=17, color=INK)
footer(s, n)

# 4 — pilotage
s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, 'Le directeur pilote tout depuis l\'accueil')
pic(s, '10-accueil', 0.7, 1.7, w=7.6)
bullets(s, 8.7, 1.85, 4.2, [('Chiffres clés en un coup d\'œil', 'élèves, groupes, encaissé, retards'), ('Alertes utiles', 'séances sans appel, impayés, comptes à activer'), ('Relance en un clic', 'rappel aux parents en retard')], size=17, gap=1.1)
footer(s, n)

# 5 — calendrier et appel
s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, 'Calendrier partagé et appel express')
pic(s, '11-calendrier-semaine', 0.7, 1.6, w=5.5); pic(s, '13-appel', 6.9, 1.6, w=5.5)
text(s, 0.7, 5.3, 5.9, 1.6, ['Une semaine qui commence le dimanche', 'Déplacement ou annulation : parents et professeurs prévenus aussitôt', 'Agenda exportable vers le téléphone, avec rappel 1 h avant'], size=15, color=INK)
text(s, 6.9, 5.3, 5.9, 1.6, ['Présent, absent, retard, justifié : « Tous présents » en un geste', 'Absence justifiée : crédit possible sur la session suivante', 'Rappels la veille et 1 heure avant chaque séance'], size=15, color=INK)
footer(s, n)

# 6 — paiements
s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, 'Des paiements maîtrisés, des reçus automatiques')
pic(s, '40-paiements', 0.7, 1.6, w=5.2); pic(s, '27-recu', 7.2, 1.6, w=5.2)
bullets(s, 0.7, 5.35, 6.3, [('Sessions de N séances, au prorata si l\'élève arrive en cours', None), ('Paiements partiels acceptés, crédits d\'absence', None), ('Relances automatiques avant et après l\'échéance', None)], size=16, gap=0.68)
text(s, 7.2, 5.35, 5.4, 1.5, 'Reçus numérotés R-AAAA-NNNN, imprimables ou en PDF, visibles aussi par le parent.', size=16, color=INK)
footer(s, n)

# 7 — compta
s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, 'Une comptabilité claire, mois par mois')
pic(s, '41-comptabilite', 0.7, 1.7, w=7.6)
bullets(s, 8.7, 1.85, 4.2, [('Encaissé, dépenses, résultat', None), ('Paie des professeurs calculée', 'heure, forfait, fixe ou %'), ('Répartition par mode et par groupe', None), ('Export CSV de vos données', None)], size=17, gap=0.95)
footer(s, n)

# 8 — profs
s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, 'Les professeurs : groupes, cours et revenus')
pic(s, '84-prof-groupe', 0.9, 1.6, h=5.2); pic(s, '82-prof-revenus', 4.3, 1.6, h=5.2)
bullets(s, 7.9, 1.9, 5.0, [('Appel et calendrier sur téléphone', None), ('Dépôt de cours et séries pour les élèves', None), ('Notes de contrôles et suivi mensuel publié aux parents', None), ('Revenus cumulés si le professeur enseigne dans plusieurs écoles Siraj', None)], size=16, gap=1.0)
footer(s, n)

# 9 — parents
s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, 'Les parents sont informés, sans courir après l\'école')
pic(s, '90-parent-accueil', 0.9, 1.6, h=5.2); pic(s, '94-parent-suivi', 4.3, 1.6, h=5.2)
bullets(s, 7.9, 1.9, 5.0, [('Paiements : payé, reste à payer, date limite', None), ('Calendrier de chaque enfant, notifications des changements', None), ('Évaluations mensuelles et notes des contrôles', None), ('Messages directs avec l\'école', None)], size=16, gap=1.0)
footer(s, n)

# 10 — trilingue, installable
s = prs.slides.add_slide(BLANK); n += 1; bg(s, NAVY); title(s, 'Français, arabe, anglais — sur tous les écrans', dark=True)
ar = os.path.join(HERE, 'captures', 'ar', '10-accueil.png'); sd = os.path.join(CAP, '72-mode-sombre.png')
s.shapes.add_picture(ar, Inches(0.7), Inches(1.6), width=Inches(5.5)); s.shapes.add_picture(sd, Inches(6.9), Inches(1.6), width=Inches(5.5))
text(s, 0.7, 5.35, 5.8, 1.4, ['Arabe de droite à gauche, avec notifications et e-mails dans la langue de chacun'], size=16, color=WHITE)
text(s, 6.9, 5.35, 5.8, 1.4, ['Mode clair ou sombre, aux couleurs de l\'école. S\'installe comme une application sur téléphone et ordinateur'], size=16, color=WHITE)
footer(s, n, dark=True)

# 11 — confiance
s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, 'Vos données et vos responsabilités sont protégées')
for i, (h1, d) in enumerate([('Un classeur par école', 'Aucune donnée mélangée entre écoles'), ('Droits par rôle', 'Chacun ne voit que son périmètre ; la secrétaire n\'a que les droits accordés'), ('Conditions d\'utilisation', 'Acceptation obligatoire à l\'ouverture du compte, en 3 langues'), ('Consentement parental', 'Enregistré dans la fiche de chaque élève'), ('Licence suivie', 'Essai, abonnement ou achat unique ; support à distance en mode gérant'), ('Sauvegarde simple', 'Vos données exportables en CSV à tout moment')]):
    x = 0.7 + (i % 3) * 4.05; y = 1.75 + (i // 3) * 2.45
    card(s, x, y, 3.85, 2.2); text(s, x + 0.3, y + 0.3, 3.3, 0.5, h1, size=18, bold=True, color=NAVY); text(s, x + 0.3, y + 0.95, 3.3, 1.2, d, size=14, color=MUTED)
footer(s, n)

# 12 — démarrer
s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, 'Démarrer en trois étapes')
for i, (h1, d) in enumerate([('Demandez votre essai', 'Un formulaire sur la page d\'accueil de Siraj'), ('Nous créons votre école', 'Comptes, groupes et élèves : nous vous guidons au démarrage'), ('Vous gérez, nous restons à côté', 'Aide intégrée, manuel et support à distance')]):
    x = 0.7 + i * 4.1
    card(s, x, 1.8, 3.85, 2.8); badge(s, x + 0.3, 2.1, str(i + 1), d=0.7, size=24); text(s, x + 0.3, 3.0, 3.3, 0.8, h1, size=20, bold=True, color=NAVY); text(s, x + 0.3, 3.8, 3.3, 0.8, d, size=14, color=MUTED)
text(s, 0.7, 5.05, 11.9, 0.5, 'Formules : mensuelle · annuelle · paiement unique — tarifs communiqués sur demande', size=18, bold=True, color=DEEP)
text(s, 0.7, 5.75, 11.9, 0.8, 'Essai gratuit sans engagement : toutes les fonctions, avec vos vraies données.', size=17, color=INK)
footer(s, n)

# 13 — contact
s = prs.slides.add_slide(BLANK); n += 1; bg(s, NAVY)
text(s, 0.9, 1.9, 11.5, 1.2, 'Essayez Siraj dans votre école', size=44, bold=True, color=GOLD, font=HEAD)
text(s, 0.9, 3.3, 11.5, 0.6, 'Page d\'accueil et demande d\'essai : rayanem-dev.github.io/da3m-site', size=22, color=WHITE)
text(s, 0.9, 4.2, 11.5, 0.6, 'Rayane M. — éditeur de Siraj', size=20, color=RGBColor.from_string('CADCFC'))
text(s, 0.9, 5.3, 11.5, 0.6, 'سراج — إدارة ذكية وبسيطة لمدارس الدعم', size=22, color=GOLD)
footer(s, n, dark=True)
notes(s, 'Proposer une démonstration en direct sur l\'école de démonstration, puis ouvrir la demande d\'essai avec le directeur.')

out = os.path.join(HERE, 'Siraj-presentation.pptx'); prs.save(out); print(out, n, 'diapositives')
