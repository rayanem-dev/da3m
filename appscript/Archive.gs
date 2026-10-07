/** Exports (CSV côté interface) et passage de fin d'année : niveau supérieur pour tous les élèves actifs. */
var Archive = (function () {
  function exportData(user, kind, o) {
    var rows; var head; o = o || {};
    if (kind === 'eleves') {
      Users.require_(user, 'eleves');
      var niv = Store.readTable('Niveaux').reduce(function (m, n) { m[n.id] = n.nom; return m; }, {}); var par = Users.list().reduce(function (m, u) { m[u.id] = u; return m; }, {});
      var ins = Store.readTable('Inscriptions').filter(function (i) { return i.statut === 'active'; }); var gr = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
      head = ['Nom', 'Prénom', 'Naissance', 'Niveau', 'Établissement', 'Parent', 'Téléphone parent', 'E-mail parent', 'Téléphone élève', 'Groupes', 'Remise %', 'Consentement parental', 'Actif'];
      rows = Students.list().map(function (e) { var p = par[e.parent_id] || {}; return [e.nom, e.prenom, e.naissance, niv[e.niveau_id] || '', e.etablissement, p.nom || '', p.tel || '', p.email || '', e.tel, ins.filter(function (i) { return i.eleve_id === e.id; }).map(function (i) { return gr[i.groupe_id]; }).join(' + '), e.remise, e.consentement, e.actif === '1' ? 'oui' : 'non']; });
    } else if (kind === 'paiements') {
      Users.require_(user, 'paiements');
      head = ['Reçu', 'Date', 'Élève', 'Montant', 'Mode', 'Annulé', 'Note'];
      rows = Billing.payments(user, { mois: Dates.isMonthKey(o.mois) ? o.mois : '' }).map(function (p) { return [p.recu, p.date, p.eleve, p.montant, p.mode, p.annule === '1' ? 'oui' : '', p.note]; });
    } else if (kind === 'echeances') {
      Users.require_(user, 'paiements');
      head = ['Élève', 'Groupe', 'Début', 'Fin', 'Séances', 'Dû', 'Payé', 'Reste', 'Statut'];
      rows = Billing.echeances(user, { statut: String(o.statut || ''), groupe_id: String(o.groupe_id || ''), mois: Dates.isMonthKey(o.mois) ? o.mois : '' }).map(function (d) { return [d.eleve, d.groupe, d.debut, d.fin, d.nb + '/' + d.nb_total, d.du, d.paye, d.reste, d.statut]; });
    } else if (kind === 'presences') {
      Users.require_(user, 'eleves');
      var el = Students.list().reduce(function (m, e) { m[e.id] = Students.full(e); return m; }, {}); var se = Seances.list().reduce(function (m, s) { m[s.id] = s; return m; }, {}); var g2 = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
      head = ['Date', 'Heure', 'Groupe', 'Élève', 'Statut', 'Note'];
      rows = Store.readTable('Presences').filter(function (p) { return se[p.seance_id]; }).map(function (p) { var s = se[p.seance_id]; return [s.date, s.debut, g2[s.groupe_id] || '', el[p.eleve_id] || '', p.statut, p.note]; }).sort(function (a, b) { return a[0] < b[0] ? 1 : -1; });
    } else if (kind === 'depenses') {
      Users.require_(user, 'compta'); var m1 = Dates.isMonthKey(o.mois) ? o.mois : Dates.today().slice(0, 7);
      head = ['Date', 'Catégorie', 'Libellé', 'Montant'];
      rows = Accounting.depenses(user, m1).map(function (d) { return [d.date, d.categorie, d.libelle, d.montant]; });
    } else if (kind === 'paie') {
      Users.require_(user, 'compta'); var m2 = Dates.isMonthKey(o.mois) ? o.mois : Dates.today().slice(0, 7);
      head = ['Professeur', 'Mode', 'Taux', 'Séances', 'Heures', 'Élèves', 'Dû', 'Payé', 'Reste'];
      rows = Accounting.overview(user, m2).paie_profs.map(function (p) { return [p.nom, p.mode, p.taux, p.seances, p.heures, p.eleves, p.montant, p.paye, p.reste]; });
    } else if (kind === 'compta') {
      Users.require_(user, 'compta'); var m3 = Dates.isMonthKey(o.mois) ? o.mois : Dates.today().slice(0, 7); var c = Accounting.overview(user, m3);
      head = ['Rubrique', 'Détail', 'Montant (DA)'];
      rows = [['Mois', m3, ''], ['Encaissé', '', c.encaisse], ['Dépenses', '', c.depenses], ['Paie des professeurs (due)', '', c.paie_profs_due], ['Paie des professeurs (payée)', '', c.paie_profs_payee], ['Résultat', '', c.benefice], ['À encaisser (exigible)', '', c.a_encaisser], ['En retard', c.nb_retards + ' échéance(s)', c.en_retard]];
      Object.keys(c.par_mode || {}).forEach(function (k) { rows.push(['Encaissé par mode', k, c.par_mode[k]]); });
      (c.par_groupe || []).forEach(function (g) { rows.push(['Échéances du mois par groupe', g.groupe + ' (payé ' + g.paye + ' / dû ' + g.du + ')', g.paye]); });
      (c.paie_profs || []).forEach(function (p) { rows.push(['Paie professeur', p.nom, p.montant]); });
      Accounting.depenses(user, m3).forEach(function (d) { rows.push(['Dépense', d.date + ' — ' + d.categorie + ' — ' + d.libelle, d.montant]); });
    } else if (kind === 'seances') {
      var du = Dates.isDate(o.du) ? o.du : Dates.today(); var au = Dates.isDate(o.au) ? o.au : Dates.addDays(du, 6);
      head = ['Date', 'Début', 'Fin', 'Groupe', 'Salle', 'Professeur', 'Statut'];
      rows = Seances.calendar(user, du, au).seances.filter(function (s) { return !o.groupe_id || s.groupe_id === o.groupe_id; }).map(function (s) { return [s.date, s.debut, s.fin, s.groupe, s.salle || '', s.prof || '', s.statut]; });
    } else if (kind === 'groupe') {
      var gd = Groups.detail(user, String(o.groupe_id || '')); Users.require_(user, 'groupes');
      head = ['Nom', 'Téléphone', 'Depuis', 'Statut'];
      rows = gd.eleves.map(function (e) { return [e.nom_complet, e.tel || '', e.debut || '', e.statut]; });
    } else if (kind === 'notes') {
      Users.require_(user, 'eleves'); var gid = String(o.groupe_id || ''); var gr = Groups.detail(user, gid); var ctr = Suivi.notesOfGroup(user, gid);
      head = ['Élève'].concat(ctr.map(function (x) { return x.titre + ' (' + x.date + ', /' + x.sur + ')'; }));
      rows = gr.eleves.map(function (e) { return [e.nom_complet].concat(ctr.map(function (x) { return x.notes[e.id] === undefined ? '' : x.notes[e.id]; })); });
    } else if (kind === 'journal') {
      var j = Accounting.journal(user, o.date); head = ['Type', 'Reçu / Catégorie', 'Libellé', 'Mode', 'Montant', 'Saisi par', 'Statut'];
      rows = j.operations.map(function (p) { return ['Encaissement', p.recu, p.eleve, p.mode, p.montant, p.par_nom, p.annule ? 'annulé' : '']; }).concat(j.depenses.map(function (d) { return ['Dépense', d.categorie, d.libelle, '', -d.montant, d.par_nom, '']; })).concat(j.paies_profs.map(function (d) { return ['Paie professeur', '', d.prof, '', -d.montant, d.par_nom, '']; }));
      rows.push(['Total encaissé', '', '', '', j.encaisse, '', ''], ['Total sorties', '', '', '', -j.sorties, '', ''], ['Solde du jour', '', '', '', j.solde, '', '']);
    } else if (kind === 'etat') {
      var e2 = Accounting.etat(user, o.du, o.au); head = ['Rubrique', 'Détail', 'Montant (DA)', 'Nombre'];
      rows = [['Période', e2.du + ' → ' + e2.au, '', ''], ['Encaissé', '', e2.encaisse, e2.nb_paiements], ['Dépenses', '', e2.depenses, ''], ['Paie des professeurs', '', e2.paie_profs, ''], ['Résultat', '', e2.resultat, '']];
      e2.par_encaisseur.forEach(function (p) { rows.push(['Encaissé par', p.nom, p.total, p.nb]); }); e2.par_depenseur.forEach(function (p) { rows.push(['Dépensé par', p.nom, p.total, p.nb]); });
      Object.keys(e2.par_mode).forEach(function (k) { rows.push(['Encaissé par mode', k, e2.par_mode[k], '']); }); e2.depenses_par_categorie.forEach(function (c) { rows.push(['Dépenses par catégorie', c.categorie, c.montant, '']); });
      e2.jours.forEach(function (d) { rows.push(['Jour', d.date + ' (encaissé / sorties)', d.encaisse - d.sorties, '']); });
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
