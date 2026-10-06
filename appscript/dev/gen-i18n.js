// Assemble les traductions (dev/i18n/*.json : [français, arabe, anglais]) en I18n.html (dictionnaire embarqué dans l'interface).
const fs = require('fs'); const path = require('path');
function build() {
  const dir = path.join(__dirname, 'i18n'); const ar = {}; const en = {};
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.json')).sort()) for (const [fr, a, e] of JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8'))) { ar[fr] = a; en[fr] = e; }
  return { ar, en };
}
if (require.main === module) {
  const d = build(); const out = '<script>window.DICT = ' + JSON.stringify(d).replace(/</g, '\\u003c') + ';</script>\n';
  fs.writeFileSync(path.join(__dirname, '..', 'I18n.html'), out); console.log('I18n.html :', Object.keys(d.ar).length, 'phrases');
}
module.exports = { build };
