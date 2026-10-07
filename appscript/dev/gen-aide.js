// Génère appscript/Aide.html (guides de l'aide intégrée) depuis kit/aide.json (source unique, aussi utilisée pour le manuel PDF). Usage : node dev/gen-aide.js
const fs = require('fs'); const path = require('path');
const SRC = path.join(__dirname, '..', '..', 'kit', 'aide.json');
function source() { return JSON.parse(fs.readFileSync(SRC, 'utf8')); }
function aideHtml(d) {
  for (const [role, topics] of Object.entries(d.roles)) for (const tp of topics) for (const x of [tp.t, ...tp.steps]) if (!Array.isArray(x) || x.length !== 3 || x.some((s) => !String(s).trim())) throw new Error('Triplet [fr, ar, en] incomplet : ' + role + '/' + tp.id);
  return '<script>window.AIDE = ' + JSON.stringify({ roles: d.roles }).replace(/</g, '\\u003c') + ';</script>\n';
}
if (require.main === module) { fs.writeFileSync(path.join(__dirname, '..', 'Aide.html'), aideHtml(source())); console.log('Aide.html généré'); }
module.exports = { source, aideHtml };
