// naim-kb.json (base de passages de l'assistant Naïm) : générée depuis l'aide, à jour, conforme au contrat, sans contenu interdit.
const test = require('node:test'); const assert = require('node:assert'); const fs = require('fs'); const path = require('path');
const { build, check } = require('./gen-naim-kb.js');
const FILE = path.join(__dirname, '..', '..', 'naim-kb.json');
test('naim-kb.json est à jour (version = version.json, contenu = aide) : sinon « cd appscript && node dev/gen-naim-kb.js »', () => {
  assert.strictEqual(fs.readFileSync(FILE, 'utf8'), JSON.stringify(build()) + '\n');
});
test('naim-kb.json respecte le contrat et ne contient rien d\'interdit (éditeur, e-mails, téléphones, GitHub, jetons)', () => {
  const kb = JSON.parse(fs.readFileSync(FILE, 'utf8'));
  assert.deepStrictEqual(check(kb), []); assert.strictEqual(kb.schema, 1); assert.strictEqual(kb.appli, 'siraj');
  assert.ok(Buffer.byteLength(fs.readFileSync(FILE)) < 400 * 1024);
  assert.ok(kb.passages.every((p) => !/^owner/.test(p.id) && ['utilisateur', 'responsable'].includes(p.audience) && /^https:\/\/siraj\.jawladev\.com\//.test(p.url)));
});
