"""Kit commercial : présentation PowerPoint du produit, en français, en anglais et en arabe (de droite à gauche).
Captures : kit/captures/<langue>/ (produites par appscript/dev/kit-shots.js).
Usage : python3 -I kit/gen-presentation.py [fr|en|ar ...]   ->   kit/Siraj-presentation-<langue>.pptx"""
import os, sys
from PIL import Image
from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR

HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE)
NAVY, DEEP, GOLD, CREAM, INK, MUTED, WHITE = (RGBColor.from_string(x) for x in ('0E1B40', '1F3470', 'E8B84A', 'F5F1E6', '1B2233', '6B7385', 'FFFFFF'))
PALE = RGBColor.from_string('CADCFC'); SOFT = RGBColor.from_string('9FB4FF')
W, H = 13.333, 7.5
SITE = 'https://siraj.jawladev.com/'; MAIL = 'siraj@jawladev.com'; CONTACT = 'https://jawladev.com/#contact/siraj'

EN = {
"La gestion de votre école de soutien, simple et claire": "Running your tutoring school, simple and clear",
"Cours · élèves · paiements · évaluations · calendrier partagé — en français, arabe et anglais": "Classes · students · payments · reviews · shared calendar — in French, Arabic and English",
"Présentation de Siraj aux directeurs d'écoles de soutien (environ 12 minutes), démonstration en direct à la fin.": "Presenting Siraj to tutoring-school directors (about 12 minutes), live demo at the end.",
"Aujourd'hui, la gestion se fait « à la main »": "Today, management is done “by hand”",
"Des cahiers et des feuilles Excel": "Notebooks and Excel sheets",
"Présences et inscriptions dispersées, difficiles à retrouver": "Attendance and enrolments scattered and hard to find",
"Des paiements suivis de mémoire": "Payments tracked from memory",
"Oublis, impayés découverts trop tard, reçus faits à la main": "Oversights, unpaid fees found too late, hand-written receipts",
"Des messages WhatsApp partout": "Messages everywhere",
"Changements d'horaire noyés dans les groupes, parents mal informés": "Schedule changes lost in chat groups, parents poorly informed",
"Peu de visibilité sur les comptes": "Little visibility on the accounts",
"Combien est encaissé ? Combien reste dû ? Que gagne chaque professeur ?": "How much is collected? How much is still due? What does each teacher earn?",
"Résultat : du temps perdu, des impayés, et des parents qui se sentent mal informés.": "Result: wasted time, unpaid fees, and parents who feel poorly informed.",
"Siraj : un seul espace pour toute l'école": "Siraj: one space for the whole school",
"Directeur": "Director", "Pilote l'école : élèves, groupes, comptes": "Runs the school: students, groups, accounts",
"Secrétaire": "Secretary", "Inscrit, encaisse, fait l'appel — avec les droits que vous choisissez": "Enrols, collects, takes attendance — with the rights you choose",
"Professeur": "Teacher", "Voit ses groupes, dépose ses cours, suit ses revenus": "Sees their groups, posts lessons, tracks their earnings",
"Parent": "Parent", "Suit présences, paiements, résultats, depuis son téléphone": "Follows attendance, payments and results from their phone",
"Chacun se connecte avec son compte et ne voit que ce qui le concerne. Un seul calendrier partagé, des notifications automatiques, et vos données restent propres à votre école.": "Everyone signs in with their own account and only sees what concerns them. One shared calendar, automatic notifications, and your data stays separate from every other school.",
"Le directeur pilote tout depuis l'accueil": "The director runs everything from the home screen",
"Chiffres clés en un coup d'œil": "Key figures at a glance", "élèves, groupes, encaissé, retards": "students, groups, collected, late payments",
"Alertes utiles": "Useful alerts", "séances sans appel, impayés, comptes à activer": "classes without attendance, unpaid fees, accounts to activate",
"Relance en un clic": "Reminders in one click", "rappel aux parents en retard": "remind parents who are late",
"Calendrier partagé et appel express": "Shared calendar and express attendance",
"Une semaine qui commence le dimanche": "A week that starts on Sunday",
"Déplacement ou annulation : parents et professeurs prévenus aussitôt": "Moved or cancelled: parents and teachers notified at once",
"Agenda exportable vers le téléphone, avec rappel 1 h avant": "Agenda exportable to the phone, with a reminder 1 h before",
"Présent, absent, retard, justifié : « Tous présents » en un geste": "Present, absent, late, excused: “All present” in one tap",
"Absence justifiée : crédit possible sur la session suivante": "Excused absence: credit possible on the next session",
"Rappels la veille et 1 heure avant chaque séance": "Reminders the day before and 1 hour before each class",
"Des paiements maîtrisés, des reçus automatiques": "Payments under control, automatic receipts",
"Sessions de N séances, au prorata si l'élève arrive en cours": "Sessions of N classes, pro rata if the student joins mid-way",
"Paiements partiels acceptés, crédits d'absence": "Partial payments accepted, absence credits",
"Relances automatiques avant et après l'échéance": "Automatic reminders before and after the due date",
"Reçus numérotés R-AAAA-NNNN, imprimables ou en PDF, visibles aussi par le parent.": "Numbered receipts R-YYYY-NNNN, printable or as PDF, also visible to the parent.",
"Une comptabilité claire, mois par mois": "Clear accounting, month by month",
"Encaissé, dépenses, résultat": "Collected, expenses, result",
"Paie des professeurs calculée": "Teacher pay calculated", "heure, forfait, fixe ou %": "hourly, flat, fixed or %",
"Répartition par mode et par groupe": "Breakdown by method and by group", "Export CSV de vos données": "CSV export of your data",
"Les professeurs : groupes, cours et revenus": "Teachers: groups, lessons and earnings",
"Appel et calendrier sur téléphone": "Attendance and calendar on the phone",
"Dépôt de cours et séries pour les élèves": "Lessons and exercise sets posted for students",
"Notes de contrôles et suivi mensuel publié aux parents": "Test marks and monthly follow-up shared with parents",
"Revenus cumulés si le professeur enseigne dans plusieurs écoles Siraj": "Combined earnings if the teacher works in several Siraj schools",
"Les parents sont informés, sans courir après l'école": "Parents stay informed without chasing the school",
"Paiements : payé, reste à payer, date limite": "Payments: paid, left to pay, due date",
"Calendrier de chaque enfant, notifications des changements": "Each child's calendar, change notifications",
"Évaluations mensuelles et notes des contrôles": "Monthly reviews and test marks",
"Messages directs avec l'école": "Direct messages with the school",
"Français, arabe, anglais — sur tous les écrans": "French, Arabic, English — on every screen",
"Arabe de droite à gauche, avec notifications et e-mails dans la langue de chacun": "Arabic right to left, with notifications and e-mails in everyone's language",
"Mode clair ou sombre, aux couleurs de l'école. S'installe comme une application sur téléphone et ordinateur": "Light or dark mode, in the school's colours. Installs like an app on phone and computer",
"Vos données et vos responsabilités sont protégées": "Your data and your responsibilities are protected",
"Des données propres à chaque école": "Separate data for each school", "Aucune donnée mélangée entre écoles": "Nothing is ever mixed between schools",
"Droits par rôle": "Rights per role", "Chacun ne voit que son périmètre ; la secrétaire n'a que les droits accordés": "Everyone only sees their own scope; the secretary only has the rights granted",
"Conditions d'utilisation": "Terms of use", "Acceptation obligatoire à l'ouverture du compte, en 3 langues": "Mandatory acceptance when the account is opened, in 3 languages",
"Consentement parental": "Parental consent", "Enregistré dans la fiche de chaque élève": "Recorded in each student's file",
"Licence suivie": "Licence tracked", "Essai, abonnement ou achat unique ; support à distance en mode gérant": "Trial, subscription or one-off purchase; remote support in manager mode",
"Données exportables": "Exportable data", "Vos données en CSV à tout moment": "Your data as CSV at any time",
"Démarrer en trois étapes": "Get started in three steps",
"Demandez votre essai": "Request your trial", "Un formulaire sur la page d'accueil de Siraj": "A form on Siraj's home page",
"Nous créons votre école": "We set up your school", "Comptes, groupes et élèves : nous vous guidons au démarrage": "Accounts, groups and students: we guide you at the start",
"Vous gérez, nous restons à côté": "You manage, we stay beside you", "Aide intégrée, manuel et support à distance": "Built-in help, manual and remote support",
"Formules : mensuelle · annuelle · paiement unique — tarifs communiqués sur demande": "Plans: monthly · yearly · one-off payment — prices on request",
"Essai gratuit sans engagement : toutes les fonctions, avec vos vraies données.": "Free trial, no commitment: every feature, with your real data.",
"Essayez Siraj dans votre école": "Try Siraj in your school",
"© 2026 JawlaDev — Tous droits réservés": "© 2026 JawlaDev — All rights reserved",
"Essai gratuit : siraj.jawladev.com": "Free trial: siraj.jawladev.com",
"Démonstration en un clic — identifiant demo, mot de passe demo": "One-click demo — login demo, password demo",
"Proposer une démonstration en direct sur l'école de démonstration, puis ouvrir la demande d'essai avec le directeur.": "Offer a live demo on the demo school, then open the trial request with the director.",
}



def build(lang):
    ar = lang == 'ar'; en = lang == 'en'; CAP = os.path.join(HERE, 'captures', lang); HEAD = 'Cambria' if not ar else 'Arial'; BODY = 'Calibri' if not ar else 'Arial'
    prs = Presentation(); prs.core_properties.author = 'JawlaDev'; prs.core_properties.last_modified_by = 'JawlaDev'; prs.core_properties.title = 'Siraj — ' + {'fr': 'présentation', 'en': 'presentation', 'ar': 'عرض تقديمي'}[lang]; prs.slide_width = Inches(W); prs.slide_height = Inches(H); BLANK = prs.slide_layouts[6]
    L = lambda fr, a: a if ar else (EN[fr] if en else fr)
    mx = lambda x, w: (W - x - w) if ar else x           # miroir horizontal pour l'arabe

    def bg(slide, color):
        f = slide.background.fill; f.solid(); f.fore_color.rgb = color

    def text(slide, x, y, w, h, s, size=16, bold=False, color=INK, font=None, align=None, anchor=MSO_ANCHOR.TOP, italic=False, fixed=False):
        tb = slide.shapes.add_textbox(Inches(x if fixed else mx(x, w)), Inches(y), Inches(w), Inches(h)); tf = tb.text_frame; tf.word_wrap = True; tf.vertical_anchor = anchor
        tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0
        for i, line in enumerate(s if isinstance(s, list) else [s]):
            p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
            if ar: p._p.get_or_add_pPr().set('rtl', '1')
            p.alignment = align if align is not None else (PP_ALIGN.RIGHT if ar else PP_ALIGN.LEFT)
            r = p.add_run(); r.text = line; r.font.size = Pt(size + (1 if ar else 0)); r.font.bold = bold; r.font.italic = italic and not ar; r.font.color.rgb = color; r.font.name = font or BODY
            if i: p.space_before = Pt(size * 0.45)
        return tb

    def card(slide, x, y, w, h, fill=WHITE):
        s = slide.shapes.add_shape(MSO_SHAPE.ROUNDED_RECTANGLE, Inches(mx(x, w)), Inches(y), Inches(w), Inches(h)); s.adjustments[0] = 0.08
        s.fill.solid(); s.fill.fore_color.rgb = fill; s.line.fill.background(); return s

    def badge(slide, x, y, label, d=0.62, fill=GOLD, color=NAVY, size=20):
        o = slide.shapes.add_shape(MSO_SHAPE.OVAL, Inches(mx(x, d)), Inches(y), Inches(d), Inches(d)); o.fill.solid(); o.fill.fore_color.rgb = fill; o.line.fill.background(); o.shadow.inherit = False
        tf = o.text_frame; tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0; tf.vertical_anchor = MSO_ANCHOR.MIDDLE
        p = tf.paragraphs[0]; p.alignment = PP_ALIGN.CENTER; r = p.add_run(); r.text = label; r.font.size = Pt(size); r.font.bold = True; r.font.color.rgb = color; r.font.name = BODY

    def pic(slide, name, x, y, w=None, h=None, frame=True, lng=None):
        path = os.path.join(HERE, 'captures', lng or lang, name + '.png'); iw, ih = Image.open(path).size
        if w: h = w * ih / iw
        else: w = h * iw / ih
        p = slide.shapes.add_picture(path, Inches(mx(x, w)), Inches(y), width=Inches(w), height=Inches(h))
        if frame: p.line.color.rgb = RGBColor.from_string('D9D3C0'); p.line.width = Pt(0.75)

    def title(slide, s, dark=False):
        text(slide, 0.7, 0.45, 11.9, 0.9, s, size=36, bold=True, color=WHITE if dark else NAVY, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)

    def footer(slide, n, dark=False):
        c = SOFT if dark else MUTED
        text(slide, 0.7, 7.05, 8, 0.3, 'Siraj · سراج   ·   ' + L('© 2026 JawlaDev — Tous droits réservés', '© 2026 JawlaDev — جميع الحقوق محفوظة'), size=11, color=c, fixed=True, align=PP_ALIGN.LEFT); text(slide, W - 1.7, 7.05, 1.0, 0.3, str(n), size=11, color=c, align=PP_ALIGN.RIGHT, fixed=True)

    def notes(slide, s): slide.notes_slide.notes_text_frame.text = s

    def bullets(slide, x, y, w, items, size=17, gap=0.62):
        yy = y - gap * (1.0 if items[0][1] else 0.7)
        for head, desc in items:
            yy += gap * (1.0 if desc else 0.7)
            badge(slide, x, yy, '✓', d=0.42, size=14)
            text(slide, x + 0.62, yy - 0.02, w - 0.62, 0.6, head, size=size, bold=True, color=NAVY)
            if desc: text(slide, x + 0.62, yy + 0.3, w - 0.62, 0.5, desc, size=size - 3, color=MUTED)

    n = 0
    # 1 — couverture
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, NAVY)
    iw = 2.4; s.shapes.add_picture(os.path.join(ROOT, 'icon-512.png'), Inches(mx(0.9, iw)), Inches(1.5), height=Inches(iw))
    text(s, 4.0, 1.5, 8.6, 1.3, 'SIRAJ  سراج', size=60, bold=True, color=GOLD, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)
    text(s, 4.0, 2.9, 8.4, 1.2, L('La gestion de votre école de soutien, simple et claire', 'تسيير مدرسة الدعم الخاصة بكم، بسهولة ووضوح'), size=28, color=WHITE, font=HEAD)
    text(s, 4.0, 4.55, 8.4, 1.0, 'إدارة ذكية وبسيطة لمدارس الدعم : الدروس، الحصص، التلاميذ، المدفوعات، التقييم، والجداول الزمنية المشتركة', size=18, color=PALE, align=PP_ALIGN.RIGHT if ar else PP_ALIGN.LEFT)
    text(s, 0.9, 6.5, 11, 0.4, L('Cours · élèves · paiements · évaluations · calendrier partagé — en français, arabe et anglais', 'الدروس · التلاميذ · المدفوعات · التقييم · التقويم المشترك — بالعربية والفرنسية والإنجليزية'), size=14, color=SOFT)
    notes(s, L('Présentation de Siraj aux directeurs d\'écoles de soutien (environ 12 minutes), démonstration en direct à la fin.', 'عرض سراج على مديري مدارس الدعم (حوالي 12 دقيقة) مع عرض مباشر في النهاية.'))

    # 2 — constat
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, L('Aujourd\'hui, la gestion se fait « à la main »', 'اليوم، يتم التسيير «يدوياً»'))
    items = [(L('Des cahiers et des feuilles Excel', 'دفاتر وجداول إكسل'), L('Présences et inscriptions dispersées, difficiles à retrouver', 'حضور وتسجيلات مبعثرة يصعب العثور عليها')),
             (L('Des paiements suivis de mémoire', 'مدفوعات تُتابَع بالذاكرة'), L('Oublis, impayés découverts trop tard, reçus faits à la main', 'نسيان، ومتأخرات تُكتشف متأخراً، ووصولات بخط اليد')),
             (L('Des messages WhatsApp partout', 'رسائل واتساب في كل مكان'), L('Changements d\'horaire noyés dans les groupes, parents mal informés', 'تغييرات المواعيد تضيع في المجموعات والأولياء غير مطلعين')),
             (L('Peu de visibilité sur les comptes', 'رؤية ضعيفة للحسابات'), L('Combien est encaissé ? Combien reste dû ? Que gagne chaque professeur ?', 'كم حُصِّل؟ كم بقي؟ كم يستحق كل أستاذ؟'))]
    for i, (h1, d) in enumerate(items):
        x = 0.7 + (i % 2) * 6.1; y = 1.75 + (i // 2) * 2.35
        card(s, x, y, 5.8, 2.0); badge(s, x + 0.35, y + 0.4, str(i + 1)); text(s, x + 1.2, y + 0.35, 4.3, 0.5, h1, size=20, bold=True, color=NAVY); text(s, x + 1.2, y + 0.95, 4.3, 0.9, d, size=16, color=MUTED)
    text(s, 0.7, 6.55, 11.9, 0.4, L('Résultat : du temps perdu, des impayés, et des parents qui se sentent mal informés.', 'النتيجة: وقت ضائع، ومتأخرات، وأولياء يشعرون بنقص المعلومات.'), size=17, italic=True, color=DEEP)
    footer(s, n)

    # 3 — solution
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, L('Siraj : un seul espace pour toute l\'école', 'سراج: فضاء واحد لكل المدرسة'))
    roles = [(L('Directeur', 'المدير'), L('Pilote l\'école : élèves, groupes, comptes', 'يقود المدرسة: التلاميذ والأفواج والحسابات'), 'D'), (L('Secrétaire', 'السكرتيرة'), L('Inscrit, encaisse, fait l\'appel — avec les droits que vous choisissez', 'تسجّل وتحصّل وتأخذ الحضور — بالصلاحيات التي تحددونها'), 'S'),
             (L('Professeur', 'الأستاذ'), L('Voit ses groupes, dépose ses cours, suit ses revenus', 'يرى أفواجه وينشر دروسه ويتابع مداخيله'), 'P'), (L('Parent', 'الوليّ'), L('Suit présences, paiements, résultats, depuis son téléphone', 'يتابع الحضور والمدفوعات والنتائج من هاتفه'), 'F')]
    for i, (h1, d, b) in enumerate(roles):
        x = 0.7 + i * 3.05
        card(s, x, 1.8, 2.85, 3.5); badge(s, x + 1.12, 2.1, b if not ar else ['م', 'س', 'أ', 'و'][i], d=0.62, fill=NAVY, color=GOLD)
        text(s, x + 0.2, 3.0, 2.45, 0.5, h1, size=20, bold=True, color=NAVY, align=PP_ALIGN.CENTER); text(s, x + 0.25, 3.6, 2.35, 1.6, d, size=15, color=MUTED, align=PP_ALIGN.CENTER)
    text(s, 0.7, 5.75, 11.9, 0.9, L('Chacun se connecte avec son compte et ne voit que ce qui le concerne. Un seul calendrier partagé, des notifications automatiques, et vos données restent propres à votre école.', 'يدخل كل شخص بحسابه ولا يرى إلا ما يخصّه. تقويم مشترك واحد، وإشعارات تلقائية، وتبقى بياناتكم خاصة بمدرستكم.'), size=17, color=INK)
    footer(s, n)

    # 4 — pilotage
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, L('Le directeur pilote tout depuis l\'accueil', 'المدير يقود كل شيء من الصفحة الرئيسية'))
    pic(s, '10-accueil', 0.7, 1.7, w=7.6)
    bullets(s, 8.7, 1.85, 4.2, [(L('Chiffres clés en un coup d\'œil', 'أرقام أساسية بنظرة واحدة'), L('élèves, groupes, encaissé, retards', 'التلاميذ والأفواج والمحصَّل والتأخرات')), (L('Alertes utiles', 'تنبيهات مفيدة'), L('séances sans appel, impayés, comptes à activer', 'حصص بلا حضور، متأخرات، حسابات للتفعيل')), (L('Relance en un clic', 'تذكير بضغطة واحدة'), L('rappel aux parents en retard', 'تذكير الأولياء المتأخرين'))], size=17, gap=1.1)
    footer(s, n)

    # 5 — calendrier & appel
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, L('Calendrier partagé et appel express', 'تقويم مشترك وتسجيل حضور سريع'))
    pic(s, '11-calendrier-semaine', 0.7, 1.6, w=5.5); pic(s, '13-appel', 6.9, 1.6, w=5.5)
    text(s, 0.7, 5.3, 5.9, 1.6, [L('Une semaine qui commence le dimanche', 'أسبوع يبدأ يوم الأحد'), L('Déplacement ou annulation : parents et professeurs prévenus aussitôt', 'نقل أو إلغاء حصة: يُبلَّغ الأولياء والأساتذة فوراً'), L('Agenda exportable vers le téléphone, avec rappel 1 h avant', 'أجندة قابلة للإضافة إلى الهاتف مع تنبيه قبل ساعة')], size=15, color=INK)
    text(s, 6.9, 5.3, 5.9, 1.6, [L('Présent, absent, retard, justifié : « Tous présents » en un geste', 'حاضر، غائب، متأخر، مبرَّر: «الكل حاضر» بضغطة'), L('Absence justifiée : crédit possible sur la session suivante', 'الغياب المبرَّر: رصيد ممكن في الدورة التالية'), L('Rappels la veille et 1 heure avant chaque séance', 'تذكير قبل يوم وقبل ساعة من كل حصة')], size=15, color=INK)
    footer(s, n)

    # 6 — paiements
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, L('Des paiements maîtrisés, des reçus automatiques', 'مدفوعات مضبوطة ووصولات تلقائية'))
    pic(s, '40-paiements', 0.7, 1.6, w=5.2); pic(s, '27-recu', 7.2, 1.6, w=5.2)
    bullets(s, 0.7, 5.35, 6.3, [(L('Sessions de N séances, au prorata si l\'élève arrive en cours', 'دورات من N حصة، ونسبي لمن ينضم في المنتصف'), None), (L('Paiements partiels acceptés, crédits d\'absence', 'الدفع الجزئي مقبول، وأرصدة الغياب'), None), (L('Relances automatiques avant et après l\'échéance', 'تذكيرات تلقائية قبل الاستحقاق وبعده'), None)], size=16, gap=0.68)
    text(s, 7.2, 5.35, 5.4, 1.5, L('Reçus numérotés R-AAAA-NNNN, imprimables ou en PDF, visibles aussi par le parent.', 'وصولات مرقَّمة R-AAAA-NNNN، قابلة للطباعة أو بصيغة PDF، ويراها الوليّ أيضاً.'), size=16, color=INK)
    footer(s, n)

    # 7 — compta
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, L('Une comptabilité claire, mois par mois', 'محاسبة واضحة شهراً بشهر'))
    pic(s, '41-comptabilite', 0.7, 1.7, w=7.6)
    bullets(s, 8.7, 1.85, 4.2, [(L('Encaissé, dépenses, résultat', 'المحصَّل والمصاريف والنتيجة'), None), (L('Paie des professeurs calculée', 'أجور الأساتذة محسوبة'), L('heure, forfait, fixe ou %', 'بالساعة أو جزافي أو ثابت أو %')), (L('Répartition par mode et par groupe', 'توزيع حسب الطريقة والفوج'), None), (L('Export CSV de vos données', 'تصدير بياناتكم بصيغة CSV'), None)], size=17, gap=0.95)
    footer(s, n)

    # 8 — profs
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, L('Les professeurs : groupes, cours et revenus', 'الأساتذة: الأفواج والدروس والمداخيل'))
    pic(s, '84-prof-groupe', 0.9, 1.6, h=5.2); pic(s, '82-prof-revenus', 4.3, 1.6, h=5.2)
    bullets(s, 7.9, 1.9, 5.0, [(L('Appel et calendrier sur téléphone', 'الحضور والتقويم على الهاتف'), None), (L('Dépôt de cours et séries pour les élèves', 'نشر الدروس والتمارين للتلاميذ'), None), (L('Notes de contrôles et suivi mensuel publié aux parents', 'نقاط الفروض والمتابعة الشهرية للأولياء'), None), (L('Revenus cumulés si le professeur enseigne dans plusieurs écoles Siraj', 'مداخيل مجمّعة إن كان الأستاذ يدرّس في عدة مدارس على سراج'), None)], size=16, gap=1.0)
    footer(s, n)

    # 9 — parents
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, L('Les parents sont informés, sans courir après l\'école', 'الأولياء على اطلاع دون الجري وراء المدرسة'))
    pic(s, '90-parent-accueil', 0.9, 1.6, h=5.2); pic(s, '94-parent-suivi', 4.3, 1.6, h=5.2)
    bullets(s, 7.9, 1.9, 5.0, [(L('Paiements : payé, reste à payer, date limite', 'المدفوعات: المدفوع والمتبقي والأجل'), None), (L('Calendrier de chaque enfant, notifications des changements', 'تقويم كل ابن مع إشعارات التغييرات'), None), (L('Évaluations mensuelles et notes des contrôles', 'التقييمات الشهرية ونقاط الفروض'), None), (L('Messages directs avec l\'école', 'رسائل مباشرة مع المدرسة'), None)], size=16, gap=1.0)
    footer(s, n)

    # 10 — langues
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, NAVY); title(s, L('Français, arabe, anglais — sur tous les écrans', 'العربية والفرنسية والإنجليزية — على كل الشاشات'), dark=True)
    pic(s, '10-accueil', 0.7, 1.6, w=5.5, lng='ar'); pic(s, '72-mode-sombre', 6.9, 1.6, w=5.5)
    text(s, 0.7, 5.35, 5.8, 1.4, L('Arabe de droite à gauche, avec notifications et e-mails dans la langue de chacun', 'عربية من اليمين إلى اليسار، وإشعارات ورسائل بريد بلغة كل شخص'), size=16, color=WHITE)
    text(s, 6.9, 5.35, 5.8, 1.4, L('Mode clair ou sombre, aux couleurs de l\'école. S\'installe comme une application sur téléphone et ordinateur', 'وضع فاتح أو داكن بألوان المدرسة، ويُثبَّت كتطبيق على الهاتف والحاسوب'), size=16, color=WHITE)
    footer(s, n, dark=True)

    # 11 — confiance
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, CREAM); title(s, L('Vos données et vos responsabilités sont protégées', 'بياناتكم ومسؤولياتكم محمية'))
    cards = [(L('Des données propres à chaque école', 'بيانات خاصة بكل مدرسة'), L('Aucune donnée mélangée entre écoles', 'لا اختلاط للبيانات بين المدارس')), (L('Droits par rôle', 'صلاحيات حسب الصفة'), L('Chacun ne voit que son périmètre ; la secrétaire n\'a que les droits accordés', 'كل شخص يرى مجاله فقط، والسكرتيرة لها الصلاحيات الممنوحة فقط')),
             (L('Conditions d\'utilisation', 'شروط الاستخدام'), L('Acceptation obligatoire à l\'ouverture du compte, en 3 langues', 'موافقة إلزامية عند فتح الحساب، بثلاث لغات')), (L('Consentement parental', 'موافقة الوليّ'), L('Enregistré dans la fiche de chaque élève', 'مسجَّلة في ملف كل تلميذ')),
             (L('Licence suivie', 'رخصة متابَعة'), L('Essai, abonnement ou achat unique ; support à distance en mode gérant', 'تجربة أو اشتراك أو شراء لمرة واحدة، ودعم عن بعد بوضع المسيّر')), (L('Données exportables', 'بيانات قابلة للتصدير'), L('Vos données en CSV à tout moment', 'بياناتكم بصيغة CSV في أي وقت'))]
    for i, (h1, d) in enumerate(cards):
        x = 0.7 + (i % 3) * 4.05; y = 1.75 + (i // 3) * 2.45
        card(s, x, y, 3.85, 2.2); text(s, x + 0.3, y + 0.3, 3.3, 0.5, h1, size=18, bold=True, color=NAVY); text(s, x + 0.3, y + 0.95, 3.3, 1.2, d, size=14, color=MUTED)
    footer(s, n)

    # 12 — démarrer
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, WHITE); title(s, L('Démarrer en trois étapes', 'ابدؤوا في ثلاث خطوات'))
    steps = [(L('Demandez votre essai', 'اطلبوا تجربتكم'), L('Un formulaire sur la page d\'accueil de Siraj', 'استمارة في الصفحة الرئيسية لسراج')), (L('Nous créons votre école', 'ننشئ مدرستكم'), L('Comptes, groupes et élèves : nous vous guidons au démarrage', 'الحسابات والأفواج والتلاميذ: نرافقكم عند البداية')), (L('Vous gérez, nous restons à côté', 'أنتم تسيّرون ونبقى بجانبكم'), L('Aide intégrée, manuel et support à distance', 'مساعدة مدمجة ودليل ودعم عن بعد'))]
    for i, (h1, d) in enumerate(steps):
        x = 0.7 + i * 4.1
        card(s, x, 1.8, 3.85, 2.8); badge(s, x + 0.3, 2.1, str(i + 1), d=0.7, size=24); text(s, x + 0.3, 3.0, 3.3, 0.8, h1, size=20, bold=True, color=NAVY); text(s, x + 0.3, 3.8, 3.3, 0.8, d, size=14, color=MUTED)
    text(s, 0.7, 5.05, 11.9, 0.5, L('Formules : mensuelle · annuelle · paiement unique — tarifs communiqués sur demande', 'الصيغ: شهرية · سنوية · دفعة واحدة — التعريفات عند الطلب'), size=18, bold=True, color=DEEP)
    text(s, 0.7, 5.75, 11.9, 0.8, L('Essai gratuit sans engagement : toutes les fonctions, avec vos vraies données.', 'تجربة مجانية دون التزام: كل الوظائف، ببياناتكم الحقيقية.'), size=17, color=INK)
    footer(s, n)

    # 13 — contact
    s = prs.slides.add_slide(BLANK); n += 1; bg(s, NAVY)
    text(s, 0.9, 1.7, 11.5, 1.2, L('Essayez Siraj dans votre école', 'جرّبوا سراج في مدرستكم'), size=44, bold=True, color=GOLD, font=HEAD)
    text(s, 0.9, 3.1, 11.5, 0.6, L('Essai gratuit : siraj.jawladev.com', 'تجربة مجانية: siraj.jawladev.com'), size=24, bold=True, color=WHITE)
    text(s, 0.9, 3.9, 11.5, 0.6, L('Démonstration en un clic — identifiant demo, mot de passe demo', 'عرض تجريبي بضغطة واحدة — المعرّف demo وكلمة السر demo'), size=20, color=PALE)
    text(s, 0.9, 4.6, 11.5, 0.6, {'fr': 'Contact : ', 'en': 'Contact: ', 'ar': 'للتواصل: '}[lang] + MAIL + {'fr': '  ·  formulaire : ', 'en': '  ·  form: ', 'ar': '  ·  الاستمارة: '}[lang] + 'jawladev.com/#contact/siraj', size=20, color=WHITE)
    text(s, 0.9, 5.7, 11.5, 0.6, 'سراج — إدارة ذكية وبسيطة لمدارس الدعم', size=22, color=GOLD)
    footer(s, n, dark=True)
    notes(s, L('Proposer une démonstration en direct sur l\'école de démonstration, puis ouvrir la demande d\'essai avec le directeur.', 'اقتراح عرض مباشر على المدرسة التجريبية ثم فتح طلب التجربة مع المدير.'))
    out = os.path.join(HERE, 'Siraj-presentation-' + lang + '.pptx'); prs.save(out); print(out, n, 'diapositives')


for l in (sys.argv[1:] or ['fr', 'en', 'ar']): build(l)
