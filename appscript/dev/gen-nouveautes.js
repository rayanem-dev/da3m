// Génère nouveautes.json (notes de version publiques, lues par la vitrine) depuis nouveautes.src.json.
// À chaque livraison : ajouter EN TÊTE de nouveautes.src.json la version courante (1 ou 2 phrases simples pour un client, en fr / en / ar,
// sans détail technique), puis : node dev/gen-nouveautes.js. Le test « nouveautes.json » échoue si la première version n'est pas CFG.VERSION.
const fs = require('fs'); const path = require('path');
const RACINE = path.join(__dirname, '..', '..');
const cfg = fs.readFileSync(path.join(__dirname, '..', 'Config.gs'), 'utf8'); const VERSION = /VERSION:\s*'([^']+)'/.exec(cfg)[1];
function construire() {
  const src = JSON.parse(fs.readFileSync(path.join(RACINE, 'nouveautes.src.json'), 'utf8')); const vus = new Set();
  const erreurs = [];
  if (!src.length || src[0].version !== VERSION) erreurs.push('la première version de nouveautes.src.json doit être ' + VERSION + ' (trouvé : ' + (src[0] && src[0].version) + ')');
  const versions = src.slice(0, 20).map((v) => {
    const m = /^(\d{4})\.(\d{2})\.(\d{2})\.\d+$/.exec(v.version);
    if (!m) { erreurs.push('version invalide : ' + v.version); return null; }
    if (vus.has(v.version)) erreurs.push('version en double : ' + v.version); vus.add(v.version);
    for (const l of ['fr', 'en', 'ar']) if (!Array.isArray(v[l]) || v[l].length < 1 || v[l].length > 2 || v[l].some((s) => typeof s !== 'string' || !s.trim())) erreurs.push(v.version + ' : « ' + l + ' » doit contenir 1 ou 2 phrases');
    return { version: v.version, date: m[1] + '-' + m[2] + '-' + m[3], fr: v.fr, en: v.en, ar: v.ar };
  }).filter(Boolean);
  return { erreurs, json: JSON.stringify({ versions }, null, 1) + '\n' };
}
if (require.main === module) {
  const r = construire(); if (r.erreurs.length) { console.error(r.erreurs.join('\n')); process.exit(1); }
  fs.writeFileSync(path.join(RACINE, 'nouveautes.json'), r.json); console.log('nouveautes.json : ' + JSON.parse(r.json).versions.length + ' versions, la plus récente ' + VERSION);
}
module.exports = { construire, VERSION };
