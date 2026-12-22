// Génère naim-kb.json (racine du site, publié avec la page d'accueil) pour l'assistant Naïm : base de passages GÉNÉRÉE depuis l'aide intégrée
// (kit/aide.json, la même source que l'aide dans l'application et le manuel). Jamais recopiée à la main. Usage : node dev/gen-naim-kb.js
// Contrat : {schema:1, appli:'siraj', version:<= version.json>, passages:[{id, langue, titre 3-120, texte 40-1200, url, audience}]}, max 600 passages / 400 Ko.
// Exclus : le rôle « owner » (console de l'éditeur / compte suprême). Le texte est contrôlé : aucun e-mail, téléphone, adresse GitHub ni jeton.
const fs = require('fs'); const path = require('path');
const ROOT = path.join(__dirname, '..', '..'); const SITE = 'https://siraj.jawladev.com/';
const LANGS = ['fr', 'ar', 'en']; const AUDIENCE = { admin: 'responsable', prof: 'utilisateur', parent: 'utilisateur' }; // owner : jamais
const INTERDIT = /@|github|raw\.githubusercontent|https?:\/\/(?!siraj\.jawladev\.com)|\b0[5-7]\d{8}\b|\+?213\d{8,9}|Bearer |token|jeton|éditeur|console|compte suprême|المحرّر|المحرر|وحدة التحكم|editor|supreme|\/exec\b/i;
function version() { return JSON.parse(fs.readFileSync(path.join(ROOT, 'version.json'), 'utf8')).version; }
function build() {
  const aide = JSON.parse(fs.readFileSync(path.join(ROOT, 'kit', 'aide.json'), 'utf8'));
  const passages = [];
  for (const [role, topics] of Object.entries(aide.roles)) {
    if (!AUDIENCE[role]) continue;
    for (const tp of topics) {
      // Les points de coupure sont décidés sur la plus longue des trois langues : mêmes id dans chaque langue.
      const len = (i) => Math.max(...LANGS.map((_, li) => (tp.steps[i][li].length + 4)));
      const chunks = []; let cur = [], n = 0;
      tp.steps.forEach((_, i) => { if (cur.length && n + len(i) > 900) { chunks.push(cur); cur = []; n = 0; } cur.push(i); n += len(i); }); if (cur.length) chunks.push(cur);
      chunks.forEach((idx, c) => LANGS.forEach((lg, li) => {
        const titre = tp.t[li] + (chunks.length > 1 ? ' (' + (c + 1) + '/' + chunks.length + ')' : '');
        const texte = (idx.length ? idx.map((i) => (i + 1) + '. ' + tp.steps[i][li]).join(' ') : '');
        passages.push({ id: role + '-' + tp.id + (chunks.length > 1 ? '-' + (c + 1) : ''), langue: lg, titre, texte: texte.length < 40 ? tp.t[li] + ' — ' + texte : texte, url: SITE + '#aide-' + tp.id, audience: AUDIENCE[role] });
      }));
    }
  }
  return { schema: 1, appli: 'siraj', version: version(), passages };
}
function check(kb) {
  const err = []; const seen = new Set();
  if (kb.passages.length > 600) err.push('plus de 600 passages');
  for (const p of kb.passages) {
    const k = p.id + '|' + p.langue; if (seen.has(k)) err.push('doublon ' + k); seen.add(k);
    if (p.titre.length < 3 || p.titre.length > 120) err.push('titre hors limites : ' + p.id);
    if (p.texte.length < 40 || p.texte.length > 1200) err.push('texte hors limites (' + p.texte.length + ') : ' + p.id + ' ' + p.langue);
    if (INTERDIT.test(p.titre + ' ' + p.texte)) err.push('contenu interdit dans ' + p.id + ' ' + p.langue + ' : ' + (INTERDIT.exec(p.titre + ' ' + p.texte) || [])[0]);
  }
  const ids = {}; for (const p of kb.passages) (ids[p.id] = ids[p.id] || new Set()).add(p.langue); for (const [id, s] of Object.entries(ids)) if (s.size !== 3) err.push('id absent d\'une langue : ' + id);
  return err;
}
if (require.main === module) {
  const kb = build(); const err = check(kb); if (err.length) { console.error(err.join('\n')); process.exit(1); }
  const out = JSON.stringify(kb); if (Buffer.byteLength(out) > 400 * 1024) { console.error('plus de 400 Ko'); process.exit(1); }
  fs.writeFileSync(path.join(ROOT, 'naim-kb.json'), out + '\n'); console.log('naim-kb.json : ' + kb.passages.length + ' passages, ' + Buffer.byteLength(out) + ' octets, version ' + kb.version);
}
module.exports = { build, check, version };
