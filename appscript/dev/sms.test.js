const test = require('node:test');
const assert = require('node:assert');
const { loadApp } = require('./load');
const { seed, ok } = require('./seed');

const fresh = () => { const app = loadApp(); app.env.clock = '2026-10-06T10:00:00Z'; const s = seed(app); return { app, s }; };
const fail = (r, re) => { assert.strictEqual(r.ok, false, 'devait échouer'); if (re) assert.match(r.error, re); return r; };
const login = (app, id, pw) => { const t = ok(app.call(null, 'login', id, pw, 'AMAL')).token; app.call(t, 'cguAccept'); return t; };
const URL = 'https://api.sms-gate.app/3rdparty/v1/message';
const sms = (app) => app.env.fetchCalls.filter((c) => c.url === URL);
const conf = (app, s, extra) => ok(app.call(s.admin, 'paramsSet', Object.assign({ sms_actif: '1', sms_url: URL, sms_user: 'ecole', sms_pass: 'secret99', sms_types: 'paiement_recu,rappel_1h' }, extra || {})));
const pay = (app, s) => ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 1000, mode: 'especes', date: '2026-10-06' }));

test('SMS désactivé par défaut : aucun appel à la passerelle', () => {
  const { app, s } = fresh(); pay(app, s);
  assert.strictEqual(sms(app).length, 0);
  assert.strictEqual(ok(app.call(s.admin, 'smsStatus')).configure, false);
});

test('réglages : le mot de passe de la passerelle ne ressort jamais, adresse https publique exigée', () => {
  const { app, s } = fresh(); const p = conf(app, s);
  assert.strictEqual(p.sms_pass, undefined); assert.strictEqual(p.sms_pass_defini, '1');
  assert.strictEqual(JSON.stringify(ok(app.call(s.admin, 'boot'))).includes('secret99'), false);
  fail(app.call(s.admin, 'paramsSet', { sms_url: 'http://api.sms-gate.app/x' }), /https/);
  fail(app.call(s.admin, 'paramsSet', { sms_url: 'https://192.168.1.20:8080/message' }), /https/);
  fail(app.call(s.admin, 'paramsSet', { sms_url: 'https://localhost/message' }), /https/);
  const p2 = ok(app.call(s.admin, 'paramsSet', { sms_pass: '' })); assert.strictEqual(p2.sms_pass_defini, '1'); // champ vide = on garde le secret
  fail(app.call(s.prof || login(app, 'karim@amal.dz', 'demo1234'), 'paramsSet', { sms_actif: '1' }), /Accès refusé/);
});

test('chaque personne choisit son canal : SMS seulement si type coché ET canal SMS choisi', () => {
  const { app, s } = fresh(); conf(app, s);
  pay(app, s); assert.strictEqual(sms(app).length, 0, 'le parent n\'a pas choisi le SMS');
  const amina = login(app, 'amina@famille.dz', 'demo1234');
  ok(app.call(amina, 'profileUpdate', { canaux: ['email', 'sms'] }));
  pay(app, s);
  const c = sms(app); assert.strictEqual(c.length, 1);
  const body = JSON.parse(c[0].opts.payload);
  assert.deepStrictEqual(body.phoneNumbers, ['+213770100001']); assert.match(body.message, /Paiement reçu/); assert.match(body.message, /École Al Amal/);
  assert.strictEqual(c[0].opts.headers.Authorization, 'Basic ' + Buffer.from('ecole:secret99').toString('base64'));
  ok(app.call(s.admin, 'annonceCreate', { titre: 'Test', texte: 'x', cible: { tous: true } }));
  assert.strictEqual(sms(app).length, 1, 'type « annonce » non coché : pas de SMS');
  ok(app.call(amina, 'profileUpdate', { canaux: [] })); pay(app, s);
  assert.strictEqual(sms(app).length, 1, 'canal retiré : plus de SMS (ni e-mail)');
});

test('e-mail : le choix « sans e-mail » est respecté', () => {
  const { app, s } = fresh(); const n0 = app.env.mails.length;
  const farid = login(app, 'farid@famille.dz', 'demo1234'); ok(app.call(farid, 'profileUpdate', { canaux: [] }));
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Sofiane.id, montant: 500, mode: 'especes', date: '2026-10-06' }));
  assert.strictEqual(app.env.mails.slice(n0).filter((m) => m.to === 'farid@famille.dz').length, 0);
});

test('invitation par SMS : décision du directeur, message avec le mot de passe provisoire', () => {
  const { app, s } = fresh(); conf(app, s, { sms_types: 'invitation' });
  const r = ok(app.call(s.admin, 'userCreate', { role: 'prof', nom: 'Prof Nouveau', tel: '0661999888', password: '' }));
  assert.strictEqual(r.sms_envoye, true);
  const c = sms(app); assert.strictEqual(c.length, 1); assert.match(JSON.parse(c[0].opts.payload).message, /Mot de passe provisoire/);
  conf(app, s, { sms_types: 'paiement_recu' });
  const r2 = ok(app.call(s.admin, 'userCreate', { role: 'prof', nom: 'Prof Deux', tel: '0661999777', password: '' }));
  assert.ok(!r2.sms_envoye); assert.strictEqual(sms(app).length, 1);
});

test('essai d\'envoi, refus de la passerelle, plafond', () => {
  const { app, s } = fresh(); conf(app, s, { sms_plafond: '2' });
  fail(app.call(s.admin, 'smsTest'), /téléphone/);
  ok(app.call(s.admin, 'profileUpdate', { tel: '0555123456' }));
  assert.strictEqual(ok(app.call(s.admin, 'smsTest')).ok, true);
  app.env.fetchHandler = (url) => (url === URL ? { code: 500, body: 'erreur' } : null);
  fail(app.call(s.admin, 'smsTest'), /refusé/);
  assert.strictEqual(ok(app.call(s.admin, 'smsStatus')).dernier.ok, false);
  app.env.fetchHandler = null; fail(app.call(s.admin, 'smsTest'), /refusé/); // plafond de 2 envois atteint
});

test('une panne de la passerelle ne bloque jamais l\'action métier', () => {
  const { app, s } = fresh(); conf(app, s); const amina = login(app, 'amina@famille.dz', 'demo1234'); ok(app.call(amina, 'profileUpdate', { canaux: ['sms'] }));
  app.env.fetchHandler = () => { throw new Error('réseau coupé'); };
  const r = pay(app, s); assert.ok(r.recu || r.payment || r);
});
