const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs'); const path = require('path'); const vm = require('vm');
const DIR = path.join(__dirname, '..');

test('files.json liste exactement les fichiers du projet Apps Script', () => {
  const listed = JSON.parse(fs.readFileSync(path.join(DIR, 'files.json'), 'utf8')).sort();
  const actual = fs.readdirSync(DIR).filter((f) => /\.(gs|html|json)$/.test(f) && f !== 'files.json').sort();
  assert.deepStrictEqual(listed, actual);
});

test('chaque script de l’interface a une syntaxe valide', () => {
  for (const f of fs.readdirSync(DIR).filter((x) => x.endsWith('.html') && x !== 'Index.html' && x !== 'Style.html')) {
    const src = fs.readFileSync(path.join(DIR, f), 'utf8'); const blocks = [...src.matchAll(/<script>([\s\S]*?)<\/script>/g)];
    assert.ok(blocks.length, f + ' : pas de script'); blocks.forEach((m, i) => assert.doesNotThrow(() => new vm.Script(m[1], { filename: f + '#' + i }), f));
  }
});

test('Index.html inclut toutes les pages et les fichiers existent', () => {
  const idx = fs.readFileSync(path.join(DIR, 'Index.html'), 'utf8');
  for (const m of idx.matchAll(/include\('(\w+)'\)/g)) assert.ok(fs.existsSync(path.join(DIR, m[1] + '.html')), m[1]);
});

test('aucun innerHTML avec des données dans l’interface', () => {
  for (const f of fs.readdirSync(DIR).filter((x) => /^(App|Views).*\.html$/.test(x))) assert.doesNotMatch(fs.readFileSync(path.join(DIR, f), 'utf8'), /\.innerHTML\s*=|insertAdjacentHTML/, f);
});

test('toutes les fonctions du dispatcher ont une cible définie et les rôles sont connus', () => {
  const { loadApp } = require('./load'); const app = loadApp();
  const names = app.run('Object.keys(HANDLERS)');
  const roles = app.run('Object.keys(HANDLERS).map(function (k) { return HANDLERS[k].roles || []; })').flat();
  for (const r of new Set(roles)) assert.ok(['owner', 'admin', 'secretaire', 'prof', 'parent'].includes(r), r);
  // chaque appel `call('xxx')` de l'interface existe côté serveur
  const used = new Set();
  for (const f of fs.readdirSync(DIR).filter((x) => /^(App|Views).*\.html$/.test(x))) for (const m of fs.readFileSync(path.join(DIR, f), 'utf8').matchAll(/\bcall\('(\w+)'/g)) used.add(m[1]);
  // fonctions propres à la version PHP / MySQL (sauvegardes, journal d'activité, diagnostic e-mail) : l'interface ne les propose que si le serveur le dit (boot.php) ; elles doivent exister dans php/src/Rpc.php
  const PHP_ONLY = ['activiteList', 'backupState', 'backupCreate', 'backupDownload', 'backupImport', 'backupDelete', 'backupRestore', 'mailDiag', 'mailTest', 'backupSettings', 'schoolBackupState', 'schoolBackupCreate', 'schoolBackupDownload', 'schoolBackupImport', 'schoolBackupDelete', 'schoolBackupRestore', 'schoolBackupWipe'];
  const rpcPhp = fs.readFileSync(path.join(DIR, '..', 'php', 'src', 'Rpc.php'), 'utf8');
  for (const n of PHP_ONLY) assert.match(rpcPhp, new RegExp("'" + n + "' => \\["), n);
  const missing = [...used].filter((u) => !names.includes(u) && !PHP_ONLY.includes(u));
  assert.deepStrictEqual(missing, []);
});

test('version.json (publié avec la page d’accueil) = CFG.VERSION ; basdepage est branché, sans ancien sélecteur', () => {
  const cfg = fs.readFileSync(path.join(DIR, 'Config.gs'), 'utf8'); const v = /VERSION: '([^']+)'/.exec(cfg)[1];
  assert.strictEqual(JSON.parse(fs.readFileSync(path.join(DIR, '..', 'version.json'), 'utf8')).version, v, 'mettre à jour version.json avec CFG.VERSION');
  const app = fs.readFileSync(path.join(DIR, 'App.html'), 'utf8');
  assert.match(app, /BasDePage\.monter/); assert.doesNotMatch(app, /langPicker|modeButton|class: 'powered'/);
  assert.ok(fs.existsSync(path.join(DIR, 'BasDePage.html')));
});

test('conditions d’utilisation : Legal.html et conditions.html sont à jour, version alignée, trois publics × trois langues', () => {
  const { source, legalHtml, publicPage } = require('./gen-legal'); const d = source();
  assert.strictEqual(fs.readFileSync(path.join(DIR, 'Legal.html'), 'utf8'), legalHtml(d), 'lancez : node dev/gen-legal.js');
  assert.strictEqual(fs.readFileSync(path.join(DIR, '..', 'conditions.html'), 'utf8'), publicPage(d), 'lancez : node dev/gen-legal.js');
  assert.match(fs.readFileSync(path.join(DIR, 'Config.gs'), 'utf8'), new RegExp("CGU_VERSION: '" + d.version + "'"));
  for (const k of ['ecole', 'utilisateur', 'parent']) { const n = d.docs[k].fr.sections.length; for (const l of ['fr', 'ar', 'en']) assert.strictEqual(d.docs[k][l].sections.length, n, k + '/' + l); }
  for (const l of ['fr', 'ar', 'en']) for (const k of ['ok_ecole', 'ok_utilisateur', 'ok_parent', 'accepter', 'refuser']) assert.ok(d.labels[l][k], l + k);
});

test('l\'aide intégrée est à jour avec kit/aide.json', () => {
  const { source, aideHtml } = require('./gen-aide');
  assert.strictEqual(fs.readFileSync(path.join(DIR, 'Aide.html'), 'utf8'), aideHtml(source()), 'lancez : node dev/gen-aide.js');
});

test('identité Siraj : logos, icônes et fonds présents ; plus de trace de l’ancien nom dans l’interface', () => {
  for (const f of ['siraj-mark.svg', 'siraj-word.svg', 'bg-left.webp', 'bg-right.webp', 'icon-512.png', 'icon-192.png', 'icon-maskable-512.png', 'apple-touch-icon.png', 'favicon-32.png']) assert.ok(fs.existsSync(path.join(DIR, '..', f)), f);
  assert.ok(fs.existsSync(path.join(DIR, 'Brand.html')));
  const ui = ['App.html', 'ViewsHome.html', 'ViewsPeople.html', 'ViewsMoney.html', 'ViewsComm.html', 'ViewsOwner.html', 'ViewsHelp.html', 'ViewsOutput.html', 'ViewsFinance.html', 'Index.html'].map((f) => fs.readFileSync(path.join(DIR, f), 'utf8')).join('\n');
  assert.doesNotMatch(ui, /da3m(?!-site)/i);
  assert.match(fs.readFileSync(path.join(DIR, '..', 'manifest.json'), 'utf8'), /"name": "Siraj/);
});

test('aucun « <? » littéral dans les fichiers HTML (Apps Script les prend pour des scriptlets), hors inclusions de Index.html', () => {
  for (const f of fs.readdirSync(DIR).filter((x) => x.endsWith('.html'))) {
    const s = fs.readFileSync(path.join(DIR, f), 'utf8').replace(/<\?!= include\('\w+'\); \?>/g, '');
    assert.ok(!s.includes('<?'), f + ' contient « <? »'); assert.ok(!s.includes('?>'), f + ' contient « ?> »');
  }
});

test('nouveautes.json (notes de version publiques) est à jour : première version = CFG.VERSION = version.json', () => {
  const { construire, VERSION } = require('./gen-nouveautes.js'); const r = construire();
  assert.deepStrictEqual(r.erreurs, [], 'compléter nouveautes.src.json puis node dev/gen-nouveautes.js');
  assert.strictEqual(fs.readFileSync(path.join(DIR, '..', 'nouveautes.json'), 'utf8'), r.json, 'nouveautes.json périmé : node dev/gen-nouveautes.js');
  assert.strictEqual(JSON.parse(r.json).versions[0].version, JSON.parse(fs.readFileSync(path.join(DIR, '..', 'version.json'), 'utf8')).version);
});
