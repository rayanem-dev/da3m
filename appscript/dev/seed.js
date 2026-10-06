// Données de démonstration (partagées par le serveur de dev et les tests) : une école complète avec profs, parents, élèves, groupes, paiements.
const ok = (r) => { if (!r.ok) throw new Error(r.error); return r.data; };

function seed(app) {
  const { run, call } = app;
  run("Setup.install('owner@da3m.dz', 'owner1234', 'Rayane M.')");
  const owner = ok(call(null, 'login', 'owner@da3m.dz', 'owner1234', 'ADMIN')).token;
  ok(call(owner, 'contactSet', { nom: 'Rayane M.', email: 'contact@da3m.dz', tel: '0555000000' }));
  const created = ok(call(owner, 'ecoleCreate', { code: 'AMAL', nom: 'École Al Amal', ville: 'Alger', admin_email: 'directeur@amal.dz', admin_nom: 'Mme Benali', admin_password: 'admin1234', plan: 'annuel', prix: 120000, statut: 'actif' }));
  const admin = ok(call(null, 'login', 'directeur@amal.dz', 'admin1234', 'AMAL')).token;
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
  G.maths = ok(call(admin, 'groupeSave', { nom: 'Maths 3AS — A', matiere_id: mat('Mathématiques'), niveau_id: niv('3AS'), prof_id: profs.karim.id, salle_id: salle1, type: 'normal', capacite: 12, tarif: 4000, seances_session: 8, facturation: 'session', debut: '2026-09-20', creneaux: [slot(0, '16:00', '17:30', salle1), slot(2, '16:00', '17:30', salle1)] })).groupe;
  G.phys = ok(call(admin, 'groupeSave', { nom: 'Physique 3AS — VIP', matiere_id: mat('Physique-Chimie'), niveau_id: niv('3AS'), prof_id: profs.samira.id, salle_id: salle2, type: 'semivip', capacite: 6, tarif: 6000, seances_session: 8, facturation: 'session', debut: '2026-09-21', creneaux: [slot(1, '18:00', '19:30', salle2)] })).groupe;
  G.anglais = ok(call(admin, 'groupeSave', { nom: 'Anglais 2AM', matiere_id: mat('Anglais'), niveau_id: niv('2AM'), prof_id: profs.nadia.id, salle_id: salle1, type: 'normal', capacite: 15, tarif: 3000, seances_session: 8, facturation: 'mois', debut: '2026-09-17', creneaux: [slot(4, '14:00', '15:30', salle1), slot(6, '10:00', '11:30', salle1)] })).groupe;

  const familles = [
    ['Mme Amina Rahmani', 'amina@famille.dz', '0770100001', [['Yacine', 'Rahmani', '3AS', ['maths', 'phys']], ['Ines', 'Rahmani', '2AM', ['anglais']]]],
    ['M. Farid Mezghiche', 'farid@famille.dz', '0770100002', [['Sofiane', 'Mezghiche', '3AS', ['maths']]]],
    ['Mme Houria Belkacem', '', '0770100003', [['Meriem', 'Belkacem', '3AS', ['maths', 'phys']]]],
    ['M. Tarek Ziani', 'tarek@famille.dz', '0770100004', [['Lyes', 'Ziani', '2AM', ['anglais']], ['Anis', 'Ziani', '3AS', ['phys']]]],
  ];
  const eleves = {}; const parents = {};
  for (const [pnom, pemail, ptel, kids] of familles) {
    for (const [prenom, nom, nv, gs] of kids) {
      const r = ok(call(admin, 'eleveSave', { nom, prenom, niveau_id: niv(nv), etablissement: 'Lycée Ibn Khaldoun', parent_nom: pnom, parent_email: pemail, parent_tel: ptel, parent_langue: 'fr', groupes: gs.map((g) => G[g].id), debut: '2026-09-20' }));
      eleves[prenom] = r.eleve; if (r.parent) parents[pnom] = r.parent;
    }
  }
  return { owner, admin, secr, profs, G, eleves, parents, created };
}
module.exports = { seed, ok };
