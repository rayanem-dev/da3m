// Kit commercial : manuel d'utilisation PDF (fr / ar / en) avec captures d'écran, à partir de kit/aide.json et kit/captures/<langue>/.
// Usage : node kit/gen-manuel.js [fr ar en]   →   kit/Siraj-manuel-<langue>.pdf   (Playwright / Chromium)
const fs = require('fs'); const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const ROOT = path.join(__dirname, '..'); const AIDE = JSON.parse(fs.readFileSync(path.join(__dirname, 'aide.json'), 'utf8'));
const VERSION = /VERSION: '([\d.]+)'/.exec(fs.readFileSync(path.join(ROOT, 'appscript', 'Config.gs'), 'utf8'))[1];
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const IDX = { fr: 0, ar: 1, en: 2 };
const TXT = {
  fr: { titre: 'Manuel d\'utilisation', sous: 'Gestion des écoles de soutien : cours, élèves, paiements, évaluations, calendrier partagé', ver: 'Version', sommaire: 'Sommaire', intro: 'Avant de commencer',
    introP: ['Siraj réunit en un seul espace la direction, les secrétaires, les professeurs et les parents d\'une école de soutien. Chaque personne se connecte avec son compte et ne voit que ce qui la concerne.',
      'Le vocabulaire est le même partout : une <b>session</b> est un paquet de séances payé d\'un coup ; une <b>séance</b> est un cours ; côté école, les paiements sont des <b>encaissements</b> ; côté parent, on parle de « payé » et de « reste à payer ». La semaine commence le dimanche.',
      'Chaque écran existe en français, en arabe (lecture de droite à gauche) et en anglais, en mode clair ou sombre : boutons en bas à droite. Siraj s\'installe comme une application sur téléphone et ordinateur.',
      'Pour essayer sans rien créer, ouvrez <b>https://siraj.jawladev.com/</b> et cliquez sur « Essayer la démo en un clic » (identifiant <b>demo</b>, mot de passe <b>demo</b>) : une école fictive, remise à zéro chaque nuit.'],
    roles: { admin: 'Directeur et secrétaire', prof: 'Professeur', parent: 'Parent / élève', owner: 'Éditeur (console Siraj)' }, partie: 'Partie', aide: 'Besoin d\'aide ?', aideP: 'Dans l\'application, le bouton « ? » en haut à droite ouvre ces mêmes guides. Pour toute question, contactez votre école ou JawlaDev : siraj@jawladev.com ou https://jawladev.com/#contact/siraj.' },
  ar: { titre: 'دليل الاستخدام', sous: 'تسيير مدارس الدعم: الدروس والتلاميذ والمدفوعات والتقييم والتقويم المشترك', ver: 'الإصدار', sommaire: 'الفهرس', intro: 'قبل البدء',
    introP: ['يجمع سراج في فضاء واحد إدارة مدرسة الدعم والسكرتارية والأساتذة والأولياء. يدخل كل شخص بحسابه ولا يرى إلا ما يخصّه.',
      'المصطلحات موحَّدة: <b>الدورة</b> مجموعة حصص تُدفع دفعة واحدة، و<b>الحصة</b> هي الدرس، وعلى مستوى المدرسة تُسمّى المدفوعات <b>تحصيلات</b>، أما الوليّ فيرى «المدفوع» و«المتبقي». يبدأ الأسبوع يوم الأحد.',
      'كل شاشة متوفرة بالفرنسية والعربية (من اليمين إلى اليسار) والإنجليزية، بوضع فاتح أو داكن: الأزرار أسفل اليمين. يُثبَّت سراج كتطبيق على الهاتف والحاسوب.',
      'للتجربة دون إنشاء أي شيء، افتحوا <b>https://siraj.jawladev.com/</b> واضغطوا «جرّب النسخة التجريبية بنقرة واحدة» (المعرّف <b>demo</b> وكلمة السر <b>demo</b>): مدرسة وهمية تُعاد تهيئتها كل ليلة.'],
    roles: { admin: 'المدير والسكرتيرة', prof: 'الأستاذ', parent: 'الوليّ / التلميذ', owner: 'الناشر (لوحة سراج)' }, partie: 'الجزء', aide: 'تحتاج مساعدة؟', aideP: 'داخل التطبيق، يفتح الزر «؟» أعلى اليمين هذه الأدلة نفسها. لأي سؤال تواصل مع مدرستك أو مع JawlaDev: siraj@jawladev.com أو https://jawladev.com/#contact/siraj.' },
  en: { titre: 'User manual', sous: 'Tutoring school management: classes, students, payments, reviews, shared calendar', ver: 'Version', sommaire: 'Contents', intro: 'Before you start',
    introP: ['Siraj brings the management, secretaries, teachers and parents of a tutoring school into one space. Everyone signs in with their own account and only sees what concerns them.',
      'The vocabulary is the same everywhere: a <b>session</b> is a bundle of classes paid at once; a <b>class</b> is one lesson; on the school side payments are <b>collections</b>; parents see “paid” and “left to pay”. The week starts on Sunday.',
      'Every screen exists in French, Arabic (right to left) and English, in light or dark mode: buttons at the bottom right. Siraj installs like an app on phone and computer.',
      'To try it without creating anything, open <b>https://siraj.jawladev.com/</b> and click “Try the demo in one click” (login <b>demo</b>, password <b>demo</b>): a fictional school, reset every night.'],
    roles: { admin: 'Director and secretary', prof: 'Teacher', parent: 'Parent / student', owner: 'Publisher (Siraj console)' }, partie: 'Part', aide: 'Need help?', aideP: 'In the app, the “?” button at the top right opens these same guides. For any question, contact your school or JawlaDev: siraj@jawladev.com or https://jawladev.com/#contact/siraj.' }
};
function html(lang) {
  const T = TXT[lang]; const i = IDX[lang]; const rtl = lang === 'ar'; const cap = (n) => 'file://' + path.join(__dirname, 'captures', lang, n + '.png');
  const logo = 'file://' + path.join(ROOT, 'siraj-mark.svg'); const word = 'file://' + path.join(ROOT, 'siraj-word.svg');
  const mobile = (n) => /^(8|9)\d-/.test(n);
  const toc = []; let body = '';
  Object.keys(T.roles).forEach((role, ri) => {
    const topics = AIDE.roles[role]; if (!topics) return;
    body += `<section class="part"><div class="partno">${T.partie} ${ri + 1}</div><h1>${esc(T.roles[role])}</h1></section>`; toc.push([T.roles[role], 1]);
    topics.forEach((tp, k) => {
      toc.push([`${ri + 1}.${k + 1}  ${tp.t[i]}`, 2]);
      const imgs = tp.img.filter((n) => fs.existsSync(path.join(__dirname, 'captures', lang, n + '.png')));
      const m = imgs.every(mobile);
      body += `<section class="topic"><h2><span class="n">${ri + 1}.${k + 1}</span> ${esc(tp.t[i])}</h2><ol>${tp.steps.map((s) => `<li>${esc(s[i])}</li>`).join('')}</ol><div class="shots ${m ? 'm' : ''}">${imgs.map((n) => `<figure><img src="${cap(n)}"></figure>`).join('')}</div></section>`;
    });
  });
  return `<!DOCTYPE html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><title>Siraj — ${esc(T.titre)}</title><style>
@page{size:A4;margin:16mm 14mm 18mm}
*{box-sizing:border-box}body{margin:0;font:11pt/1.65 'Noto Sans','Noto Sans Arabic','Segoe UI',Arial,sans-serif;color:#1b2233}
.cover{height:262mm;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;background:linear-gradient(160deg,#0E1B40,#1F3470);color:#fff;margin:-16mm -14mm -18mm;padding:20mm;page-break-after:always;height:297mm}
.cover img.m{width:46mm;margin-bottom:8mm}.cover img.w{width:90mm;margin-bottom:12mm}.cover h1{font-size:30pt;color:#E8B84A;margin:0 0 6mm}.cover p{font-size:13pt;max-width:130mm;opacity:.92}.cover small{margin-top:16mm;opacity:.7}
h1{font-size:22pt;color:#0E1B40;margin:0 0 6mm}h2{font-size:15pt;color:#1F3470;margin:0 0 3mm;break-after:avoid}.n{display:inline-block;background:#E8B84A;color:#0E1B40;border-radius:12px;padding:0 9px;font-size:11pt;margin-inline-end:6px}
.toc{page-break-after:always}.toc div{display:flex;gap:8px;padding:3px 0;border-bottom:1px dotted #cfc9b6}.toc .l1{font-weight:700;margin-top:6mm;color:#0E1B40;border-bottom:2px solid #E8B84A}.toc .l2{padding-inline-start:6mm}
.part{page-break-before:always;page-break-after:always;height:250mm;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center}.part h1{font-size:30pt}.partno{color:#C9962B;font-weight:700;letter-spacing:.1em;text-transform:uppercase;margin-bottom:4mm}
.topic{break-inside:avoid-page;margin:0 0 9mm;padding-bottom:4mm}ol{margin:0 0 4mm;padding-inline-start:6mm}li{margin:2mm 0}
.shots{display:flex;flex-direction:column;gap:4mm;align-items:center}.shots.m{flex-direction:row;flex-wrap:wrap;justify-content:center}figure{margin:0;border:1px solid #d9d3c0;border-radius:8px;overflow:hidden;box-shadow:0 1px 6px rgba(0,0,0,.15)}.shots img{display:block;width:100%}.shots figure{max-width:112mm}.shots.m figure{width:52mm}
.intro p{margin:0 0 4mm}.intro{page-break-after:always}.help{break-inside:avoid;margin-top:10mm;padding:6mm;background:#F5F1E6;border-radius:8px}
</style></head><body>
<div class="cover"><img class="m" src="${logo}"><img class="w" src="${word}"><h1>${esc(T.titre)}</h1><p>${esc(T.sous)}</p><small>${T.ver} ${VERSION} · © 2026 JawlaDev — ${rtl ? 'جميع الحقوق محفوظة' : lang === 'en' ? 'All rights reserved' : 'Tous droits réservés'}</small></div>
<div class="toc"><h1>${T.sommaire}</h1>${toc.map(([x, l]) => `<div class="l${l}">${esc(x)}</div>`).join('')}</div>
<div class="intro"><h1>${T.intro}</h1>${T.introP.map((p) => `<p>${p}</p>`).join('')}</div>
${body}
<div class="help"><h2>${T.aide}</h2><p>${esc(T.aideP)}</p></div>
</body></html>`;
}
(async () => {
  const langs = process.argv.slice(2).length ? process.argv.slice(2) : ['fr', 'ar', 'en']; const b = await chromium.launch();
  for (const l of langs) {
    const f = path.join(__dirname, '.manuel-' + l + '.html'); fs.writeFileSync(f, html(l)); const p = await b.newPage();
    await p.goto('file://' + f); await p.waitForTimeout(500);
    await p.pdf({ path: path.join(__dirname, 'Siraj-manuel-' + l + '.pdf'), format: 'A4', printBackground: true, displayHeaderFooter: true, headerTemplate: '<span></span>', footerTemplate: '<div style="font-size:8px;width:100%;text-align:center;color:#888">Siraj — <span class="pageNumber"></span> / <span class="totalPages"></span></div>', margin: { top: '16mm', bottom: '18mm', left: '14mm', right: '14mm' } });
    fs.unlinkSync(f); console.log('Siraj-manuel-' + l + '.pdf');
  }
  await b.close();
})();
