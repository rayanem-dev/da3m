"""Kit commercial : e-mails vendeur en HTML (prêts à envoyer) -> kit/emails/*.html + index.html.
Mode d'emploi : ouvrir le fichier dans Chrome, Ctrl+A, Ctrl+C, puis coller dans un nouveau message de votre messagerie ; l'objet se copie depuis index.html.
Images hébergées sur le site public (dossier mail/ + icon-192.png, publiés par deploy-php.yml).
Usage : python3 -I kit/gen-emails.py"""
import html, os
HERE = os.path.dirname(os.path.abspath(__file__)); OUT = os.path.join(HERE, 'emails'); os.makedirs(OUT, exist_ok=True)
SITE = 'https://siraj.jawladev.com/'; MAIL = 'siraj@jawladev.com'; FORM = 'https://jawladev.com/#contact/siraj'; TRY = 'https://jawladev.com/#siraj/essai'
NAVY, DEEP, GOLD, CREAM = '#0E1B40', '#1F3470', '#E8B84A', '#F5F1E6'
e = html.escape

# ---------------------------------------------------------------- contenu
MAILS = {}
MAILS['premier-contact-fr'] = dict(lang='fr', subject='Votre école de soutien pilotée depuis un seul outil — essai gratuit de Siraj', hello='Bonjour [Prénom],',
  title='Votre école de soutien, pilotée depuis un seul outil',
  intro=['Gérer une école de soutien, c\'est souvent des cahiers de présence, des paiements suivis de mémoire, des parents qui appellent pour connaître l\'horaire — et personne qui voit le total du mois en temps réel.',
         'Siraj réunit tout, de l\'inscription au reçu de paiement :'],
  bullets=[('Un calendrier partagé', 'pour toute l\'école : parents et professeurs prévenus la veille, une heure avant et à chaque changement d\'horaire.'),
           ('L\'appel en quelques secondes', 'depuis le téléphone du professeur ; les parents sont prévenus des absences.'),
           ('Des paiements par session', 'avec prorata pour les arrivées en cours, paiements partiels, reçus numérotés et relances automatiques.'),
           ('Une comptabilité claire', ': encaissé, dépenses, résultat du mois, et paie des professeurs calculée.'),
           ('Un espace parent', ': présences, paiements, évaluations mensuelles, fichiers de cours et messages directs.'),
           ('Des droits par profil', ': directeur, secrétaire (les droits que vous choisissez), professeur — même sur plusieurs écoles — et parent.'),
           ('Un cadre protégé', ': conditions d\'utilisation acceptées par chacun, consentement parental dans la fiche de l\'élève.'),
           ('Français, arabe et anglais', ', mode clair ou sombre, à vos couleurs et avec votre logo.')],
  outro=['Rien à installer : Siraj s\'ouvre dans le navigateur et s\'ajoute à l\'écran d\'accueil du téléphone comme une vraie application. La mise en service se fait en une journée.'],
  offer_title='Essayez gratuitement, sans engagement', offer='Je vous propose une démonstration de 15 minutes sur vos groupes et vos tarifs, puis un essai gratuit avec vos vraies données.',
  cta='Demander mon essai gratuit', ask='Quand êtes-vous disponible cette semaine ?', bye='Cordialement,', name='JawlaDev', alias='Siraj — essai gratuit · démo en un clic : demo / demo', img='accueil-fr.jpg')
MAILS['direction-fr'] = dict(lang='fr', subject='Plus de cahiers ni de relances à la main : l\'essai gratuit de Siraj pour [Nom de l\'école]', hello='Bonjour [Prénom],',
  title='La vue d\'ensemble de votre école, chaque jour',
  intro=['Dans un centre de soutien, chaque professeur a ses groupes, chaque famille ses échéances, et la direction n\'a la vue d\'ensemble qu\'à la fin du mois.', 'Siraj vous la donne chaque jour :'],
  bullets=[('Les impayés visibles', ': qui doit quoi, depuis quand, avec un bouton de relance.'), ('Les séances sans appel', 'signalées sur l\'accueil du directeur.'),
           ('Le coût des professeurs maîtrisé', ': paie calculée selon le mode de chacun, revenus cumulés pour ceux qui enseignent dans plusieurs écoles Siraj.'),
           ('Des parents rassurés', ': ils suivent présences, résultats et paiements sans appeler l\'école.'), ('Des droits précis', ': la secrétaire encaisse, mais ne voit la comptabilité que si vous le décidez.'),
           ('Vos données chez vous', ': des données propres à chaque école, exportables en CSV à tout moment.')],
  outro=['Elle fonctionne sur ordinateur et téléphone, sans serveur ni matériel à acheter.'],
  offer_title='Puis-je vous la montrer sur votre école ?', offer='La démonstration dure 15 minutes. L\'essai est gratuit et sans engagement.',
  cta='Demander mon essai gratuit', ask='Quel jour vous conviendrait ?', bye='Bien cordialement,', name='JawlaDev', alias='Siraj — essai gratuit · démo en un clic : demo / demo', img='accueil-fr.jpg')
MAILS['relance-fr'] = dict(lang='fr', subject='Re : Siraj — démonstration pour [Nom de l\'école]', hello='Bonjour [Prénom],', title='Une démonstration à l\'heure qui vous convient',
  intro=['Je me permets de revenir vers vous. Vous trouverez en pièces jointes la présentation et le flyer ; le manuel montre le parcours complet, de l\'inscription d\'un élève au reçu de paiement.',
         'Je peux configurer une école d\'essai avec vos groupes en 15 minutes, pour que vous voyiez le calendrier, l\'appel et les paiements avec vos propres données.'],
  bullets=[], outro=[], offer_title='Essai gratuit, sans engagement', offer='Dites-moi quand vous voulez la voir : je me rends disponible.',
  cta='Demander mon essai gratuit', ask='', bye='Bien cordialement,', name='JawlaDev', alias='Siraj — essai gratuit · démo en un clic : demo / demo', img=None)
MAILS['premier-contact-ar'] = dict(lang='ar', subject='مدرسة الدعم الخاصة بكم في أداة واحدة — تجربة مجانية لسراج', hello='السلام عليكم [الاسم]،',
  title='مدرسة الدعم الخاصة بكم، مُدارة من أداة واحدة',
  intro=['تسيير مدرسة دعم يعني غالباً دفاتر حضور، ومدفوعات تُتابَع بالذاكرة، وأولياء يتصلون لمعرفة الموعد، ولا أحد يرى مجموع الشهر في الوقت الفعلي.', 'يجمع «سراج» كل شيء، من تسجيل التلميذ إلى وصل الدفع:'],
  bullets=[('تقويم مشترك', 'لكل المدرسة: يُبلَّغ الأولياء والأساتذة قبل يوم، وقبل ساعة، وعند كل تغيير في الموعد.'), ('تسجيل الحضور في ثوانٍ', 'من هاتف الأستاذ، ويُبلَّغ الأولياء بالغيابات.'),
           ('مدفوعات بالدورات', 'مع احتساب نسبي لمن ينضم في المنتصف، ودفع جزئي، ووصولات مرقَّمة، وتذكيرات تلقائية.'), ('محاسبة واضحة', ': المحصَّل والمصاريف ونتيجة الشهر، مع حساب أجور الأساتذة.'),
           ('فضاء للأولياء', ': الحضور والمدفوعات والتقييمات الشهرية وملفات الدروس والرسائل المباشرة.'), ('صلاحيات حسب الصفة', ': المدير، والسكرتيرة (بالصلاحيات التي تحددونها)، والأستاذ — ولو في عدة مدارس — والوليّ.'),
           ('إطار محمي', ': شروط استخدام يوافق عليها كل مستخدم، وموافقة الوليّ مسجَّلة في ملف التلميذ.'), ('العربية والفرنسية والإنجليزية', '، بوضع فاتح أو داكن، وبألوان مدرستكم وشعارها.')],
  outro=['لا حاجة لتثبيت أي شيء: يُفتح «سراج» في المتصفح ويُضاف إلى شاشة الهاتف كتطبيق حقيقي. ويتم التشغيل في يوم واحد.'],
  offer_title='جرّبوه مجاناً ودون أي التزام', offer='أقترح عليكم عرضاً مدته 15 دقيقة على أفواجكم وتعريفاتكم، ثم تجربة مجانية ببياناتكم الحقيقية.',
  cta='اطلب تجربتي المجانية', ask='متى تكونون متفرغين هذا الأسبوع؟', bye='مع خالص التحية،', name='JawlaDev', alias='سراج — تجربة مجانية · نسخة تجريبية بنقرة واحدة: demo / demo', img='accueil-ar.jpg')
MAILS['direction-ar'] = dict(lang='ar', subject='لا دفاتر ولا تذكيرات يدوية بعد اليوم: تجربة سراج المجانية لـ[اسم المدرسة]', hello='السلام عليكم [الاسم]،',
  title='نظرة شاملة على مدرستكم كل يوم',
  intro=['في مركز الدعم، لكل أستاذ أفواجه، ولكل عائلة استحقاقاتها، ولا تملك الإدارة النظرة الشاملة إلا في نهاية الشهر.', 'يمنحكم «سراج» هذه النظرة كل يوم:'],
  bullets=[('المتأخرات ظاهرة', ': من عليه كم ومنذ متى، مع زر للتذكير.'), ('الحصص بلا تسجيل حضور', 'تظهر في الصفحة الرئيسية للمدير.'),
           ('تكلفة الأساتذة مضبوطة', ': الأجر يُحسب حسب نمط كل واحد، وتتجمع مداخيل من يدرّس في عدة مدارس على سراج.'), ('أولياء مطمئنون', ': يتابعون الحضور والنتائج والمدفوعات دون الاتصال بالمدرسة.'),
           ('صلاحيات دقيقة', ': السكرتيرة تحصّل المدفوعات، ولا ترى المحاسبة إلا إذا قررتم ذلك.'), ('بياناتكم عندكم', ': بيانات خاصة بكل مدرسة، قابلة للتصدير بصيغة CSV في أي وقت.')],
  outro=['يعمل على الحاسوب والهاتف، دون خادم ولا عتاد للشراء.'], offer_title='هل أعرضه عليكم على مدرستكم؟', offer='مدة العرض 15 دقيقة، والتجربة مجانية ودون التزام.',
  cta='اطلب تجربتي المجانية', ask='ما اليوم المناسب لكم؟', bye='مع خالص التحية،', name='JawlaDev', alias='سراج — تجربة مجانية · نسخة تجريبية بنقرة واحدة: demo / demo', img='accueil-ar.jpg')
MAILS['relance-ar'] = dict(lang='ar', subject='Re : سراج — عرض تجريبي لـ[اسم المدرسة]', hello='السلام عليكم [الاسم]،', title='عرض في الوقت الذي يناسبكم',
  intro=['أعود إليكم بخصوص «سراج». أرفقت العرض التقديمي والنشرة الإعلانية، ويوضح الدليل المسار الكامل من تسجيل التلميذ إلى وصل الدفع.', 'يمكنني إعداد مدرسة تجريبية بأفواجكم في 15 دقيقة لتروا التقويم والحضور والمدفوعات ببياناتكم أنتم.'],
  bullets=[], outro=[], offer_title='تجربة مجانية دون التزام', offer='أخبروني متى تودّون الاطلاع عليه، وأنا رهن إشارتكم.', cta='اطلب تجربتي المجانية', ask='', bye='مع خالص التحية،', name='JawlaDev', alias='سراج — تجربة مجانية · نسخة تجريبية بنقرة واحدة: demo / demo', img=None)
MAILS['premier-contact-en'] = dict(lang='en', subject='Your tutoring school run from a single tool — try Siraj for free', hello='Hello [First name],', title='Your tutoring school, run from a single tool',
  intro=['Running a tutoring school often means attendance notebooks, payments tracked from memory, parents calling to ask for the timetable — and nobody seeing the month\'s total in real time.', 'Siraj brings it all together, from enrolment to the payment receipt:'],
  bullets=[('One shared calendar', 'for the whole school: parents and teachers notified the day before, one hour before, and on every schedule change.'), ('Attendance in seconds', 'from the teacher\'s phone; parents are told about absences.'),
           ('Session-based payments', 'with pro rata for late joiners, partial payments, numbered receipts and automatic reminders.'), ('Clear accounting', ': collected, expenses, monthly result, and teacher pay calculated for you.'),
           ('A parent space', ': attendance, payments, monthly reviews, course files and direct messages.'), ('Rights per role', ': director, secretary (the rights you choose), teacher — even across several schools — and parent.'),
           ('A protected framework', ': terms of use accepted by everyone, parental consent in the student file.'), ('French, Arabic and English', ', light or dark mode, with your colours and logo.')],
  outro=['Nothing to install: Siraj opens in the browser and adds to the phone\'s home screen like a real app. Setup takes one day.'],
  offer_title='Try it free, no commitment', offer='I\'d like to offer a 15-minute demo on your own groups and rates, then a free trial with your real data.',
  cta='Request my free trial', ask='When are you available this week?', bye='Best regards,', name='JawlaDev', alias='Siraj — free trial · one-click demo: demo / demo', img='accueil-en.jpg')


MAILS['direction-en'] = dict(lang='en', subject='No more notebooks or manual reminders: try Siraj free for [School name]', hello='Hello [First name],',
  title='The big picture of your school, every day',
  intro=['In a tutoring centre, every teacher has their groups, every family its due dates, and management only gets the overall picture at the end of the month.', 'Siraj gives it to you every day:'],
  bullets=[('Unpaid fees made visible', ': who owes what, since when, with a reminder button.'), ('Classes without attendance', 'flagged on the director\'s home screen.'),
           ('Teacher costs under control', ': pay calculated according to each one\'s mode, earnings combined for those who teach in several Siraj schools.'),
           ('Reassured parents', ': they follow attendance, results and payments without calling the school.'), ('Precise rights', ': the secretary collects payments, but only sees the accounting if you decide so.'),
           ('Your data stays yours', ': separate data for each school, exportable as CSV at any time.')],
  outro=['It works on computer and phone, with no server or hardware to buy.'],
  offer_title='May I show it to you on your school?', offer='The demo takes 15 minutes. The trial is free and without commitment.',
  cta='Request my free trial', ask='Which day would suit you?', bye='Kind regards,', name='JawlaDev', alias='Siraj — free trial · one-click demo: demo / demo', img='accueil-en.jpg')
MAILS['relance-en'] = dict(lang='en', subject='Re: Siraj — demo for [School name]', hello='Hello [First name],', title='A demo at a time that suits you',
  intro=['I am following up with you. Please find the presentation and the flyer attached; the manual shows the full journey, from enrolling a student to the payment receipt.',
         'I can set up a trial school with your groups in 15 minutes, so you can see the calendar, attendance and payments with your own data.'],
  bullets=[], outro=[], offer_title='Free trial, no commitment', offer='Tell me when you would like to see it: I will make myself available.',
  cta='Request my free trial', ask='', bye='Kind regards,', name='JawlaDev', alias='Siraj — free trial · one-click demo: demo / demo', img=None)

FOOT = {'fr': 'Tous droits réservés', 'en': 'All rights reserved', 'ar': 'جميع الحقوق محفوظة'}


def render(m):
    rtl = m['lang'] == 'ar'; d = 'rtl' if rtl else 'ltr'; al = 'right' if rtl else 'left'; font = "'Segoe UI',Tahoma,Arial,sans-serif" if rtl else "'Segoe UI',Calibri,Arial,sans-serif"
    p = lambda s: f'<p style="margin:0 0 14px;font-size:16px;line-height:1.65;color:#1B2233;text-align:{al}">{e(s)}</p>'
    rows = ''
    for head, desc in m['bullets']:
        sep = ' ' if (desc.startswith(':') and m['lang'] == 'fr') else ('' if desc[0] in ':,،' else ' ')
        rows += (f'<tr><td width="34" valign="top" style="padding:7px 0"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td width="24" height="24" align="center" valign="middle" style="background:{GOLD};border-radius:12px;color:{NAVY};font-size:14px;font-weight:bold;line-height:24px">&#10003;</td></tr></table></td>'
                 f'<td valign="top" style="padding:7px 0;font-size:15.5px;line-height:1.6;color:#1B2233;text-align:{al}"><b style="color:{NAVY}">{e(head)}</b>{sep}{e(desc)}</td></tr>')
    bl = f'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 16px">{rows}</table>' if rows else ''
    img = f'<tr><td style="padding:0 32px 8px"><img src="{SITE}mail/{m["img"]}" width="536" alt="Siraj" style="display:block;width:100%;max-width:536px;height:auto;border:1px solid #D9D3C0;border-radius:10px"></td></tr>' if m['img'] else ''
    ask = p(m['ask']) if m['ask'] else ''
    return f'''<!DOCTYPE html>
<html lang="{m['lang']}" dir="{d}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{e(m['subject'])}</title></head>
<body style="margin:0;padding:0;background:{CREAM}">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{CREAM};padding:24px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" dir="{d}" style="width:100%;max-width:600px;background:#FFFFFF;border-radius:14px;font-family:{font}">
<tr><td align="center" style="background:{NAVY};border-radius:14px 14px 0 0;padding:26px 24px 22px">
 <img src="{SITE}icon-192.png" width="64" height="64" alt="Siraj" style="display:block;margin:0 auto 10px;border-radius:14px">
 <div style="font-size:30px;font-weight:bold;letter-spacing:1px;color:{GOLD};line-height:1.2">SIRAJ &nbsp;سراج</div>
 <div style="font-size:14px;color:#CADCFC;margin-top:6px;line-height:1.5">إدارة ذكية وبسيطة لمدارس الدعم</div></td></tr>
<tr><td style="padding:28px 32px 6px;text-align:{al}"><h1 style="margin:0 0 16px;font-size:23px;line-height:1.35;color:{NAVY}">{e(m['title'])}</h1>
 <p style="margin:0 0 14px;font-size:16px;line-height:1.65;color:#1B2233;text-align:{al}">{e(m['hello'])}</p>{''.join(p(x) for x in m['intro'])}{bl}{''.join(p(x) for x in m['outro'])}</td></tr>
{img}
<tr><td style="padding:14px 32px 6px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{CREAM};border-radius:12px"><tr><td align="center" style="padding:22px 20px">
 <div style="font-size:19px;font-weight:bold;color:{NAVY};margin-bottom:8px">{e(m['offer_title'])}</div>
 <div style="font-size:15px;line-height:1.6;color:#4a5164;margin-bottom:16px">{e(m['offer'])}</div>
 <a href="{TRY}" style="display:inline-block;background:{GOLD};color:{NAVY};text-decoration:none;font-weight:bold;font-size:16px;padding:13px 28px;border-radius:26px">{e(m['cta'])}</a>
 <div style="font-size:13px;color:#6B7385;margin-top:12px" dir="ltr"><a href="{TRY}" style="color:#6B7385">{TRY.replace('https://', '')}</a></div></td></tr></table></td></tr>
<tr><td style="padding:18px 32px 8px;text-align:{al}">{ask}<p style="margin:0 0 4px;font-size:16px;color:#1B2233;text-align:{al}">{e(m['bye'])}</p></td></tr>
<tr><td style="padding:4px 32px 28px;text-align:{al}"><div style="font-size:17px;font-weight:bold;color:{NAVY}">{e(m['name'])}</div><div style="font-size:14.5px;color:#4a5164;margin:2px 0 6px">{e(m['alias'])}</div>
 <div style="font-size:15px;color:#1B2233" dir="ltr">&#9993; <a href="mailto:{MAIL}" style="color:{DEEP};text-decoration:none">{MAIL}</a> &nbsp;·&nbsp; <a href="{FORM}" style="color:{DEEP};text-decoration:none">jawladev.com/#contact/siraj</a></div></td></tr>
<tr><td align="center" style="background:{NAVY};border-radius:0 0 14px 14px;padding:14px 20px;font-size:12px;color:#9FB4FF" dir="ltr">© 2026 <a href="https://jawladev.com/" style="color:#9FB4FF">JawlaDev</a> — {FOOT[m['lang']]}</td></tr>
</table></td></tr></table></body></html>'''


NAMES = {'premier-contact-fr': 'Premier contact — français', 'direction-fr': 'Version directeur / centre de cours — français', 'relance-fr': 'Relance (7 jours plus tard) — français',
         'premier-contact-ar': 'الرسالة الأولى — العربية', 'direction-ar': 'نسخة المدير / مراكز الدروس — العربية', 'relance-ar': 'تذكير — العربية', 'premier-contact-en': 'First contact — English', 'direction-en': 'Director / tutoring centre version — English', 'relance-en': 'Follow-up (7 days later) — English'}
cards = ''
for k, m in MAILS.items():
    open(os.path.join(OUT, k + '.html'), 'w', encoding='utf-8').write(render(m))
    cards += (f'<div class="c" dir="{"rtl" if m["lang"] == "ar" else "ltr"}"><h2>{e(NAMES[k])}</h2><div class="s"><b>{"الموضوع" if m["lang"] == "ar" else "Objet" if m["lang"] == "fr" else "Subject"} :</b> <span id="s-{k}">{e(m["subject"])}</span></div>'
              f'<div class="b"><button onclick="cp(\'s-{k}\',this)">Copier l\'objet</button> <a href="{k}.html" target="_blank">Ouvrir l\'e-mail</a></div></div>')
open(os.path.join(OUT, 'index.html'), 'w', encoding='utf-8').write(f'''<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Siraj — e-mails vendeur</title>
<style>body{{font:16px/1.6 'Segoe UI',Arial,sans-serif;background:{CREAM};color:#1B2233;max-width:760px;margin:0 auto;padding:24px 16px}}h1{{color:{NAVY}}}.c{{background:#fff;border-radius:12px;padding:14px 18px;margin:12px 0;box-shadow:0 1px 4px rgba(0,0,0,.1)}}h2{{margin:0 0 6px;font-size:1.05rem;color:{DEEP}}}.s{{margin-bottom:8px}}button,a{{display:inline-block;padding:7px 16px;border-radius:18px;border:0;background:{NAVY};color:#fff;text-decoration:none;font:inherit;font-size:.9rem;cursor:pointer;margin-inline-end:8px}}a{{background:{GOLD};color:{NAVY};font-weight:bold}}ol{{padding-inline-start:20px}}</style></head><body>
<h1>Siraj — e-mails vendeur prêts à envoyer</h1>
<ol><li>Cliquez <b>Ouvrir l'e-mail</b>, puis <b>Ctrl+A</b> et <b>Ctrl+C</b> dans l'onglet qui s'ouvre.</li><li>Dans votre messagerie : nouveau message, <b>Ctrl+V</b> dans le corps du message.</li><li>Revenez ici : <b>Copier l'objet</b> et collez-le dans l'objet. Remplacez les <code>[crochets]</code> (prénom, nom de l'école) et joignez la présentation, le manuel et le flyer.</li></ol>
{cards}
<script>function cp(id,b){{var t=document.getElementById(id).textContent;(navigator.clipboard?navigator.clipboard.writeText(t):Promise.reject()).then(function(){{b.textContent='Copié ✓'}}).catch(function(){{var r=document.createRange();r.selectNode(document.getElementById(id));var s=getSelection();s.removeAllRanges();s.addRange(r);document.execCommand('copy');b.textContent='Copié ✓'}})}}</script></body></html>''')
print(len(MAILS), 'e-mails ->', OUT)
