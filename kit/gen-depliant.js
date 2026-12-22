// Kit commercial : dépliant A4 paysage à deux plis (pli roulé, 6 volets de 99 mm), en français, en anglais et en arabe -> kit/Siraj-depliant-fr.pdf, -en.pdf et -ar.pdf (+ aperçus PNG).
// Chaque PDF = 2 pages : 1 = extérieur (volet rabattu | quatrième de couverture | couverture), 2 = intérieur (3 volets de lecture). Imprimer en recto-verso, retournement sur le bord COURT.
// Volets : extérieur [rabat 97 | dos 100 | couverture 100], intérieur [100 | 100 | 97] (le rabat est un peu plus étroit pour se glisser à l'intérieur). L'arabe se lit de droite à gauche : la mise en page est inversée.
// Usage : node kit/gen-depliant.js   (captures : kit/captures/fr|ar ; Python segno pour le QR)
const fs = require('fs'); const path = require('path'); const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const ROOT = path.join(__dirname, '..'); const SITE = 'https://jawladev.com/#siraj/essai';
const qr = execFileSync('python3', ['-I', '-c', `import segno,io;b=io.BytesIO();segno.make('${SITE}',error='m').save(b,kind='svg',scale=8,border=1,dark='#0E1B40',light='#ffffff',xmldecl=False,svgns=True);import re;s=b.getvalue().decode();w=re.search(r'width="(\\d+)"',s).group(1);print(re.sub(r'width="\\d+" height="\\d+"','viewBox="0 0 '+w+' '+w+'"',s,1))`]).toString();
const TAG_AR = 'إدارة ذكية وبسيطة لمدارس الدعم : الدروس، الحصص، التلاميذ، المدفوعات، التقييم، والجداول الزمنية المشتركة';
const T = {
  fr: { dir: 'ltr', name: 'fr',
    front: { h: 'La gestion de votre école de soutien, simple et claire', sub: 'Cours · élèves · paiements · évaluations · calendrier partagé', badge: 'Essai gratuit' },
    back: { h: 'Essayez Siraj gratuitement', p: 'Sans engagement. Une démonstration de 15 minutes sur vos groupes et vos tarifs, puis un essai avec vos vraies données.', scan: 'Scannez pour demander votre essai', who: 'JawlaDev', alias: 'Démonstration en un clic : demo / demo', copy: '© 2026 JawlaDev — Tous droits réservés' },
    flap: { h: 'Démarrer en 3 étapes', steps: [['Demandez votre essai', 'Un formulaire sur la page d\'accueil de Siraj, ou la démonstration en un clic.'], ['Nous créons votre école', 'Comptes, groupes et élèves : nous vous guidons au démarrage.'], ['Vous gérez, nous restons à côté', 'Aide intégrée, manuel PDF et support à distance.']], note: 'Formules : mensuelle · annuelle · paiement unique', note2: 'Tarifs communiqués sur demande.' },
    p1: { h: 'Vous reconnaissez-vous ?', items: ['Des cahiers de présence et des feuilles Excel dispersées', 'Des paiements suivis de mémoire, des impayés découverts trop tard', 'Des changements d\'horaire noyés dans les groupes WhatsApp', 'Des parents qui appellent pour savoir « c\'est quand ? »', 'Aucune vue claire sur ce qui est encaissé et ce que gagne chaque professeur'], lead: 'Siraj remplace tout cela par un seul espace.', cap: 'Un calendrier unique pour toute l\'école' },
    p2: { h: 'Tout, de l\'inscription au reçu', feats: [['Calendrier partagé', 'notifications automatiques'], ['Appel en quelques secondes', 'depuis le téléphone'], ['Paiements par session', 'prorata, reçus numérotés, relances'], ['Comptabilité et paie des professeurs', 'calculées pour vous'], ['Espace parent', 'présences, résultats, paiements, messages'], ['Droits par profil', 'directeur, secrétaire, professeur, parent']] },
    p3: { h: 'Pensé pour chacun', roles: [['Directeur', 'pilote l\'école, voit les retards'], ['Secrétaire', 'inscrit et encaisse, avec les droits que vous choisissez'], ['Professeur', 'appel, cours, notes, revenus (même sur plusieurs écoles)'], ['Parent', 'suit tout depuis son téléphone']], lang: 'Français · العربية · English — installable comme une application', cta: 'Essai gratuit · sans engagement', ct: 'Scannez le code au dos' } },
  en: { dir: 'ltr', name: 'en',
    front: { h: 'Running your tutoring school, simple and clear', sub: 'Classes · students · payments · reviews · shared calendar', badge: 'Free trial' },
    back: { h: 'Try Siraj for free', p: 'No commitment. A 15-minute demo on your own groups and rates, then a trial with your real data.', scan: 'Scan to request your trial', who: 'JawlaDev', alias: 'One-click demo: demo / demo', copy: '© 2026 JawlaDev — All rights reserved' },
    flap: { h: 'Get started in 3 steps', steps: [['Request your trial', 'A form on Siraj\'s home page, or the one-click demo.'], ['We set up your school', 'Accounts, groups and students: we guide you at the start.'], ['You manage, we stay beside you', 'Built-in help, PDF manual and remote support.']], note: 'Plans: monthly · yearly · one-off payment', note2: 'Prices on request.' },
    p1: { h: 'Does this sound familiar?', items: ['Attendance notebooks and scattered Excel sheets', 'Payments tracked from memory, unpaid fees found too late', 'Schedule changes lost in chat groups', 'Parents calling to ask “when is the class?”', 'No clear view of what is collected or what each teacher earns'], lead: 'Siraj replaces all of this with a single space.', cap: 'One calendar for the whole school' },
    p2: { h: 'Everything, from enrolment to receipt', feats: [['Shared calendar', 'automatic notifications'], ['Attendance in seconds', 'from the phone'], ['Session-based payments', 'pro rata, numbered receipts, reminders'], ['Accounting and teacher pay', 'calculated for you'], ['Parent space', 'attendance, results, payments, messages'], ['Rights per role', 'director, secretary, teacher, parent']] },
    p3: { h: 'Designed for everyone', roles: [['Director', 'runs the school, sees late payments'], ['Secretary', 'enrols and collects, with the rights you choose'], ['Teacher', 'attendance, lessons, marks, earnings (even across several schools)'], ['Parent', 'follows everything from their phone']], lang: 'Français · العربية · English — installs like an app', cta: 'Free trial · no commitment', ct: 'Scan the code on the back' } },
  ar: { dir: 'rtl', name: 'ar',
    front: { h: 'تسيير مدرسة الدعم الخاصة بكم، بسهولة ووضوح', sub: 'الدروس · التلاميذ · المدفوعات · التقييم · التقويم المشترك', badge: 'تجربة مجانية' },
    back: { h: 'جرّبوا سراج مجاناً', p: 'دون أي التزام. عرض مدته 15 دقيقة على أفواجكم وتعريفاتكم، ثم تجربة ببياناتكم الحقيقية.', scan: 'امسحوا الرمز لطلب تجربتكم', who: 'JawlaDev', alias: 'نسخة تجريبية بنقرة واحدة: demo / demo', copy: '© 2026 JawlaDev — جميع الحقوق محفوظة' },
    flap: { h: 'ابدؤوا في 3 خطوات', steps: [['اطلبوا تجربتكم', 'استمارة في الصفحة الرئيسية لسراج، أو النسخة التجريبية بنقرة واحدة.'], ['ننشئ مدرستكم', 'الحسابات والأفواج والتلاميذ: نرافقكم عند البداية.'], ['أنتم تسيّرون ونبقى بجانبكم', 'مساعدة مدمجة ودليل PDF ودعم عن بعد.']], note: 'الصيغ: شهرية · سنوية · دفعة واحدة', note2: 'التعريفات عند الطلب.' },
    p1: { h: 'هل تعرفون هذا الحال؟', items: ['دفاتر حضور وجداول إكسل مبعثرة', 'مدفوعات تُتابَع بالذاكرة ومتأخرات تُكتشف متأخراً', 'تغييرات المواعيد تضيع في مجموعات واتساب', 'أولياء يتصلون ليسألوا «متى الحصة؟»', 'لا رؤية واضحة لما حُصِّل ولا لما يستحقه كل أستاذ'], lead: 'سراج يعوّض كل ذلك بفضاء واحد.', cap: 'تقويم واحد لكل المدرسة' },
    p2: { h: 'كل شيء، من التسجيل إلى الوصل', feats: [['تقويم مشترك', 'إشعارات تلقائية'], ['تسجيل الحضور في ثوانٍ', 'من الهاتف'], ['مدفوعات بالدورات', 'احتساب نسبي ووصولات مرقَّمة وتذكيرات'], ['المحاسبة وأجور الأساتذة', 'محسوبة لكم'], ['فضاء للأولياء', 'الحضور والنتائج والمدفوعات والرسائل'], ['صلاحيات حسب الصفة', 'المدير والسكرتيرة والأستاذ والوليّ']] },
    p3: { h: 'مصمَّم لكل واحد', roles: [['المدير', 'يقود المدرسة ويرى المتأخرات'], ['السكرتيرة', 'تسجّل وتحصّل بالصلاحيات التي تحددونها'], ['الأستاذ', 'الحضور والدروس والنقاط والمداخيل (حتى في عدة مدارس)'], ['الوليّ', 'يتابع كل شيء من هاتفه']], lang: 'العربية · Français · English — يُثبَّت كتطبيق', cta: 'تجربة مجانية · دون التزام', ct: 'امسحوا الرمز على الظهر' } }
};
const ic = (n) => 'file://' + path.join(ROOT, n); const cap = (l, n) => 'file://' + path.join(__dirname, 'captures', l, n + '.png');
function doc(l) {
  const t = T[l]; const A = t.dir === 'rtl';
  const rows = (arr) => arr.map((x) => `<li><i>✓</i><span><b>${x[0]}</b><br>${x[1]}</span></li>`).join('');
  const outside = `<section class="pg" dir="${t.dir}">
 <div class="pn flap" style="width:97mm"><h2>${t.flap.h}</h2><ol>${t.flap.steps.map((s, i) => `<li><em>${i + 1}</em><span><b>${s[0]}</b><br>${s[1]}</span></li>`).join('')}</ol><div class="note"><b>${t.flap.note}</b><br>${t.flap.note2}</div></div>
 <div class="pn back" style="width:100mm"><div class="bk"><h2>${t.back.h}</h2><p>${t.back.p}</p><div class="qr">${qr}<div>${t.back.scan}</div><small dir="ltr">jawladev.com/#siraj/essai</small></div>
  <div class="who"><b>${t.back.who}</b><br><bdi>${t.back.alias}</bdi><div dir="ltr" class="ct">✉ siraj@jawladev.com<br>jawladev.com/#contact/siraj</div><div class="cr" dir="ltr">${t.back.copy}</div></div></div></div>
 <div class="pn front" style="width:100mm"><img class="lg" src="${ic('icon-512.png')}"><div class="nm">SIRAJ <span>سراج</span></div><h1>${t.front.h}</h1><div class="sub">${t.front.sub}</div>${A ? '' : `<div class="tgar" dir="rtl">${TAG_AR}</div>`}<div class="badge">${t.front.badge}</div></div></section>`;
  const inside = `<section class="pg in" dir="${t.dir}">
 <div class="pn" style="width:100mm"><h2>${t.p1.h}</h2><ul class="pb">${t.p1.items.map((x) => `<li>${x}</li>`).join('')}</ul><p class="lead">${t.p1.lead}</p><img class="shot" src="${cap(l, '11-calendrier-semaine')}"><div class="cp">${t.p1.cap}</div></div>
 <div class="pn" style="width:100mm"><h2>${t.p2.h}</h2><ul class="ft">${rows(t.p2.feats)}</ul><img class="shot" src="${cap(l, '10-accueil')}"></div>
 <div class="pn last" style="width:97mm"><h2>${t.p3.h}</h2><ul class="ro">${t.p3.roles.map((x) => `<li><b>${x[0]}</b> — ${x[1]}</li>`).join('')}</ul><div class="phs"><img src="${cap(l, '90-parent-accueil')}"><img src="${cap(l, '82-prof-revenus')}"></div><div class="lng">${t.p3.lang}</div><div class="cta"><b>${t.p3.cta}</b><br>${t.p3.ct}</div></div></section>`;
  return outside + inside;
}
const css = `@page{size:297mm 210mm;margin:0}*{box-sizing:border-box}body{margin:0;font-family:'Noto Sans','Noto Sans Arabic','Segoe UI',Arial,sans-serif;color:#1b2233}
.pg{width:297mm;height:210mm;display:flex;page-break-after:always;overflow:hidden}.pn{height:210mm;padding:10mm 8mm;position:relative;overflow:hidden;background:#F5F1E6}
h1,h2{color:#0E1B40;margin:0}h2{font-size:18pt;line-height:1.25;margin-bottom:7mm}ul,ol{list-style:none;margin:0;padding:0}
li{display:flex;gap:3.5mm;font-size:10.6pt;line-height:1.45;color:#4a5164;margin:0 0 5mm}li b{color:#0E1B40;font-size:11.6pt}
li i,li em{flex:none;width:7.4mm;height:7.4mm;border-radius:50%;background:#E8B84A;color:#0E1B40;font-style:normal;font-weight:800;font-size:8.5pt;display:grid;place-items:center;margin-top:.5mm}
.front{background:linear-gradient(165deg,#0E1B40,#1F3470);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:12mm 9mm}
.front .lg{width:36mm;height:36mm;border-radius:8mm;margin-bottom:6mm}.nm{font-size:30pt;font-weight:800;color:#E8B84A;letter-spacing:.05em;line-height:1.1;margin-bottom:6mm}.front h1{color:#fff;font-size:18pt;line-height:1.3;margin-bottom:4mm}
.sub{font-size:10pt;color:#CADCFC;margin-bottom:6mm}.tgar{font-size:9pt;line-height:1.55;color:#E8B84A;opacity:.95}.badge{margin-top:10mm;background:#E8B84A;color:#0E1B40;font-weight:800;font-size:14pt;padding:3mm 9mm;border-radius:20mm}
.back{background:#0E1B40;color:#fff;display:flex;align-items:center}.bk{width:100%;text-align:center}.back h2{color:#E8B84A;font-size:17pt}.back p{font-size:10.6pt;line-height:1.5;color:#CADCFC;margin:0 0 6mm}
.qr{background:#fff;color:#0E1B40;border-radius:4mm;padding:3.5mm;width:46mm;margin:0 auto 7mm;font-size:8pt;font-weight:700;line-height:1.3}.qr svg{width:38mm;height:38mm;display:block;margin:0 auto 2mm}.qr small{font-size:6.4pt;font-weight:600;color:#4a5164}
.cr{margin-top:5mm;font-size:7.5pt;color:#9FB4FF}.who{font-size:11pt;line-height:1.5}.ct{margin-top:3mm;font-size:10pt}.flap{background:#fff}.flap li{align-items:flex-start}.note{margin-top:10mm;background:#F5F1E6;border-radius:3mm;padding:5mm;font-size:10.5pt;color:#4a5164;line-height:1.5}.note b{color:#0E1B40}
.in .pn{background:#F5F1E6}.in .pn:nth-child(2){background:#fff}.pb li{display:block;position:relative;padding-inline-start:5.5mm;margin-bottom:4mm}.pb li:before{content:'';position:absolute;inset-inline-start:0;top:2.2mm;width:2mm;height:2mm;border-radius:50%;background:#C9962B}
.lead{font-size:12.5pt;font-weight:700;color:#0E1B40;margin:7mm 0 7mm}.shot{width:100%;border:.4mm solid #d9d3c0;border-radius:2mm;box-shadow:0 1mm 3mm rgba(0,0,0,.2)}.cp{font-size:8.6pt;color:#6B7385;text-align:center;margin-top:1.5mm}
.in .pn:nth-child(2) .shot{margin-top:3mm}.ro li{display:block;font-size:10.6pt;margin-bottom:4.4mm}.phs{display:flex;gap:3mm;justify-content:center;margin:6mm 0}.phs img{width:40mm;border:1.2mm solid #0E1B40;border-radius:4mm;box-shadow:0 1mm 3mm rgba(0,0,0,.25)}
.lng{font-size:9.6pt;text-align:center;color:#4a5164;margin-bottom:4mm}.cta{background:#0E1B40;color:#fff;border-radius:3mm;text-align:center;padding:4mm;font-size:10pt}.cta b{color:#E8B84A;font-size:13pt}`;
(async () => {
  const b = await chromium.launch();
  for (const l of ['fr', 'en', 'ar']) {
    const f = path.join(__dirname, '.depliant-' + l + '.html'); fs.writeFileSync(f, `<!DOCTYPE html><html lang="${l}"><head><meta charset="utf-8"><style>${css}</style></head><body>${doc(l)}</body></html>`);
    const p = await b.newPage({ viewport: { width: 1123, height: 794 }, deviceScaleFactor: 1.5 }); await p.goto('file://' + f); await p.waitForTimeout(600);
    await p.pdf({ path: path.join(__dirname, 'Siraj-depliant-' + l + '.pdf'), width: '297mm', height: '210mm', printBackground: true });
    const secs = await p.$$('.pg'); for (let i = 0; i < secs.length; i++) await secs[i].screenshot({ path: path.join(__dirname, 'Siraj-depliant-' + l + '-' + ['exterieur', 'interieur'][i] + '.png') });
    fs.unlinkSync(f); await p.close();
  }
  await b.close(); console.log('Siraj-depliant-fr.pdf, -en.pdf et -ar.pdf');
})();
