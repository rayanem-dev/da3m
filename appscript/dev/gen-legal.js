// Génère, depuis legal/conditions.json (source unique), l'écran d'acceptation de l'application (appscript/Legal.html)
// et la page publique conditions.html (publiée avec la page d'accueil). Usage : node dev/gen-legal.js
const fs = require('fs'); const path = require('path');
const SRC = path.join(__dirname, '..', '..', 'legal', 'conditions.json');
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
function source() { return JSON.parse(fs.readFileSync(SRC, 'utf8')); }
function legalHtml(d) { return '<script>window.LEGAL = ' + JSON.stringify({ version: d.version, labels: d.labels, docs: d.docs }).replace(/</g, '\\u003c') + ';</script>\n'; }
function publicPage(d) {
  const names = { ecole: { fr: 'École (directeur)', ar: 'المدرسة (المدير)', en: 'School (director)' }, utilisateur: { fr: 'Professeurs et personnel', ar: 'الأساتذة والموظفون', en: 'Teachers and staff' }, parent: { fr: 'Parents et élèves', ar: 'الأولياء والتلاميذ', en: 'Parents and students' } };
  const sections = ['fr', 'ar', 'en'].map((l) => `<section data-l="${l}"${l === 'fr' ? '' : ' hidden'}${l === 'ar' ? ' dir="rtl"' : ''}>
<h1>${esc(d.labels[l].titre)} — Siraj</h1><p class="v">${esc(d.labels[l].version)} ${esc(d.version)}</p>
${Object.keys(d.docs).map((k) => `<details><summary>${esc(names[k][l])}</summary><h2>${esc(d.docs[k][l].titre)}</h2><ol>${d.docs[k][l].sections.map((s) => `<li><b>${esc(s[0])}.</b> ${esc(s[1])}</li>`).join('')}</ol></details>`).join('\n')}
</section>`).join('\n');
  return `<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Siraj — Conditions d'utilisation</title>
<link rel="icon" type="image/png" href="favicon-32.png">
<!-- Fichier généré par appscript/dev/gen-legal.js depuis legal/conditions.json : ne pas modifier à la main. -->
<style>
body{font:16px/1.7 system-ui,'Segoe UI','Noto Sans Arabic',sans-serif;max-width:760px;margin:0 auto;padding:24px 16px 60px;color:#1b2233;background:#F5F1E6}
h1{color:#0E1B40}h2{margin:.6em 0;color:#1F3470;font-size:1.1rem}a{color:#1F3470}.v{color:#6b7385;font-size:.85rem;margin-top:-10px}
.top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px;flex-wrap:wrap}.back{padding:6px 14px;border:1px solid #d9d3c0;border-radius:16px;text-decoration:none;font-size:.9rem;background:#fff;font-weight:600}
.langs{display:flex;gap:8px}.langs a{padding:4px 12px;border:1px solid #d9d3c0;border-radius:16px;text-decoration:none;font-size:.85rem;background:#fff}.langs a.on{background:#1F3470;color:#fff;border-color:#1F3470}
details{background:#fff;border-radius:14px;padding:10px 16px;margin:10px 0;box-shadow:0 1px 3px rgba(0,0,0,.08)}summary{cursor:pointer;font-weight:700;padding:6px 0}li{margin:.5em 0}section[hidden]{display:none}
@media (prefers-color-scheme:dark){body{background:#0b1020;color:#e9ecf5}h1{color:#E8B84A}h2{color:#9fb4ff}a{color:#E8B84A}.langs a,.back,details{background:#151c33;border-color:#263055}.langs a.on{background:#E8B84A;color:#3a2a05;border-color:#E8B84A}}
</style></head>
<body>
<div class="top"><a href="./" id="back" class="back">← Retour</a><div class="langs"><a href="#" data-l="fr">Français</a><a href="#" data-l="ar">العربية</a><a href="#" data-l="en">English</a></div></div>
${sections}
<p><small>© 2026 <a href="https://rayanem-dev.github.io/JawlaDev/" target="_blank" rel="noopener">JawlaDev</a> — Tous droits réservés. · <a href="confidentialite.html" id="priv">Confidentialité</a></small></p>
<script>
(function () {
  var q = (/[?&]l=(fr|ar|en)\\b/.exec(location.search) || [])[1]; var saved = ''; try { saved = localStorage.getItem('d3-lang') || ''; } catch (e) { /* ignore */ }
  var dev = (navigator.language || 'fr').slice(0, 2); var lang = q || (/^(fr|ar|en)$/.test(saved) ? saved : (/^(ar|en)$/.test(dev) ? dev : 'fr'));
  function show(l) {
    document.documentElement.lang = l; document.documentElement.dir = l === 'ar' ? 'rtl' : 'ltr';
    document.querySelectorAll('section').forEach(function (s) { s.hidden = s.getAttribute('data-l') !== l; });
    document.querySelectorAll('.langs a').forEach(function (a) { a.classList.toggle('on', a.getAttribute('data-l') === l); });
    document.getElementById('back').textContent = ({ fr: '← Retour', ar: 'رجوع →', en: '← Back' })[l];
    document.getElementById('priv').textContent = ({ fr: 'Confidentialité', ar: 'الخصوصية', en: 'Privacy' })[l];
    document.title = 'سراج — ' + ({ fr: "Conditions d'utilisation", ar: 'شروط الاستعمال', en: 'Terms of use' })[l];
  }
  document.querySelectorAll('.langs a').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); var l = a.getAttribute('data-l'); try { localStorage.setItem('d3-lang', l); } catch (x) { /* ignore */ } show(l); }); });
  document.getElementById('back').addEventListener('click', function (e) { e.preventDefault(); if (window.opener) { window.close(); } else if (history.length > 1) { history.back(); } else { location.href = './'; } setTimeout(function () { if (!window.closed) location.href = './'; }, 400); });
  show(lang);
})();
</script>
</body></html>
`;
}
if (require.main === module) {
  const d = source();
  fs.writeFileSync(path.join(__dirname, '..', 'Legal.html'), legalHtml(d)); fs.writeFileSync(path.join(__dirname, '..', '..', 'conditions.html'), publicPage(d));
  console.log('Legal.html et conditions.html générés (version ' + d.version + ')');
}
module.exports = { source, legalHtml, publicPage };
