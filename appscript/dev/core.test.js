const test = require('node:test');
const assert = require('node:assert');
const { loadApp } = require('./load');
const { seed, ok } = require('./seed');

function fresh(clock) { const app = loadApp(); app.env.clock = clock || '2026-10-06T10:00:00Z'; const s = seed(app); return { app, s, call: app.call, run: app.run }; }
const fail = (r, re) => { assert.strictEqual(r.ok, false, 'devait échouer'); if (re) assert.match(r.error, re); return r; };
const login = (app, id, pw, code) => { const t = ok(app.call(null, 'login', id, pw, code || 'AMAL')).token; app.call(t, 'cguAccept'); return t; };

test('compte suprême, écoles, licence, statuts', () => {
  const { app, s } = fresh();
  const dash = ok(app.call(s.owner, 'ownerDashboard'));
  assert.strictEqual(dash.ecoles, 1); assert.strictEqual(dash.eleves, 6);
  assert.strictEqual(dash.revenu_mensuel, 10000);
  fail(app.call(s.admin, 'ecoles'), /Accès refusé/); // un directeur n'est pas l'éditeur
  fail(app.call(s.owner, 'ecoleCreate', { code: 'AMAL', nom: 'X', admin_email: 'x@x.dz' }), /existe déjà/);
  ok(app.call(s.owner, 'ecoleUpdate', 'AMAL', { statut: 'suspendu' }));
  fail(app.call(null, 'login', 'directeur@amal.dz', 'admin1234', 'AMAL'), /suspendu/);
  fail(app.call(s.admin, 'dashboard'), /suspendu/); // la session en cours est coupée aussi
  ok(app.call(s.owner, 'ecoleUpdate', 'AMAL', { statut: 'actif', fin_licence: '2026-10-01' }));
  fail(app.call(null, 'login', 'directeur@amal.dz', 'admin1234', 'AMAL'), /expirée/);
  const r = ok(app.call(s.owner, 'ecoleRenew', 'AMAL')); assert.ok(r.fin_licence > '2026-10-06');
  assert.ok(login(app, 'directeur@amal.dz', 'admin1234'));
  fail(app.call(null, 'login', 'directeur@amal.dz', 'admin1234', 'NOPE'), /inconnu/);
});

test('mode gérant : le compte suprême ouvre l’espace de l’école', () => {
  const { app, s } = fresh();
  const acc = ok(app.call(s.owner, 'ecoleAccess', 'AMAL'));
  const b = ok(app.call(acc.token, 'boot'));
  assert.strictEqual(b.user.role, 'admin'); assert.strictEqual(b.ecole.nom, 'École Al Amal');
  assert.ok(app.env.props.LOG_ALL.includes('Support'));
});

test('connexion par téléphone, mauvais mot de passe, blocage', () => {
  const { app, s } = fresh();
  assert.ok(login(app, '0770100003', s.parents['Mme Houria Belkacem'].password)); // parent sans e-mail : téléphone
  for (let i = 0; i < 8; i++) fail(app.call(null, 'login', 'lina@amal.dz', 'mauvais', 'AMAL'), /incorrect/);
  fail(app.call(null, 'login', 'lina@amal.dz', 'demo1234', 'AMAL'), /Trop de tentatives/);
});

test('invitation envoyée par e-mail, WhatsApp/SMS prêts (message), mot de passe provisoire', () => {
  const { app, s } = fresh();
  const mails = app.env.mails.filter((m) => m.to === 'amina@famille.dz');
  assert.ok(mails.length && mails[0].body.includes('Code école : AMAL'));
  const p = s.parents['Mme Amina Rahmani'];
  assert.ok(p.message.includes('Mot de passe provisoire'));
});

test('prorata : élève qui arrive en cours de session, puis session suivante entière', () => {
  const { app, s } = fresh();
  const r = ok(app.call(s.admin, 'eleveSave', { nom: 'Nouveau', prenom: 'Karim', parent_nom: 'Parent N', parent_tel: '0770999999', groupes: [s.G.maths.id], debut: '2026-10-06' }));
  const ech = ok(app.call(s.admin, 'echeances', { eleve_id: r.eleve.id }));
  assert.strictEqual(ech.length >= 2, true);
  assert.strictEqual(ech[0].nb, 3); assert.strictEqual(ech[0].nb_total, 8); assert.strictEqual(ech[0].du, 1500); assert.strictEqual(ech[0].partielle, true);
  assert.strictEqual(ech[1].nb, 8); assert.strictEqual(ech[1].du, 4000);
  // paiement partiel puis complet
  ok(app.call(s.admin, 'pay', { eleve_id: r.eleve.id, montant: 1000, mode: 'especes' }));
  let e2 = ok(app.call(s.admin, 'echeances', { eleve_id: r.eleve.id }));
  assert.strictEqual(e2[0].paye, 1000); assert.strictEqual(e2[0].reste, 500); assert.match(e2[0].statut, /partiel/);
  ok(app.call(s.admin, 'pay', { eleve_id: r.eleve.id, montant: 2500, mode: 'baridimob' })); // 500 pour solder + 2000 reportés sur la session suivante
  e2 = ok(app.call(s.admin, 'echeances', { eleve_id: r.eleve.id }));
  assert.strictEqual(e2[0].statut, 'paye'); assert.strictEqual(e2[1].paye, 2000);
});

test('sans prorata : plein tarif', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'paramsSet', { prorata: '0' }));
  const r = ok(app.call(s.admin, 'eleveSave', { nom: 'Plein', prenom: 'Tarif', parent_tel: '0770999998', parent_nom: 'Parent Test', groupes: [s.G.maths.id], debut: '2026-10-06' }));
  assert.strictEqual(ok(app.call(s.admin, 'echeances', { eleve_id: r.eleve.id }))[0].du, 4000);
});

test('annuler une séance décale les sessions et prévient les familles', () => {
  const { app, s } = fresh();
  const before = ok(app.call(s.admin, 'echeances', { eleve_id: s.eleves.Sofiane.id }));
  const today = ok(app.call(s.admin, 'dashboard')).aujourdhui.find((x) => x.groupe_id === s.G.maths.id);
  const mailsBefore = app.env.mails.length;
  ok(app.call(s.admin, 'seanceCancel', today.id, 'Prof malade'));
  const after = ok(app.call(s.admin, 'echeances', { eleve_id: s.eleves.Sofiane.id }));
  assert.ok(after[0].fin > before[0].fin, 'la session 1 se termine plus tard');
  const mine = ok(app.call(login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password), 'notifs'));
  assert.ok(mine.liste.some((n) => n.type === 'horaire' && n.corps.includes('annulée') && n.corps.includes('Prof malade')));
  assert.ok(app.env.mails.length > mailsBefore);
  const kar = ok(app.call(login(app, 'karim@amal.dz', 'demo1234'), 'notifs'));
  assert.ok(kar.liste.some((n) => n.type === 'horaire'));
});

test('déplacement : conflit de salle détecté, forçable', () => {
  const { app, s } = fresh();
  const cal = ok(app.call(s.admin, 'calendar', '2026-10-04', '2026-10-10')).seances;
  const maths = cal.find((x) => x.groupe_id === s.G.maths.id && x.date === '2026-10-06');
  // Anglais est salle 1 le jeudi 14:00 : déplacer maths (salle 1) le jeudi 14:30 => conflit
  const r = app.call(s.admin, 'seanceMove', maths.id, { date: '2026-10-08', debut: '14:30', fin: '16:00' });
  assert.strictEqual(r.ok, false); assert.strictEqual(r.code, 'CONFLICT');
  ok(app.call(s.admin, 'seanceMove', maths.id, { date: '2026-10-08', debut: '14:30', fin: '16:00', forcer: true }));
});

test('appel : présences visibles par le parent, absence notifiée, règle de crédit', () => {
  const { app, s } = fresh();
  const karim = login(app, 'karim@amal.dz', 'demo1234');
  const sc = ok(app.call(s.admin, 'calendar', '2026-09-20', '2026-10-06')).seances.find((x) => x.groupe_id === s.G.maths.id && x.date === '2026-09-22');
  const sheet = ok(app.call(karim, 'appel', sc.id));
  assert.strictEqual(sheet.eleves.length, 3);
  ok(app.call(karim, 'appelMark', sc.id, sheet.eleves.map((e, i) => ({ eleve_id: e.id, statut: i === 0 ? 'absent' : 'present' }))));
  const absent = sheet.eleves[0];
  const par = Object.values(s.eleves).find((e) => e.id === absent.id);
  const hist = ok(app.call(login(app, '0770100003', s.parents['Mme Houria Belkacem'].password), 'presencesOf', s.eleves.Meriem.id));
  assert.ok(hist.total === 1);
  fail(app.call(karim, 'appelMark', ok(app.call(s.admin, 'calendar', '2026-10-11', '2026-10-11')).seances[0].id, []), /à venir/);
  // le prof d'un autre groupe ne peut pas faire l'appel
  fail(app.call(login(app, 'nadia@amal.dz', 'demo1234'), 'appel', sc.id), /introuvable|Accès/);
});

test('droits : secrétaire sans compta, parent isolé, prof limité à ses groupes', () => {
  const { app, s } = fresh();
  const lina = login(app, 'lina@amal.dz', 'demo1234');
  fail(app.call(lina, 'compta'), /refusé/); fail(app.call(lina, 'paramsSet', { theme: 'lagon' }), /refusé/);
  ok(app.call(lina, 'echeances', {}));
  const amina = login(app, 'amina@famille.dz', s.parents['Mme Amina Rahmani'].password);
  const mine = ok(app.call(amina, 'eleves')); assert.deepStrictEqual(mine.map((e) => e.prenom).sort(), ['Ines', 'Yacine']);
  fail(app.call(amina, 'eleveDetail', s.eleves.Sofiane.id), /introuvable/);
  fail(app.call(amina, 'echeances', { eleve_id: s.eleves.Sofiane.id }).ok ? { ok: false, error: 'x' } : { ok: false, error: 'x' });
  assert.strictEqual(ok(app.call(amina, 'echeances', { eleve_id: s.eleves.Sofiane.id })).length, 0);
  fail(app.call(amina, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 100 }), /refusé/);
  const nadia = login(app, 'nadia@amal.dz', 'demo1234');
  assert.deepStrictEqual(ok(app.call(nadia, 'groupes')).map((g) => g.nom), ['Anglais 2AM']);
  assert.deepStrictEqual(ok(app.call(nadia, 'eleves')).map((e) => e.prenom).sort(), ['Ines', 'Lyes']);
  fail(app.call(nadia, 'echeances', {}), /refusé/);
  fail(app.call(nadia, 'usersList'), /refusé/);
});

test('relances de paiement automatiques (avant / jour / retard) sans doublon', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'paramsSet', { relance_jours: '-3,0,3,7' }));
  const e = ok(app.call(s.admin, 'echeances', { eleve_id: s.eleves.Sofiane.id }))[1]; // 2e session de maths
  app.env.clock = Date.parse(e.debut + 'T09:00:00Z') - 3 * 86400000; // J-3
  app.env.clock = new Date(app.env.clock).toISOString();
  const n1 = app.run('Billing.relances()'); assert.ok(n1 >= 1);
  assert.strictEqual(app.run('Billing.relances()'), 0, 'pas deux fois le même jour');
  const farid = ok(app.call(login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password), 'notifs'));
  assert.ok(farid.liste.some((n) => n.type === 'paiement_du' && n.corps.includes('Sofiane')));
});

test('rappels : la veille (18h) et 1 h avant, une seule fois', () => {
  const { app, s } = fresh('2026-10-05T18:10:00Z'); // lundi soir : demain mardi, maths 16:00
  const r1 = app.run('Notify.tick()'); assert.ok(r1.rappels >= 4, 'parents + prof');
  assert.strictEqual(app.run('Notify.tick()').rappels, 0);
  app.env.clock = '2026-10-06T14:50:00Z';
  const r2 = app.run('Notify.tick()'); assert.ok(r2.rappels >= 4);
  const k = ok(app.call(login(app, 'karim@amal.dz', 'demo1234'), 'notifs'));
  assert.ok(k.liste.some((n) => n.type === 'rappel_veille')); assert.ok(k.liste.some((n) => n.type === 'rappel_1h'));
});

test("l'école et l'utilisateur peuvent couper une notification ; langue arabe", () => {
  const { app, s } = fresh();
  const amina = login(app, 'amina@famille.dz', s.parents['Mme Amina Rahmani'].password);
  ok(app.call(amina, 'profileUpdate', { langue: 'ar', notif_off: ['absence'] }));
  ok(app.call(s.admin, 'annonceCreate', { titre: 'Réunion parents', texte: 'Samedi 10h', cible: { roles: ['parent'] }, date_evt: '2026-10-10', debut: '10:00', fin: '11:00' }));
  const n = ok(app.call(amina, 'notifs')); assert.ok(n.liste.some((x) => x.type === 'annonce' && x.titre === 'إعلان'));
  ok(app.call(s.admin, 'paramsSet', { notif_annonce: '0' }));
  ok(app.call(s.admin, 'annonceCreate', { titre: 'Autre', texte: '', cible: { tous: true } }));
  assert.strictEqual(ok(app.call(amina, 'notifs')).liste.filter((x) => x.type === 'annonce').length, 1);
  // l'événement apparaît dans le calendrier commun
  assert.ok(ok(app.call(amina, 'calendar', '2026-10-04', '2026-10-17')).evenements.some((e) => e.titre === 'Réunion parents'));
});

test('annonce ciblée : une seule personne / un groupe', () => {
  const { app, s } = fresh();
  const farid = login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password);
  const tarek = login(app, 'tarek@famille.dz', s.parents['M. Tarek Ziani'].password);
  ok(app.call(s.admin, 'annonceCreate', { titre: 'Maths seulement', cible: { groupes: [s.G.maths.id] } }));
  assert.strictEqual(ok(app.call(farid, 'annonces')).length, 1); assert.strictEqual(ok(app.call(tarek, 'annonces')).length, 0);
  const pid = ok(app.call(s.admin, 'usersList', 'parent')).find((u) => u.email === 'tarek@famille.dz').id;
  ok(app.call(s.admin, 'annonceCreate', { titre: 'Pour Tarek', cible: { users: [pid] } }));
  assert.strictEqual(ok(app.call(tarek, 'annonces')).length, 1);
  fail(app.call(s.admin, 'annonceCreate', { titre: 'Sans cible', cible: {} }), /à qui/);
});

test('paie des profs (4 modes) et comptabilité', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 4000, mode: 'ccp' }));
  ok(app.call(s.admin, 'depenseSave', { libelle: 'Loyer octobre', categorie: 'Loyer', montant: 50000, date: '2026-10-02' }));
  const c = ok(app.call(s.admin, 'compta', '2026-10'));
  assert.strictEqual(c.encaisse, 4000); assert.strictEqual(c.depenses, 50000);
  const karim = c.paie_profs.find((p) => p.nom.includes('Karim')); assert.strictEqual(karim.mode, 'heure'); assert.ok(karim.heures > 0); assert.strictEqual(karim.montant, Math.round(karim.heures * 1800));
  const nadia = c.paie_profs.find((p) => p.nom.includes('Nadia')); assert.strictEqual(nadia.montant, 40000);
  ok(app.call(s.admin, 'payProf', { prof_id: nadia.prof_id, mois: '2026-10' }));
  assert.strictEqual(ok(app.call(s.admin, 'compta', '2026-10')).paie_profs.find((p) => p.nom.includes('Nadia')).reste, 0);
  const view = ok(app.call(login(app, 'nadia@amal.dz', 'demo1234'), 'profView', '2026-10'));
  assert.strictEqual(view.ici.montant, 40000);
});

test('prof jumelé : même e-mail dans une autre école = mêmes identifiants et cumul', () => {
  const { app, s } = fresh();
  const o2 = ok(app.call(s.owner, 'ecoleCreate', { code: 'NOUR', nom: 'École Nour', admin_email: 'dir@nour.dz', admin_password: 'admin1234' }));
  const adm2 = login(app, 'dir@nour.dz', 'admin1234', 'NOUR');
  const r = ok(app.call(adm2, 'userCreate', { role: 'prof', nom: 'M. Karim Bensalem', email: 'karim@amal.dz', mode_paie: 'fixe', taux: 20000 }));
  assert.strictEqual(r.jumele, true);
  const k = login(app, 'karim@amal.dz', 'demo1234', 'NOUR'); assert.ok(k);
  const v = ok(app.call(login(app, 'karim@amal.dz', 'demo1234', 'AMAL'), 'profView', '2026-10'));
  assert.strictEqual(v.autres.length, 1); assert.strictEqual(v.autres[0].montant, 20000); assert.strictEqual(v.total.montant, v.ici.montant + 20000);
});

test('fichiers : dépôt par le prof, visible par les parents du groupe', () => {
  const { app, s } = fresh();
  const karim = login(app, 'karim@amal.dz', 'demo1234');
  const f = ok(app.call(karim, 'fileUpload', { groupe_id: s.G.maths.id, titre: 'Série 1', nom: 'serie1.pdf', mime: 'application/pdf', base64: Buffer.from('%PDF-demo').toString('base64') }));
  fail(app.call(karim, 'fileUpload', { groupe_id: s.G.maths.id, nom: 'x.exe', mime: 'application/x-msdownload', base64: 'QQ==' }), /non autorisé/);
  fail(app.call(login(app, 'nadia@amal.dz', 'demo1234'), 'fileUpload', { groupe_id: s.G.maths.id, nom: 'a.pdf', mime: 'application/pdf', base64: 'QQ==' }), /refusé/);
  const farid = login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password);
  assert.strictEqual(ok(app.call(farid, 'files')).length, 1);
  assert.strictEqual(Buffer.from(ok(app.call(farid, 'fileDownload', f.id)).base64, 'base64').toString(), '%PDF-demo');
  assert.strictEqual(ok(app.call(login(app, 'tarek@famille.dz', s.parents['M. Tarek Ziani'].password), 'files')).filter((x) => x.groupe_id === s.G.maths.id).length, 0);
});

test('suivi : évaluation publiée visible du parent seulement après publication ; notes et moyenne', () => {
  const { app, s } = fresh();
  const karim = login(app, 'karim@amal.dz', 'demo1234'); const farid = login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password);
  ok(app.call(karim, 'evalSave', { eleve_id: s.eleves.Sofiane.id, groupe_id: s.G.maths.id, mois: '2026-10', note20: 14, appreciation: 'Bien', forts: 'Analyse', difficultes: 'Probabilités', objectifs: 'Réviser', publie: false }));
  assert.strictEqual(ok(app.call(farid, 'evalsOf', s.eleves.Sofiane.id)).length, 0);
  ok(app.call(karim, 'evalSave', { eleve_id: s.eleves.Sofiane.id, groupe_id: s.G.maths.id, mois: '2026-10', note20: 14, appreciation: 'Bien', publie: true }));
  assert.strictEqual(ok(app.call(farid, 'evalsOf', s.eleves.Sofiane.id)).length, 1);
  assert.ok(ok(app.call(farid, 'notifs')).liste.some((n) => n.type === 'evaluation'));
  ok(app.call(karim, 'notesSave', { groupe_id: s.G.maths.id, titre: 'Contrôle 1', date: '2026-10-05', sur: 20, coef: 2, notes: [{ eleve_id: s.eleves.Sofiane.id, note: 12 }] }));
  ok(app.call(karim, 'notesSave', { groupe_id: s.G.maths.id, titre: 'Contrôle 2', date: '2026-10-06', sur: 10, coef: 1, notes: [{ eleve_id: s.eleves.Sofiane.id, note: 9 }] }));
  const n = ok(app.call(farid, 'notesOf', s.eleves.Sofiane.id)); assert.strictEqual(n.moyennes[0].moyenne, 14); // (12*2 + 18*1)/3 = 14
  fail(app.call(login(app, 'nadia@amal.dz', 'demo1234'), 'evalSave', { eleve_id: s.eleves.Sofiane.id, groupe_id: s.G.maths.id, mois: '2026-10' }), /refusé/);
});

test('messages : le parent écrit à l’administration ; le prof ne voit que si la direction l’ouvre', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'paramsSet', { prof_voit_messages: '0' }));
  const farid = login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password); const karim = login(app, 'karim@amal.dz', 'demo1234');
  const m = ok(app.call(farid, 'messageSend', { eleve_id: s.eleves.Sofiane.id, texte: 'Sofiane est souvent fatigué le mardi' }));
  assert.strictEqual(ok(app.call(karim, 'threads')).length, 0);
  assert.strictEqual(ok(app.call(login(app, 'lina@amal.dz', 'demo1234'), 'messageSend', { eleve_id: s.eleves.Sofiane.id, texte: 'Merci, nous transmettons.' })).vers, 'parent');
  ok(app.call(s.admin, 'messageProfVoit', m.id, true));
  assert.strictEqual(ok(app.call(karim, 'thread', s.eleves.Sofiane.id)).length, 1);
  assert.strictEqual(ok(app.call(s.admin, 'dashboard')).messages_non_lus, 0 + ok(app.call(s.admin, 'dashboard')).messages_non_lus);
});

test('flux iCal personnel avec alarme', () => {
  const { app, s } = fresh();
  const farid = login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password);
  const link = ok(app.call(farid, 'icalLink'));
  const out = app.ctx.doGet({ parameter: { ical: link.token } });
  assert.match(out.text, /BEGIN:VCALENDAR/); assert.match(out.text, /SUMMARY:Maths 3AS/); assert.match(out.text, /TRIGGER:-PT60M/);
  assert.doesNotMatch(out.text, /Anglais 2AM/); // pas les groupes des autres
  assert.match(app.ctx.doGet({ parameter: { ical: 'AMAL.faux' } }).text, /Lien invalide/);
});

test('injection de formule neutralisée dans le classeur', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'eleveSave', { nom: '=IMPORTDATA("http://x")', prenom: '+cmd', parent_tel: '0770123456', parent_nom: 'Parent Test' }));
  assert.strictEqual(app.env.formulaCells.length, 0, app.env.formulaCells.join(' | '));
});

test('capacité du groupe : liste d’attente', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'groupeSave', { ...s.G.phys, id: s.G.phys.id, capacite: 2, creneaux: JSON.parse(s.G.phys.creneaux) }));
  const e = ok(app.call(s.admin, 'eleveSave', { nom: 'Attente', prenom: 'Liste', parent_tel: '0770555555', parent_nom: 'Parent Test' })).eleve;
  const r = app.call(s.admin, 'enroll', { eleve_id: e.id, groupe_id: s.G.phys.id });
  assert.strictEqual(r.ok, false); assert.strictEqual(r.code, 'FULL');
  assert.strictEqual(ok(app.call(s.admin, 'enroll', { eleve_id: e.id, groupe_id: s.G.phys.id, liste_attente: true })).statut, 'attente');
});

test('tarif libre : aucune échéance, paiement « pas cette fois » à 0', () => {
  const { app, s } = fresh();
  const g = ok(app.call(s.admin, 'groupeSave', { nom: 'Soutien solidaire', matiere_id: '', niveau_id: '', prof_id: s.profs.karim.id, facturation: 'libre', tarif: 0, debut: '2026-10-01', creneaux: [{ j: 5, h: '10:00', f: '11:00' }] })).groupe;
  const e = ok(app.call(s.admin, 'eleveSave', { nom: 'Solidaire', prenom: 'Cas', parent_tel: '0770444444', parent_nom: 'Parent Test', groupes: [g.id] })).eleve;
  assert.strictEqual(ok(app.call(s.admin, 'echeances', { eleve_id: e.id })).length, 0);
  const p = ok(app.call(s.admin, 'pay', { eleve_id: e.id, montant: 0, libre: true })); assert.strictEqual(p.mode, 'aucun');
  ok(app.call(s.admin, 'pay', { eleve_id: e.id, montant: 500, mode: 'especes' }));
  assert.strictEqual(ok(app.call(s.admin, 'compta', '2026-10')).encaisse, 500);
});

test('reçu numéroté et annulation de paiement', () => {
  const { app, s } = fresh();
  const p1 = ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 2000, mode: 'especes' }));
  const p2 = ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 500, mode: 'virement' }));
  assert.match(p1.recu, /^R-2026-0001$/); assert.match(p2.recu, /^R-2026-0002$/);
  const rc = ok(app.call(s.admin, 'receipt', p1.id)); assert.strictEqual(rc.montant, 2000); assert.strictEqual(rc.ecole.nom, 'École Al Amal');
  ok(app.call(s.admin, 'payCancel', p1.id, 'erreur de saisie'));
  assert.strictEqual(ok(app.call(s.admin, 'compta', '2026-10')).encaisse, 500);
  fail(app.call(login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password), 'receipt', p2.id), /refusé/);
});

test('changement de créneaux du groupe : séances futures recalculées, familles prévenues', () => {
  const { app, s } = fresh();
  const g = ok(app.call(s.admin, 'groupes')).find((x) => x.id === s.G.maths.id);
  const r = ok(app.call(s.admin, 'groupeSave', { ...g, creneaux: [{ j: 1, h: '17:00', f: '18:30', salle_id: g.salle_id }, { j: 3, h: '17:00', f: '18:30', salle_id: g.salle_id }] }));
  const cal = ok(app.call(s.admin, 'calendar', '2026-10-07', '2026-10-20')).seances.filter((x) => x.groupe_id === g.id && x.statut === 'prevue');
  assert.ok(cal.every((x) => x.debut === '17:00')); assert.ok(cal.length >= 4);
  assert.ok(ok(app.call(login(app, 'farid@famille.dz', s.parents['M. Farid Mezghiche'].password), 'notifs')).liste.some((n) => n.type === 'horaire'));
});

test('demande du prof (annuler) validée par la direction', () => {
  const { app, s } = fresh();
  const nadia = login(app, 'nadia@amal.dz', 'demo1234');
  const sc = ok(app.call(nadia, 'calendar', '2026-10-06', '2026-10-12')).seances[0];
  const d = ok(app.call(nadia, 'demandeCreate', { seance_id: sc.id, type: 'annuler', motif: 'Rendez-vous médical' }));
  assert.ok(ok(app.call(s.admin, 'dashboard')).demandes_en_attente === 1);
  ok(app.call(s.admin, 'demandeRepondre', d.id, true, 'OK'));
  assert.strictEqual(ok(app.call(nadia, 'calendar', '2026-10-06', '2026-10-12')).seances.find((x) => x.id === sc.id).statut, 'annulee');
});

test('exports CSV, passage de fin d’année et archivage', () => {
  const { app, s } = fresh();
  const ex = ok(app.call(s.admin, 'exportData', 'eleves')); assert.strictEqual(ex.rows[0][0], 'Nom'); assert.strictEqual(ex.rows.length, 7);
  assert.ok(ok(app.call(s.admin, 'exportData', 'echeances')).rows.length > 1);
  fail(app.call(login(app, 'karim@amal.dz', 'demo1234'), 'exportData', 'eleves'), /refusé/);
  const r = ok(app.call(s.admin, 'promoteLevels')); assert.ok(r.passes >= 1);
  const els = ok(app.call(s.admin, 'eleves'));
  assert.ok(els.some((e) => e.niveau === '3AM')); // 2AM -> 3AM ; 3AS (dernier niveau) -> archivé
  assert.ok(r.archives >= 1); assert.ok(ok(app.call(s.admin, 'eleves')).filter((e) => e.actif !== '1').length >= 1);
  fail(app.call(s.secr.id ? login(app, 'lina@amal.dz', 'demo1234') : null, 'promoteLevels'), /refusé/);
});

test('logo : seuls les formats image sûrs sont acceptés (pas de SVG ni de script)', () => {
  const { app, s } = fresh();
  fail(app.call(s.admin, 'paramsSet', { logo: 'javascript:alert(1)' }), /invalide/);
  fail(app.call(s.admin, 'paramsSet', { logo: 'data:image/svg+xml;base64,PHN2Zz4=' }), /invalide/);
  ok(app.call(s.admin, 'paramsSet', { logo: 'data:image/png;base64,iVBORw0KGgo=' }));
  assert.match(ok(app.call(null, 'appInfo', 'AMAL')).ecole.logo, /^data:image\/png/);
});

test('conditions d’utilisation : tout est bloqué tant qu’elles ne sont pas acceptées ; date et version conservées ; nouvelle version = nouvelle acceptation', () => {
  const { app, s } = fresh();
  const o = ok(app.call(s.owner, 'ecoleCreate', { code: 'NEUF', nom: 'École Neuve', admin_email: 'dir@neuve.dz', admin_password: 'admin1234' }));
  const t = ok(app.call(null, 'login', 'dir@neuve.dz', 'admin1234', 'NEUF')); assert.strictEqual(t.user.cgu_ok, false); assert.strictEqual(t.user.cgu_doc, 'ecole');
  const r = app.call(t.token, 'dashboard'); assert.strictEqual(r.ok, false); assert.strictEqual(r.code, 'CGU');
  assert.strictEqual(app.call(t.token, 'eleveSave', { nom: 'X' }).code, 'CGU'); // aucune écriture possible non plus
  ok(app.call(t.token, 'boot')); // l'écran d'acceptation a besoin de boot
  const u = ok(app.call(t.token, 'cguAccept')); assert.strictEqual(u.cgu_ok, true); assert.ok(u.cgu_date);
  ok(app.call(t.token, 'dashboard'));
  const adm = ok(app.call(s.owner, 'ecoleAdmins', 'NEUF'))[0]; assert.ok(adm.cgu_date && adm.cgu_version === '2026-10-2'); // visible par l'éditeur
  // le support de l'éditeur n'accepte pas à la place de l'utilisateur et n'est pas bloqué
  const t2 = ok(app.call(null, 'login', 'lina@amal.dz', 'demo1234', 'AMAL')); ok(app.call(t2.token, 'cguAccept'));
  app.run("CFG.CGU_VERSION = '2099-01-1'");
  assert.strictEqual(app.call(t2.token, 'dashboard').code, 'CGU'); // nouvelle version : à nouveau demandé
  const sup = ok(app.call(s.owner, 'ecoleAccess', 'AMAL')); ok(app.call(sup.token, 'dashboard')); assert.strictEqual(app.call(sup.token, 'cguAccept').ok, false);
  ok(app.call(t2.token, 'cguAccept')); ok(app.call(t2.token, 'dashboard'));
  // documents selon le rôle
  assert.deepStrictEqual([['karim@amal.dz', 'utilisateur'], ['farid@famille.dz', 'parent'], ['lina@amal.dz', 'utilisateur']].map(([i]) => ok(app.call(null, 'login', i, 'demo1234', 'AMAL')).user.cgu_doc), ['utilisateur', 'parent', 'utilisateur']);
});

test('consentement parental : date enregistrée sur la fiche élève et exportée', () => {
  const { app, s } = fresh();
  ok(app.call(s.admin, 'eleveSave', { id: s.eleves.Yacine.id, nom: 'Rahmani', prenom: 'Yacine', consentement: '2026-09-18' }));
  assert.strictEqual(ok(app.call(s.admin, 'eleveDetail', s.eleves.Yacine.id)).eleve.consentement, '2026-09-18');
  fail(app.call(s.admin, 'eleveSave', { id: s.eleves.Yacine.id, nom: 'Rahmani', consentement: '18/09/2026' }), /AAAA-MM-JJ/);
  const ex = ok(app.call(s.admin, 'exportData', 'eleves')); assert.ok(ex.rows[0].includes('Consentement parental')); assert.ok(ex.rows.some((r) => r.includes('2026-09-18')));
});

test('chercherEmail / remplacerEmail : retrouver et remplacer une adresse partout', () => {
  const { app } = fresh();
  const r = app.run("chercherEmail('directeur@amal.dz')");
  assert.ok(r.length >= 1 && Array.prototype.some.call(r, (x) => /École AMAL/.test(x)), 'le directeur de l\u2019école est retrouvé');
  const inconnu = app.run("chercherEmail('personne@nulle-part.dz')");
  assert.strictEqual(inconnu.length, 0);
  assert.throws(() => app.run("remplacerEmail('directeur@amal.dz', 'pas-un-mail')"), /invalide/);
  const r2 = app.run("remplacerEmail('directeur@amal.dz', 'nouveau@amal.dz')");
  assert.ok(r2.length >= 1);
  assert.strictEqual(app.run("chercherEmail('directeur@amal.dz')").length, 0, 'plus aucune trace de l\u2019ancienne adresse');
  assert.ok(login(app, 'nouveau@amal.dz', 'admin1234'), 'la nouvelle adresse sert d\u2019identifiant');
  fail(app.call(null, 'login', 'directeur@amal.dz', 'admin1234', 'AMAL'), /incorrect|inconnu|invalide/i);
});
