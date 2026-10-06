const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs'); const path = require('path');
const { extract } = require('./i18n-extract');
const { build } = require('./gen-i18n');

const placeholders = (s) => (String(s).match(/\{\w+\}/g) || []).sort().join(',');

test('toutes les phrases de l’interface sont traduites (arabe et anglais) avec les mêmes variables', () => {
  const d = build(); const missing = [];
  for (const s of extract()) {
    if (!d.ar[s] || !d.en[s]) { missing.push(s); continue; }
    assert.strictEqual(placeholders(d.ar[s]), placeholders(s), 'variables différentes en arabe : ' + s);
    assert.strictEqual(placeholders(d.en[s]), placeholders(s), 'variables différentes en anglais : ' + s);
  }
  assert.deepStrictEqual(missing, [], 'phrases sans traduction :\n' + missing.join('\n'));
});

test('les messages d’erreur du serveur sont traduits', () => {
  const d = build(); const miss = [];
  for (const f of fs.readdirSync(path.join(__dirname, '..')).filter((x) => x.endsWith('.gs'))) {
    const src = fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
    for (const m of src.matchAll(/httpErr_\(\s*('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")\s*[,)]/g)) { const s = m[1].slice(1, -1).replace(/\\'/g, "'"); if (!d.ar[s] || !d.en[s]) miss.push(s); }
  }
  assert.deepStrictEqual(miss, []);
});

test('I18n.html est à jour', () => {
  const d = build(); const expected = '<script>window.DICT = ' + JSON.stringify(d).replace(/</g, '\\u003c') + ';</script>\n';
  assert.strictEqual(fs.readFileSync(path.join(__dirname, '..', 'I18n.html'), 'utf8'), expected, 'lancez : node dev/gen-i18n.js');
});
