const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs'); const path = require('path'); const vm = require('node:vm'); const os = require('os'); const { spawnSync } = require('child_process');
const { loadApp, DIR } = require('./load');
const { seed, ok, demoActivity } = require('./seed');

const fresh = () => { const app = loadApp(); app.env.clock = '2026-10-06T10:00:00Z'; const s = seed(app); demoActivity(app, s); return { app, s }; };
const fail = (r, re) => { assert.strictEqual(r.ok, false, 'devait échouer'); if (re) assert.match(r.error, re); return r; };
const login = (app, id, pw) => { const t = ok(app.call(null, 'login', id, pw, 'AMAL')).token; app.call(t, 'cguAccept'); return t; };

test('exports Excel : toutes les rubriques, avec en-tête et lignes', () => {
  const { app, s } = fresh(); const mois = '2026-10';
  const cas = [['eleves', {}], ['paiements', {}], ['echeances', { statut: 'impayes' }], ['presences', {}], ['compta', { mois }], ['depenses', { mois }], ['paie', { mois }], ['seances', { du: '2026-10-04', au: '2026-10-10' }], ['groupe', { groupe_id: s.G.maths.id }], ['notes', { groupe_id: s.G.maths.id }]];
  for (const [kind, o] of cas) {
    const r = ok(app.call(s.admin, 'exportData', kind, o)); assert.ok(r.nom.startsWith('Siraj-' + kind), kind); assert.ok(r.rows.length >= 2, kind + ' : au moins un en-tête et une ligne');
    const w = r.rows[0].length; assert.ok(r.rows.every((x) => x.length === w), kind + ' : lignes de même largeur');
  }
  const pa = ok(app.call(s.admin, 'exportData', 'paiements', {})); assert.ok(pa.rows.slice(1).every((x) => typeof x[3] === 'number'), 'montants numériques');
  const co = ok(app.call(s.admin, 'exportData', 'compta', { mois })); assert.ok(co.rows.some((x) => x[0] === 'Résultat'));
});

test('exports : droits et périmètre', () => {
  const { app, s } = fresh(); const parent = login(app, 'amina@famille.dz', 'demo1234'); const prof = login(app, 'karim@amal.dz', 'demo1234'); const lina = login(app, 'lina@amal.dz', 'demo1234');
  fail(app.call(parent, 'exportData', 'eleves', {}), /Accès refusé/); fail(app.call(prof, 'exportData', 'paiements', {}), /Accès refusé/);
  fail(app.call(lina, 'exportData', 'compta', { mois: '2026-10' }), /Accès refusé|droit/i); // la secrétaire n'a pas le droit « compta »
  fail(app.call(s.admin, 'exportData', 'inconnu', {}), /inconnu/);
});

test('fichier .xlsx : archive valide, ouvrable, nombres et textes conservés (RTL)', () => {
  const src = fs.readFileSync(path.join(DIR, 'ViewsOutput.html'), 'utf8').match(/<script>([\s\S]*?)<\/script>/)[1];
  const ctx = vm.createContext({ TextEncoder, console }); vm.runInContext(src.replace(/\nvar PRINT_CSS[\s\S]*?\n\/\/ Construit/, '\n// Construit').split('/* ----- documents ----- */')[0].split('function pnode')[0] + src.slice(src.indexOf('/* ----- export Excel')).replace(/function saveBlob[\s\S]*$/, ''), ctx);
  const rows = [['Nom', 'Montant', 'Note'], ['Ines <&> "Rahmani"', 4500, '=1+1'], ['عربي ١٢٣', 0.5, ''], ['Ligne\nsur deux', 12, 'x']];
  const bytes = Buffer.from(ctx.xlsxBytes(rows, { rtl: true, sheet: 'Test/Feuille' })); const f = path.join(os.tmpdir(), 'siraj-test.xlsx'); fs.writeFileSync(f, bytes);
  const py = spawnSync('python3', ['-I', '-c', "import sys,zipfile\nz=zipfile.ZipFile(sys.argv[1]); assert z.testzip() is None; print(','.join(sorted(z.namelist())))\ntry:\n import openpyxl\n ws=openpyxl.load_workbook(sys.argv[1]).active\n print(ws.title, ws['A2'].value, ws['B2'].value, ws['C2'].value, ws['A3'].value, ws['B3'].value, ws.sheet_view.rightToLeft)\nexcept ImportError:\n print('sans openpyxl')", f], { encoding: 'utf8' });
  assert.strictEqual(py.status, 0, py.stderr); assert.match(py.stdout, /xl\/worksheets\/sheet1\.xml/);
  if (!/sans openpyxl/.test(py.stdout)) assert.match(py.stdout, /Test Feuille Ines <&> "Rahmani" 4500 =1\+1 عربي ١٢٣ 0\.5 True/);
});

test('pied de page : l\'état de la version (✓ / ⚠) est proposé à l\'éditeur même connecté dans une école', () => {
  const { app, s } = fresh();
  assert.strictEqual(ok(app.call(s.owner, 'boot')).editeur, true);
  assert.strictEqual(ok(app.call(s.admin, 'boot')).editeur, false);
  app.env.props.OWNER_EMAILS = 'directeur@amal.dz';
  assert.strictEqual(ok(app.call(s.admin, 'boot')).editeur, true);
  assert.strictEqual(ok(app.call(login(app, 'karim@amal.dz', 'demo1234'), 'boot')).editeur, false);
});
