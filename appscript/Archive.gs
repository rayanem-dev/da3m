/** Exports (CSV côté interface) et passage de fin d'année : niveau supérieur pour tous les élèves actifs. */
var Archive = (function () {
  function exportData(user, kind) {
    var rows; var head;
    if (kind === 'eleves') {
      Users.require_(user, 'eleves');
      var niv = Store.readTable('Niveaux').reduce(function (m, n) { m[n.id] = n.nom; return m; }, {}); var par = Users.list().reduce(function (m, u) { m[u.id] = u; return m; }, {});
      var ins = Store.readTable('Inscriptions').filter(function (i) { return i.statut === 'active'; }); var gr = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
      head = ['Nom', 'Prénom', 'Naissance', 'Niveau', 'Établissement', 'Parent', 'Téléphone parent', 'E-mail parent', 'Téléphone élève', 'Groupes', 'Remise %', 'Consentement parental', 'Actif'];
      rows = Students.list().map(function (e) { var p = par[e.parent_id] || {}; return [e.nom, e.prenom, e.naissance, niv[e.niveau_id] || '', e.etablissement, p.nom || '', p.tel || '', p.email || '', e.tel, ins.filter(function (i) { return i.eleve_id === e.id; }).map(function (i) { return gr[i.groupe_id]; }).join(' + '), e.remise, e.consentement, e.actif === '1' ? 'oui' : 'non']; });
    } else if (kind === 'paiements') {
      Users.require_(user, 'paiements');
      head = ['Reçu', 'Date', 'Élève', 'Montant', 'Mode', 'Annulé', 'Note'];
      rows = Billing.payments(user, {}).map(function (p) { return [p.recu, p.date, p.eleve, p.montant, p.mode, p.annule === '1' ? 'oui' : '', p.note]; });
    } else if (kind === 'echeances') {
      Users.require_(user, 'paiements');
      head = ['Élève', 'Groupe', 'Début', 'Fin', 'Séances', 'Dû', 'Payé', 'Reste', 'Statut'];
      rows = Billing.echeances(user, {}).map(function (d) { return [d.eleve, d.groupe, d.debut, d.fin, d.nb + '/' + d.nb_total, d.du, d.paye, d.reste, d.statut]; });
    } else if (kind === 'presences') {
      Users.require_(user, 'eleves');
      var el = Students.list().reduce(function (m, e) { m[e.id] = Students.full(e); return m; }, {}); var se = Seances.list().reduce(function (m, s) { m[s.id] = s; return m; }, {}); var g2 = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
      head = ['Date', 'Heure', 'Groupe', 'Élève', 'Statut', 'Note'];
      rows = Store.readTable('Presences').filter(function (p) { return se[p.seance_id]; }).map(function (p) { var s = se[p.seance_id]; return [s.date, s.debut, g2[s.groupe_id] || '', el[p.eleve_id] || '', p.statut, p.note]; }).sort(function (a, b) { return a[0] < b[0] ? 1 : -1; });
    } else throw httpErr_('Export inconnu');
    return { nom: 'Siraj-' + kind + '-' + Dates.today(), rows: [head].concat(rows) };
  }
  // Fin d'année : chaque élève actif passe au niveau suivant (ordre des niveaux) ; ceux du dernier niveau sont archivés (inactifs, inscriptions terminées).
  function promote(user) {
    if (user.role !== 'admin') throw httpErr_('Accès refusé', 'FORBIDDEN');
    var niv = Store.readTable('Niveaux').sort(function (a, b) { return (Number(a.ordre) || 0) - (Number(b.ordre) || 0); }); if (niv.length < 2) throw httpErr_('Définissez au moins deux niveaux');
    var idx = {}; niv.forEach(function (n, i) { idx[n.id] = i; });
    var eleves = Students.list(); var moved = 0; var archived = 0; var today = Dates.today(); var done = {};
    eleves.forEach(function (e) {
      if (e.actif !== '1' || idx[e.niveau_id] === undefined) return;
      if (idx[e.niveau_id] + 1 < niv.length) { e.niveau_id = niv[idx[e.niveau_id] + 1].id; moved += 1; } else { e.actif = '0'; archived += 1; done[e.id] = 1; }
    });
    Store.writeTable('Eleves', eleves);
    if (archived) { var ins = Store.readTable('Inscriptions'); ins.forEach(function (i) { if (done[i.eleve_id] && i.statut !== 'terminee') { i.statut = 'terminee'; i.fin = today; } }); Store.writeTable('Inscriptions', ins); Billing.sync({}); }
    return { passes: moved, archives: archived };
  }
  return { exportData: exportData, promote: promote };
})();
