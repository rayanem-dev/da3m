const test = require('node:test');
const assert = require('node:assert');
const { loadApp } = require('./load');
const { seed, ok } = require('./seed');

const fresh = () => { const app = loadApp(); app.env.clock = '2026-10-06T10:00:00Z'; const s = seed(app); return { app, s }; };
const fail = (r, re) => { assert.strictEqual(r.ok, false, 'devait échouer'); if (re) assert.match(r.error, re); return r; };
const login = (app, id, pw) => { const t = ok(app.call(null, 'login', id, pw, 'AMAL')).token; app.call(t, 'cguAccept'); return t; };
const TODAY = '2026-10-06';
const pay = (app, tok, eleve, montant, mode) => ok(app.call(tok, 'pay', { eleve_id: eleve.id, montant, mode: mode || 'especes', date: TODAY }));

test('caisse personnelle : la secrétaire ne voit que ses propres encaissements du jour', () => {
  const { app, s } = fresh(); const lina = login(app, 'lina@amal.dz', 'demo1234');
  pay(app, lina, s.eleves.Yacine, 2000, 'especes'); pay(app, lina, s.eleves.Sofiane, 1000, 'ccp'); pay(app, s.admin, s.eleves.Meriem, 4000, 'especes');
  const c = ok(app.call(lina, 'maCaisse')); assert.strictEqual(c.encaisse, 3000); assert.strictEqual(c.nb, 2); assert.strictEqual(c.especes, 2000); assert.strictEqual(c.cloture, null);
  const d = ok(app.call(lina, 'dashboard')); assert.strictEqual(d.ma_caisse.encaisse, 3000); assert.strictEqual(d.finance, undefined, 'pas de santé financière sans le droit compta');
  fail(app.call(lina, 'journal', TODAY), /Accès refusé|droit/i);
});

test('clôture de caisse : écart signalé à la direction, une seule clôture par jour', () => {
  const { app, s } = fresh(); const lina = login(app, 'lina@amal.dz', 'demo1234'); pay(app, lina, s.eleves.Yacine, 2000, 'especes');
  const n0 = ok(app.call(s.admin, 'notifs')).liste.length; const r = ok(app.call(lina, 'clotureCaisse', { compte: 1800, note: 'monnaie rendue' }));
  assert.deepStrictEqual([r.attendu, r.compte, r.ecart], [2000, 1800, -200]);
  const notifs = ok(app.call(s.admin, 'notifs')).liste; assert.ok(notifs.length > n0 && notifs.some((x) => x.type === 'cloture_ecart' && /1\s?800/.test(x.corps)));
  fail(app.call(lina, 'clotureCaisse', { compte: 2000 }), /déjà clôturée/);
  const cl = ok(app.call(s.admin, 'clotures', TODAY)); assert.strictEqual(cl.length, 1); assert.strictEqual(cl[0].ecart, -200);
  assert.strictEqual(ok(app.call(lina, 'maCaisse')).cloture.ecart, -200);
});

test('dérogation : seule la direction annule un paiement, la secrétaire fait une demande motivée', () => {
  const { app, s } = fresh(); const lina = login(app, 'lina@amal.dz', 'demo1234'); const p = pay(app, lina, s.eleves.Yacine, 2000);
  const pid = (p.paiement || p.payment || p).id || p.id;
  fail(app.call(lina, 'payCancel', pid, 'erreur'), /Dérogation de la direction requise/);
  fail(app.call(lina, 'payCancelRequest', { paiement_id: pid, motif: 'ok' }), /5 caractères/);
  const dem = ok(app.call(lina, 'payCancelRequest', { paiement_id: pid, motif: 'Montant saisi en double' })); assert.strictEqual(dem.statut, 'attente');
  fail(app.call(lina, 'payCancelRequest', { paiement_id: pid, motif: 'Montant saisi en double' }), /déjà en attente/);
  assert.strictEqual(ok(app.call(s.admin, 'dashboard')).derogations_en_attente, 1);
  fail(app.call(lina, 'derogationRepondre', dem.id, true, ''), /Accès refusé/);
  const refus = ok(app.call(s.admin, 'derogationRepondre', dem.id, false, 'Vérifiez le reçu')); assert.strictEqual(refus.statut, 'refusee');
  assert.strictEqual(ok(app.call(lina, 'maCaisse')).encaisse, 2000, 'refus : le paiement reste');
  const dem2 = ok(app.call(lina, 'payCancelRequest', { paiement_id: pid, motif: 'Parent revenu reprendre son argent' }));
  ok(app.call(s.admin, 'derogationRepondre', dem2.id, true, 'Accordé'));
  assert.strictEqual(ok(app.call(lina, 'maCaisse')).encaisse, 0, 'accord : paiement annulé'); fail(app.call(s.admin, 'derogationRepondre', dem2.id, true, ''), /déjà traitée/);
  const mine = ok(app.call(lina, 'derogations')); assert.deepStrictEqual(mine.map((d) => d.statut).sort(), ['accordee', 'refusee']);
  const notifs = ok(app.call(lina, 'notifs')).liste; assert.ok(notifs.some((x) => x.type === 'derogation_reponse'));
});

test('journal de caisse, état de période, santé financière', () => {
  const { app, s } = fresh(); const lina = login(app, 'lina@amal.dz', 'demo1234');
  pay(app, lina, s.eleves.Yacine, 2000, 'especes'); pay(app, s.admin, s.eleves.Meriem, 4000, 'virement'); ok(app.call(s.admin, 'depenseSave', { libelle: 'Marqueurs', categorie: 'Matériel', montant: 500, date: TODAY }));
  const j = ok(app.call(s.admin, 'journal', TODAY)); assert.strictEqual(j.encaisse, 6000); assert.strictEqual(j.sorties, 500); assert.strictEqual(j.solde, 5500); assert.strictEqual(j.solde_especes, 1500);
  assert.deepStrictEqual(j.par_encaisseur.map((x) => [x.nom, x.total]), [['Mme Benali', 4000], ['Lina Secrétaire', 2000]]); assert.strictEqual(j.par_depenseur[0].nom, 'Mme Benali');
  const e = ok(app.call(s.admin, 'etatPeriode', '2026-10-01', TODAY)); assert.strictEqual(e.encaisse, 6000); assert.strictEqual(e.resultat, 5500); assert.strictEqual(e.depenses_par_categorie[0].categorie, 'Matériel');
  fail(app.call(s.admin, 'etatPeriode', '2020-01-01', TODAY), /trop longue/);
  const f = ok(app.call(s.admin, 'dashboard')).finance; assert.ok(['bon', 'attention', 'critique'].includes(f.niveau)); assert.strictEqual(f.jour.encaisse, 6000); assert.ok(Array.isArray(f.par_jour) && f.par_jour.length >= 6); assert.ok(f.par_groupe.length >= 1);
  assert.strictEqual(ok(app.call(s.admin, 'exportData', 'journal', { date: TODAY })).rows.at(-1)[4], 5500);
});

test('bilan de caisse du soir envoyé à la direction (une fois par jour)', () => {
  const { app, s } = fresh(); const lina = login(app, 'lina@amal.dz', 'demo1234'); pay(app, lina, s.eleves.Yacine, 2000, 'especes');
  app.env.clock = '2026-10-06T19:30:00Z'; app.run("Tenants.use('AMAL')"); app.run('Notify.tick()');
  const n = ok(app.call(s.admin, 'notifs')).liste.filter((x) => x.type === 'bilan_jour'); assert.strictEqual(n.length, 1); assert.match(n[0].corps, /Lina Secrétaire/);
  app.run('Notify.tick()'); assert.strictEqual(ok(app.call(s.admin, 'notifs')).liste.filter((x) => x.type === 'bilan_jour').length, 1);
});
