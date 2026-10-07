// Extrait toutes les phrases françaises passées à t('…') / tr('…') dans l'interface (pour le dictionnaire AR / EN).
const fs = require('fs'); const path = require('path');
const FILES = ['App', 'ViewsHome', 'ViewsPeople', 'ViewsMoney', 'ViewsComm', 'ViewsOwner', 'ViewsHelp', 'ViewsOutput', 'ViewsFinance'];
function extract() {
  const out = new Set();
  for (const f of FILES) {
    const src = fs.readFileSync(path.join(__dirname, '..', f + '.html'), 'utf8');
    const re = /\b(?:t|tr|_)\(\s*('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")/g; let m;
    while ((m = re.exec(src))) { const raw = m[1]; const body = raw.slice(1, -1); const s = body.replace(/\\'/g, "'").replace(/\\"/g, '"').replace(/\\u00a0/g, ' ').replace(/\\n/g, '\n'); if (/[A-Za-zÀ-ÿ]/.test(s)) out.add(s); }
  }
  // libellés de navigation / tableaux de constantes (non appelés via t( directement)
  return [...out];
}
if (require.main === module) { const a = extract(); console.log(a.length); fs.writeFileSync(process.argv[2] || '/tmp/phrases.json', JSON.stringify(a, null, 1)); }
module.exports = { extract };
