// Données de démonstration (partagées par le serveur de dev et les tests) : une école complète avec profs, parents, élèves, groupes, paiements.
const ok = (r) => { if (!r.ok) throw new Error(r.error); return r.data; };

function seed(app) {
  const { run, call } = app;
  const ref = app.env.clock ? new Date(app.env.clock) : new Date();
  const day = (n) => new Date(Date.UTC(ref.getUTCFullYear(), ref.getUTCMonth(), ref.getUTCDate() - ref.getUTCDay() + n)).toISOString().slice(0, 10);
  const base = day(-14); // dimanche d'il y a deux semaines : les sessions ont commencé
  run("Setup.install('owner@Siraj.dz', 'owner1234', 'Rayane M.')");
  const owner = ok(call(null, 'login', 'owner@Siraj.dz', 'owner1234', 'ADMIN')).token;
  ok(call(owner, 'contactSet', { nom: 'Rayane M.', email: 'contact@Siraj.dz', tel: '0555000000' }));
  const created = ok(call(owner, 'ecoleCreate', { code: 'AMAL', nom: 'École Al Amal', ville: 'Alger', admin_email: 'directeur@amal.dz', admin_nom: 'Mme Benali', admin_password: 'admin1234', plan: 'annuel', prix: 120000, statut: 'actif' }));
  const admin = ok(call(null, 'login', 'directeur@amal.dz', 'admin1234', 'AMAL')).token;
  ok(call(admin, 'cguAccept'));
  const cat = ok(call(admin, 'boot')).catalog;
  const niv = (n) => cat.niveaux.find((x) => x.nom === n).id;
  const mat = (n) => cat.matieres.find((x) => x.nom === n).id;
  const salle1 = cat.salles[0].id; const salle2 = cat.salles[1].id;

  const secr = ok(call(admin, 'userCreate', { role: 'secretaire', nom: 'Lina Secrétaire', email: 'lina@amal.dz', password: 'demo1234', droits: ['eleves', 'groupes', 'planning', 'paiements', 'annonces', 'messages'] })).user;
  const profs = {};
  for (const [k, nom, email, tel, mode, taux] of [['karim', 'M. Karim Bensalem', 'karim@amal.dz', '0661000001', 'heure', 1800], ['samira', 'Mme Samira Haddad', 'samira@amal.dz', '0661000002', 'pourcent', 50], ['nadia', 'Mme Nadia Cherif', 'nadia@amal.dz', '0661000003', 'fixe', 40000]]) {
    profs[k] = ok(call(admin, 'userCreate', { role: 'prof', nom, email, tel, password: 'demo1234', mode_paie: mode, taux })).user;
  }
  const slot = (j, h, f, s) => ({ j, h, f, salle_id: s });
  const G = {};
  G.maths = ok(call(admin, 'groupeSave', { nom: 'Maths 3AS — A', matiere_id: mat('Mathématiques'), niveau_id: niv('3AS'), prof_id: profs.karim.id, salle_id: salle1, type: 'normal', capacite: 12, tarif: 4000, seances_session: 8, facturation: 'session', debut: base, creneaux: [slot(0, '16:00', '17:30', salle1), slot(2, '16:00', '17:30', salle1)] })).groupe;
  G.phys = ok(call(admin, 'groupeSave', { nom: 'Physique 3AS — VIP', matiere_id: mat('Physique-Chimie'), niveau_id: niv('3AS'), prof_id: profs.samira.id, salle_id: salle2, type: 'semivip', capacite: 6, tarif: 6000, seances_session: 8, facturation: 'session', debut: day(-13), creneaux: [slot(1, '18:00', '19:30', salle2)] })).groupe;
  G.anglais = ok(call(admin, 'groupeSave', { nom: 'Anglais 2AM', matiere_id: mat('Anglais'), niveau_id: niv('2AM'), prof_id: profs.nadia.id, salle_id: salle1, type: 'normal', capacite: 15, tarif: 3000, seances_session: 8, facturation: 'mois', debut: day(-17), creneaux: [slot(4, '14:00', '15:30', salle1), slot(6, '10:00', '11:30', salle1)] })).groupe;

  const familles = [
    ['Mme Amina Rahmani', 'amina@famille.dz', '0770100001', [['Yacine', 'Rahmani', '3AS', ['maths', 'phys']], ['Ines', 'Rahmani', '2AM', ['anglais']]]],
    ['M. Farid Mezghiche', 'farid@famille.dz', '0770100002', [['Sofiane', 'Mezghiche', '3AS', ['maths']]]],
    ['Mme Houria Belkacem', '', '0770100003', [['Meriem', 'Belkacem', '3AS', ['maths', 'phys']]]],
    ['M. Tarek Ziani', 'tarek@famille.dz', '0770100004', [['Lyes', 'Ziani', '2AM', ['anglais']], ['Anis', 'Ziani', '3AS', ['phys']]]],
  ];
  const eleves = {}; const parents = {};
  for (const [pnom, pemail, ptel, kids] of familles) {
    for (const [prenom, nom, nv, gs] of kids) {
      const r = ok(call(admin, 'eleveSave', { nom, prenom, niveau_id: niv(nv), etablissement: 'Lycée Ibn Khaldoun', parent_nom: pnom, parent_email: pemail, parent_tel: ptel, parent_langue: 'fr', groupes: gs.map((g) => G[g].id), debut: base }));
      eleves[prenom] = r.eleve; if (r.parent) { parents[pnom] = r.parent; ok(call(admin, 'userPassword', r.parent.user.id, 'demo1234')); r.parent.password = 'demo1234'; }
    }
  }
  // Démo et tests : les comptes de l'école ont déjà accepté les conditions d'utilisation (sinon l'écran d'acceptation s'affiche à la première connexion).
  const accepter = (id, pw) => { const t = ok(call(null, 'login', id, pw, 'AMAL')).token; ok(call(t, 'cguAccept')); };
  accepter('lina@amal.dz', 'demo1234'); ['karim', 'samira', 'nadia'].forEach((k) => accepter(k + '@amal.dz', 'demo1234'));
  Object.values(parents).forEach((p) => accepter(p.user.email || p.user.tel, 'demo1234'));
  return { owner, admin, secr, profs, G, eleves, parents, created, base };
}
// Activité de démonstration (serveur de dev seulement) : paiements, appels, annonces, évaluations, messages.
function demoActivity(app, s) {
  const { call } = app; const A = s.admin; const today = new Date(app.env.clock || Date.now()).toISOString().slice(0, 10);
  const E = s.eleves;
  ok(call(A, 'pay', { eleve_id: E.Yacine.id, montant: 4000, mode: 'baridimob', date: s.base }));
  ok(call(A, 'pay', { eleve_id: E.Yacine.id, montant: 6000, mode: 'virement', date: s.base }));
  ok(call(A, 'pay', { eleve_id: E.Sofiane.id, montant: 2000, mode: 'especes', date: s.base }));
  ok(call(A, 'pay', { eleve_id: E.Meriem.id, montant: 4000, mode: 'ccp', date: s.base }));
  ok(call(A, 'depenseSave', { libelle: 'Loyer du local', categorie: 'Loyer', montant: 50000, date: today.slice(0, 8) + '02' }));
  ok(call(A, 'depenseSave', { libelle: 'Marqueurs et photocopies', categorie: 'Matériel', montant: 6500, date: today.slice(0, 8) + '03' }));
  const past = ok(call(A, 'calendar', s.base, today)).seances.filter((x) => x.date < today && x.statut === 'prevue');
  for (const x of past) {
    if (x.groupe_id !== s.G.maths.id && x.groupe_id !== s.G.anglais.id) continue;
    const sheet = ok(call(A, 'appel', x.id));
    ok(call(A, 'appelMark', x.id, sheet.eleves.map((e) => ({ eleve_id: e.id, statut: e.id === E.Sofiane.id && x.date.endsWith('2') ? 'absent' : 'present' }))));
  }
  const inDays = (n) => new Date(Date.parse(today) + n * 86400000).toISOString().slice(0, 10);
  ok(call(A, 'annonceCreate', { titre: 'Bienvenue à la nouvelle année !', texte: 'Les cours ont repris. Les emplois du temps sont dans le calendrier. Bonne année scolaire à tous.', cible: { tous: true }, epingle: true }));
  ok(call(A, 'annonceCreate', { titre: 'Réunion parents-professeurs', texte: 'Présence souhaitée de tous les parents de 3AS.', cible: { roles: ['parent'] }, date_evt: inDays(5), debut: '17:00', fin: '18:30' }));
  const karim = ok(call(null, 'login', 'karim@amal.dz', 'demo1234', 'AMAL')).token;
  ok(call(karim, 'evalSave', { eleve_id: E.Yacine.id, groupe_id: s.G.maths.id, mois: today.slice(0, 7), note20: 16, appreciation: 'Très bien', forts: 'Très bonne maîtrise des suites et des limites.', difficultes: 'Un peu de précipitation en probabilités.', objectifs: 'Revoir les lois de probabilité avant le contrôle.', publie: true }));
  ok(call(karim, 'notesSave', { groupe_id: s.G.maths.id, titre: 'Contrôle 1 — Suites', date: s.base, sur: 20, coef: 2, notes: [{ eleve_id: E.Yacine.id, note: 15 }, { eleve_id: E.Sofiane.id, note: 11 }, { eleve_id: E.Meriem.id, note: 13.5 }] }));
  ok(call(karim, 'notesSave', { groupe_id: s.G.maths.id, titre: 'Contrôle 2 — Limites', date: inDays(-3), sur: 20, coef: 2, notes: [{ eleve_id: E.Yacine.id, note: 17 }, { eleve_id: E.Sofiane.id, note: 12.5 }, { eleve_id: E.Meriem.id, note: 14 }] }));
  const farid = ok(call(null, 'login', 'farid@famille.dz', 'demo1234', 'AMAL')).token;
  ok(call(farid, 'messageSend', { eleve_id: E.Sofiane.id, texte: 'Bonjour, Sofiane sera absent mardi prochain (rendez-vous médical). Merci.' }));
  ok(call(karim, 'fileUpload', { groupe_id: s.G.maths.id, titre: 'Série 1 — Suites numériques', nom: 'serie1-suites.pdf', mime: 'application/pdf', base64: Buffer.from('%PDF-1.4 demo').toString('base64') }));
}
module.exports = { seed, ok, demoActivity };
