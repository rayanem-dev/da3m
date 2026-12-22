// Kit commercial : flyer A5 recto / verso, prêt à imprimer : Siraj-flyer.pdf (recto français / verso arabe) et Siraj-flyer-en.pdf (recto anglais / verso arabe), + aperçus PNG. QR code vers https://jawladev.com/#siraj/essai
// Usage : node kit/gen-flyer.js   (captures nécessaires : kit/captures/fr|ar via appscript/dev/kit-shots.js ; Python segno pour le QR)
const fs = require('fs'); const path = require('path'); const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const ROOT = path.join(__dirname, '..'); const SITE = 'https://jawladev.com/#siraj/essai';
const qr = execFileSync('python3', ['-I', '-c', `import segno,io;b=io.BytesIO();segno.make('${SITE}',error='m').save(b,kind='svg',scale=8,border=1,dark='#0E1B40',light='#ffffff',xmldecl=False,svgns=True);import re;s=b.getvalue().decode();w=re.search(r'width="(\\d+)"',s).group(1);print(re.sub(r'width="\\d+" height="\\d+"','viewBox="0 0 '+w+' '+w+'"',s,1))`]).toString();
const T = {
  fr: { dir: 'ltr', tag: 'La gestion de votre école de soutien, simple et claire', h: 'Fini les cahiers, les relances à la main et les parents qui appellent.', pts: [['Calendrier partagé', 'parents et professeurs prévenus automatiquement'], ['Appel en quelques secondes', 'depuis le téléphone'], ['Paiements par session', 'reçus numérotés, relances automatiques'], ['Comptabilité et paie des professeurs', 'calculées pour vous'], ['Espace parent', 'présences, résultats, paiements, messages'], ['Français · العربية · English', 'installable comme une application']],
    cta: 'Essai gratuit', cta2: 'sans engagement — démonstration en un clic : demo / demo', scan: 'Scannez pour demander votre essai', who: 'JawlaDev', img: '90-parent-accueil' },
  en: { dir: 'ltr', tag: 'Running your tutoring school, simple and clear', h: 'No more notebooks, manual reminders or parents calling.', pts: [['Shared calendar', 'parents and teachers notified automatically'], ['Attendance in seconds', 'from the phone'], ['Session-based payments', 'numbered receipts, automatic reminders'], ['Accounting and teacher pay', 'calculated for you'], ['Parent space', 'attendance, results, payments, messages'], ['Français · العربية · English', 'installs like an app']],
    cta: 'Free trial', cta2: 'no commitment — one-click demo: demo / demo', scan: 'Scan to request your trial', who: 'JawlaDev', img: '90-parent-accueil' },
  ar: { dir: 'rtl', tag: 'إدارة ذكية وبسيطة لمدارس الدعم : الدروس، الحصص، التلاميذ، المدفوعات، التقييم، والجداول الزمنية المشتركة', h: 'وداعاً للدفاتر، والتذكيرات اليدوية، واتصالات الأولياء.', pts: [['تقويم مشترك', 'يُبلَّغ الأولياء والأساتذة تلقائياً'], ['تسجيل الحضور في ثوانٍ', 'من الهاتف'], ['مدفوعات بالدورات', 'وصولات مرقَّمة وتذكيرات تلقائية'], ['المحاسبة وأجور الأساتذة', 'محسوبة لكم'], ['فضاء للأولياء', 'الحضور والنتائج والمدفوعات والرسائل'], ['العربية · Français · English', 'يُثبَّت كتطبيق على الهاتف']],
    cta: 'تجربة مجانية', cta2: 'دون التزام — نسخة تجريبية بنقرة واحدة: demo / demo', scan: 'امسحوا الرمز لطلب تجربتكم', who: 'JawlaDev', img: '90-parent-accueil' }
};
const img = (l, n) => 'file://' + path.join(__dirname, 'captures', l, n + '.png'); const logo = 'file://' + path.join(ROOT, 'icon-512.png');
function page(l) {
  const t = T[l]; const a = t.dir === 'rtl' ? 'right' : 'left';
  return `<section class="pg" dir="${t.dir}" lang="${l}">
<header><img class="lg" src="${logo}"><div><div class="nm">SIRAJ <span>سراج</span></div><div class="tg">${t.tag}</div></div></header>
<div class="mid"><div class="txt"><h1>${t.h}</h1><ul>${t.pts.map((p) => `<li><i>✓</i><span><b>${p[0]}</b><br>${p[1]}</span></li>`).join('')}</ul></div>
<div class="ph"><img src="${img(l, t.img)}"></div></div>
<footer><div class="cta"><div class="c1">${t.cta}</div><div class="c2">${t.cta2}</div><div class="who">${t.who}</div><div class="ct" dir="ltr">✉ siraj@jawladev.com<br>jawladev.com/#contact/siraj</div></div>
<div class="qr">${qr}<div>${t.scan}</div><small dir="ltr">jawladev.com/#siraj/essai</small></div></footer><div class="copy" dir="ltr">© 2026 JawlaDev — ${l === 'ar' ? 'جميع الحقوق محفوظة' : l === 'en' ? 'All rights reserved' : 'Tous droits réservés'} · jawladev.com</div></section>`;
}
const html = () => `<!DOCTYPE html><html><head><meta charset="utf-8"><style>
@page{size:148mm 210mm;margin:0}*{box-sizing:border-box}body{margin:0;font-family:'Noto Sans','Noto Sans Arabic','Segoe UI',Arial,sans-serif;color:#1b2233}
.pg{width:148mm;height:210mm;position:relative;overflow:hidden;background:#F5F1E6;page-break-after:always;display:flex;flex-direction:column}
header{background:linear-gradient(160deg,#0E1B40,#1F3470);color:#fff;padding:9mm 9mm 8mm;display:flex;gap:5mm;align-items:center}.lg{width:21mm;height:21mm;border-radius:5mm}
.nm{font-size:25pt;font-weight:800;color:#E8B84A;letter-spacing:.04em;line-height:1.1}.nm span{font-weight:700}.tg{font-size:8.6pt;line-height:1.45;color:#CADCFC;margin-top:1.5mm}
.mid{flex:1;display:flex;gap:4mm;padding:7mm 8mm 3mm;align-items:flex-start}.txt{flex:1}h1{font-size:14.5pt;line-height:1.28;color:#0E1B40;margin:0 0 4mm}
ul{list-style:none;margin:0;padding:0}li{display:flex;gap:3mm;margin:0 0 3.1mm;font-size:8.6pt;line-height:1.38;color:#4a5164}li b{color:#0E1B40;font-size:9.6pt}
li i{flex:none;width:5.6mm;height:5.6mm;border-radius:50%;background:#E8B84A;color:#0E1B40;font-style:normal;font-weight:800;font-size:8pt;display:grid;place-items:center;margin-top:.6mm}
.ph{width:46mm;flex:none;margin-top:2mm}.ph img{width:100%;border-radius:5mm;border:1.6mm solid #0E1B40;box-shadow:0 2mm 5mm rgba(0,0,0,.28)}
footer{background:#0E1B40;color:#fff;padding:6mm 8mm;display:flex;gap:6mm;align-items:center;justify-content:space-between}.cta{flex:1}
.c1{font-size:19pt;font-weight:800;color:#E8B84A;line-height:1.1}.c2{font-size:9pt;margin:1.5mm 0 3mm;color:#CADCFC}.who{font-size:9pt;font-weight:700}.ct{font-size:8.6pt;margin-top:1mm;color:#fff}
.qr{background:#fff;color:#0E1B40;border-radius:3mm;padding:2.5mm;width:34mm;text-align:center;font-size:7pt;font-weight:700;line-height:1.25}.qr svg{width:28mm;height:28mm;display:block;margin:0 auto 1.5mm}.qr small{font-size:5.6pt;font-weight:600;color:#4a5164}
.copy{background:#0E1B40;color:#9FB4FF;font-size:6.4pt;text-align:center;padding:0 0 3mm}</style></head><body>${global.PAGES.map(page).join('')}</body></html>`;
(async () => {
  const b = await chromium.launch();
  for (const [name, pages, prev] of [['Siraj-flyer.pdf', ['fr', 'ar'], ['recto-fr', 'verso-ar']], ['Siraj-flyer-en.pdf', ['en', 'ar'], ['recto-en', 'verso-ar-en']]]) {
    global.PAGES = pages; const f = path.join(__dirname, '.flyer.html'); fs.writeFileSync(f, html()); const p = await b.newPage({ viewport: { width: 560, height: 794 }, deviceScaleFactor: 2 });
    await p.goto('file://' + f); await p.waitForTimeout(600);
    await p.pdf({ path: path.join(__dirname, name), width: '148mm', height: '210mm', printBackground: true });
    const secs = await p.$$('.pg'); for (let i = 0; i < secs.length; i++) await secs[i].screenshot({ path: path.join(__dirname, 'Siraj-flyer-' + prev[i] + '.png') });
    fs.unlinkSync(f); await p.close();
  }
  await b.close(); console.log('Siraj-flyer.pdf, Siraj-flyer-en.pdf + aperçus');
})();
