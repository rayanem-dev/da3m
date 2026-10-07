/** Paie des profs, dépenses de l'école et vue comptable globale / détaillée. */
var Accounting = (function () {
  function monthOf(m) { return Dates.isMonthKey(m) ? m : Dates.today().slice(0, 7); }
  function dur(s) { return (Dates.minutes(s.fin) - Dates.minutes(s.debut)) / 60; }
  // Paie d'un prof pour un mois, selon son mode (heure / forfait par élève / fixe / pourcentage des encaissements de ses groupes).
  function computeProf(prof, mois) {
    var today = Dates.today(); var from = mois + '-01'; var to = Dates.monthEnd(mois);
    var groups = Groups.list().filter(function (g) { return g.prof_id === prof.id; }); var gids = groups.map(function (g) { return g.id; });
    var sc = Seances.list().filter(function (s) { return s.prof_id === prof.id && s.statut !== 'annulee' && s.date >= from && s.date <= to && s.date <= today; });
    var heures = Math.round(sc.reduce(function (t, s) { return t + dur(s); }, 0) * 100) / 100;
    var ids = {}; Store.readTable('Inscriptions').forEach(function (i) { if (gids.indexOf(i.groupe_id) >= 0 && i.statut !== 'attente' && i.debut <= to && (!i.fin || i.fin >= from)) ids[i.eleve_id] = 1; });
    var eleves = Object.keys(ids).length;
    var base = 0;
    if (prof.mode_paie === 'pourcent') {
      var done = {};
      Billing.decorate(Object.keys(Store.readTable('Echeances').reduce(function (m, r) { m[r.eleve_id] = 1; return m; }, {}))).forEach(function (d) { if (gids.indexOf(d.groupe_id) >= 0 && d.debut >= from && d.debut <= to) base += d.paye; });
    }
    var taux = Number(prof.taux) || 0; var montant = 0;
    if (prof.mode_paie === 'heure') montant = heures * taux; else if (prof.mode_paie === 'forfait_eleve') montant = eleves * taux; else if (prof.mode_paie === 'fixe') montant = taux; else if (prof.mode_paie === 'pourcent') montant = base * taux / 100;
    montant = Math.round(montant);
    var paye = Store.readTable('PayeProfs').filter(function (r) { return r.prof_id === prof.id && r.mois === mois; }).reduce(function (t, r) { return t + Number(r.montant || 0); }, 0);
    return { prof_id: prof.id, nom: prof.nom, mode: prof.mode_paie, taux: taux, seances: sc.length, heures: heures, eleves: eleves, base: Math.round(base), montant: montant, paye: paye, reste: Math.max(0, montant - paye), mois: mois };
  }
  function payroll(user, mois) {
    Users.require_(user, 'compta'); mois = monthOf(mois);
    return Users.list().filter(function (u) { return u.role === 'prof' && u.actif === '1'; }).map(function (p) { return computeProf(p, mois); });
  }
  function payProf(actor, o) {
    Users.require_(actor, 'compta'); o = o || {}; var prof = Users.get(o.prof_id); if (!prof || prof.role !== 'prof') throw httpErr_('Prof introuvable');
    var mois = monthOf(o.mois); var c = computeProf(prof, mois); var m = o.montant === undefined || o.montant === '' ? c.reste : Format.num(o.montant, NaN);
    if (!isFinite(m) || m <= 0) throw httpErr_('Montant invalide');
    var rows = Store.readTable('PayeProfs'); var r = { id: newId_('W'), prof_id: prof.id, mois: mois, montant: String(Math.round(m)), date_paiement: Dates.isDate(o.date) ? o.date : Dates.today(), par: actor.id, note: Format.clip(o.note, 120) };
    rows.push(r); Store.writeTable('PayeProfs', rows); return r;
  }
  // Vue du prof : sa propre paie ; si le même prof (même e-mail) est dans d'autres écoles, le cumul de toutes.
  function profView(user, mois) {
    if (user.role !== 'prof') throw httpErr_('Accès refusé', 'FORBIDDEN'); mois = monthOf(mois);
    var ici = computeProf(user, mois); ici.ecole = Params.get().nom;
    var autres = Tenants.jumelles(user.email).map(function (j) {
      return Tenants.inClient(j.c, function () { var u = Users.get(j.uid); if (!u) return null; var c = computeProf(u, mois); c.ecole = Params.get().nom; return c; });
    }).filter(Boolean);
    var tot = { seances: 0, heures: 0, eleves: 0, montant: 0, paye: 0, reste: 0 };
    [ici].concat(autres).forEach(function (c) { Object.keys(tot).forEach(function (k) { tot[k] += c[k]; }); });
    tot.heures = Math.round(tot.heures * 100) / 100;
    return { mois: mois, ici: ici, autres: autres, total: tot };
  }
  function depenses(user, mois) {
    Users.require_(user, 'compta'); mois = monthOf(mois);
    return Store.readTable('Depenses').filter(function (d) { return d.date.slice(0, 7) === mois; }).map(function (d) { return Object.assign({}, d, { montant: Number(d.montant) }); }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
  }
  function depenseSave(actor, o) {
    Users.require_(actor, 'compta'); o = o || {}; var m = Format.num(o.montant, NaN);
    if (!isFinite(m) || m <= 0) throw httpErr_('Montant invalide'); var lib = Format.clip(o.libelle, 120); if (!lib) throw httpErr_('Libellé obligatoire');
    var rows = Store.readTable('Depenses'); var d = o.id ? rows.filter(function (x) { return x.id === o.id; })[0] : null;
    if (!d) { d = { id: newId_('X') }; rows.push(d); }
    d.date = Dates.isDate(o.date) ? o.date : Dates.today(); d.categorie = Format.clip(o.categorie, 40) || 'Divers'; d.libelle = lib; d.montant = String(Math.round(m)); d.par = actor.id;
    Store.writeTable('Depenses', rows); return d;
  }
  function depenseRemove(actor, id) { Users.require_(actor, 'compta'); Store.writeTable('Depenses', Store.readTable('Depenses').filter(function (d) { return d.id !== id; })); return true; }
  // Tableau de bord comptable : global (totaux, mois en cours, série sur 6 mois) et détaillé (par groupe, par mode, impayés).
  function overview(user, mois) {
    Users.require_(user, 'compta'); mois = monthOf(mois); var today = Dates.today();
    var pays = Store.readTable('Paiements').filter(function (p) { return p.annule !== '1'; });
    var inMonth = pays.filter(function (p) { return p.date.slice(0, 7) === mois; });
    var sum = function (a, f) { return a.reduce(function (t, x) { return t + (Number(f ? x[f] : x) || 0); }, 0); };
    var parMode = {}; inMonth.forEach(function (p) { parMode[p.mode] = (parMode[p.mode] || 0) + Number(p.montant); });
    var ech = Billing.decorate(Object.keys(Students.list().reduce(function (m, e) { m[e.id] = 1; return m; }, {})));
    var groups = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    var parGroupe = {}; ech.filter(function (d) { return d.debut.slice(0, 7) === mois; }).forEach(function (d) { var x = parGroupe[d.groupe_id] = parGroupe[d.groupe_id] || { groupe: d.groupe, du: 0, paye: 0 }; x.du += d.du; x.paye += d.paye; });
    var exigible = ech.filter(function (d) { return d.debut <= Dates.addDays(today, 7); });
    var retards = exigible.filter(function (d) { return d.reste > 0 && d.debut < today; });
    var deps = Store.readTable('Depenses').filter(function (d) { return d.date.slice(0, 7) === mois; }); var parCat = {}; deps.forEach(function (d) { parCat[d.categorie] = (parCat[d.categorie] || 0) + Number(d.montant); });
    var paie = payroll(user, mois); var payeProfsMois = Store.readTable('PayeProfs').filter(function (r) { return r.date_paiement.slice(0, 7) === mois; }); var serie = [];
    for (var i = 5; i >= 0; i -= 1) {
      var k = Dates.addMonths(mois, -i);
      var enc = sum(pays.filter(function (p) { return p.date.slice(0, 7) === k; }), 'montant');
      var dep = sum(Store.readTable('Depenses').filter(function (d) { return d.date.slice(0, 7) === k; }), 'montant') + sum(Store.readTable('PayeProfs').filter(function (r) { return r.date_paiement.slice(0, 7) === k; }), 'montant');
      serie.push({ mois: k, encaisse: enc, sorties: dep });
    }
    return { mois: mois, encaisse: sum(inMonth, 'montant'), nb_paiements: inMonth.length, par_mode: parMode, a_encaisser: sum(exigible, 'reste'), en_retard: sum(retards, 'reste'), nb_retards: retards.length,
      par_groupe: Object.keys(parGroupe).map(function (k) { var x = parGroupe[k]; return { groupe_id: k, groupe: x.groupe, du: x.du, paye: x.paye }; }), depenses: sum(deps, 'montant'), depenses_par_categorie: parCat,
      paie_profs: paie, paie_profs_due: sum(paie, 'montant'), paie_profs_payee: sum(payeProfsMois, 'montant'), benefice: sum(inMonth, 'montant') - sum(deps, 'montant') - sum(payeProfsMois, 'montant'), serie: serie };
  }

  // ----- Journal de caisse du jour, état d'une période, santé financière (direction absente : qui a encaissé, qui a dépensé) -----
  function nameMap() { return Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {}); }
  function sumBy(rows, f) { return rows.reduce(function (t, x) { return t + (Number(f ? x[f] : x) || 0); }, 0); }
  function personnes(rows, nm, field) { var by = {}; rows.forEach(function (r) { var k = r.par || '?'; var x = by[k] = by[k] || { id: k, nom: nm[k] || '—', nb: 0, total: 0, par_mode: {} }; x.nb += 1; x.total += Number(r[field || 'montant']) || 0; if (r.mode) x.par_mode[r.mode] = (x.par_mode[r.mode] || 0) + Number(r.montant); }); return Object.keys(by).map(function (k) { return by[k]; }).sort(function (a, b) { return b.total - a.total; }); }
  function journal(user, date) {
    Users.require_(user, 'compta'); date = Dates.isDate(date) ? date : Dates.today(); var nm = nameMap();
    var el = Students.list().reduce(function (m, e) { m[e.id] = Students.full(e); return m; }, {});
    var pays = Store.readTable('Paiements').filter(function (p) { return p.date === date; });
    var ops = pays.map(function (p) { return { id: p.id, recu: p.recu, eleve: el[p.eleve_id] || '?', montant: Number(p.montant), mode: p.mode, par: p.par, par_nom: nm[p.par] || '—', annule: p.annule === '1', note: p.note || '' }; });
    var valides = pays.filter(function (p) { return p.annule !== '1'; }); var annules = pays.filter(function (p) { return p.annule === '1'; });
    var deps = Store.readTable('Depenses').filter(function (d) { return d.date === date; }).map(function (d) { return { id: d.id, categorie: d.categorie, libelle: d.libelle, montant: Number(d.montant), par: d.par, par_nom: nm[d.par] || '—' }; });
    var paies = Store.readTable('PayeProfs').filter(function (r) { return r.date_paiement === date; }).map(function (r) { return { id: r.id, prof: nm[r.prof_id] || '?', montant: Number(r.montant), par: r.par, par_nom: nm[r.par] || '—' }; });
    var parMode = {}; valides.forEach(function (p) { parMode[p.mode] = (parMode[p.mode] || 0) + Number(p.montant); });
    var enc = sumBy(valides, 'montant'); var dep = sumBy(deps, 'montant'); var paie = sumBy(paies, 'montant');
    return { date: date, operations: ops, depenses: deps, paies_profs: paies, par_encaisseur: personnes(valides, nm), par_depenseur: personnes(deps.map(function (d) { return { par: d.par, montant: d.montant }; }).concat(paies.map(function (d) { return { par: d.par, montant: d.montant }; })), nm),
      par_mode: parMode, encaisse: enc, nb_encaisse: valides.length, annules: annules.length, montant_annules: sumBy(annules, 'montant'), depenses_total: dep, paie_profs_total: paie, sorties: dep + paie, solde: enc - dep - paie, especes: parMode.especes || 0, solde_especes: (parMode.especes || 0) - dep - paie };
  }
  function etat(user, du, au) {
    Users.require_(user, 'compta'); var today = Dates.today(); if (!Dates.isDate(au)) au = today; if (!Dates.isDate(du)) du = au.slice(0, 8) + '01';
    if (du > au) { var tmp = du; du = au; au = tmp; } if (Dates.diffDays(du, au) > 366) throw httpErr_('Période trop longue');
    var nm = nameMap(); var inP = function (d) { return d >= du && d <= au; };
    var pays = Store.readTable('Paiements').filter(function (p) { return p.annule !== '1' && inP(p.date); });
    var deps = Store.readTable('Depenses').filter(function (d) { return inP(d.date); }); var paies = Store.readTable('PayeProfs').filter(function (r) { return inP(r.date_paiement); });
    var parMode = {}; pays.forEach(function (p) { parMode[p.mode] = (parMode[p.mode] || 0) + Number(p.montant); }); var parCat = {}; deps.forEach(function (d) { parCat[d.categorie] = (parCat[d.categorie] || 0) + Number(d.montant); });
    var jours = {}; pays.forEach(function (p) { var x = jours[p.date] = jours[p.date] || { date: p.date, encaisse: 0, sorties: 0 }; x.encaisse += Number(p.montant); });
    deps.forEach(function (d) { var x = jours[d.date] = jours[d.date] || { date: d.date, encaisse: 0, sorties: 0 }; x.sorties += Number(d.montant); }); paies.forEach(function (r) { var x = jours[r.date_paiement] = jours[r.date_paiement] || { date: r.date_paiement, encaisse: 0, sorties: 0 }; x.sorties += Number(r.montant); });
    var enc = sumBy(pays, 'montant'); var dep = sumBy(deps, 'montant'); var paie = sumBy(paies, 'montant');
    return { du: du, au: au, encaisse: enc, nb_paiements: pays.length, depenses: dep, paie_profs: paie, resultat: enc - dep - paie, par_mode: parMode, par_encaisseur: personnes(pays, nm), par_depenseur: personnes(deps.map(function (d) { return { par: d.par, montant: d.montant }; }).concat(paies.map(function (d) { return { par: d.par, montant: d.montant }; })), nm),
      depenses_par_categorie: Object.keys(parCat).map(function (k) { return { categorie: k, montant: parCat[k] }; }).sort(function (a, b) { return b.montant - a.montant; }),
      jours: Object.keys(jours).sort().map(function (k) { return jours[k]; }) };
  }
  // Santé financière du mois en cours (aperçu du tableau de bord de la direction).
  function sante(user) {
    Users.require_(user, 'compta'); var today = Dates.today(); var mois = today.slice(0, 7); var prev = Dates.addMonths(mois, -1);
    var pays = Store.readTable('Paiements').filter(function (p) { return p.annule !== '1'; }); var deps = Store.readTable('Depenses'); var paies = Store.readTable('PayeProfs');
    var enc = function (m) { return sumBy(pays.filter(function (p) { return p.date.slice(0, 7) === m; }), 'montant'); };
    var sor = function (m) { return sumBy(deps.filter(function (d) { return d.date.slice(0, 7) === m; }), 'montant') + sumBy(paies.filter(function (r) { return r.date_paiement.slice(0, 7) === m; }), 'montant'); };
    var o = overview(user, mois); var du = sumBy(o.par_groupe, 'du'); var paye = sumBy(o.par_groupe, 'paye');
    var e = enc(mois); var s = sor(mois); var ep = enc(prev); var jour = journal(user, today);
    var recouvrement = du > 0 ? Math.round(paye / du * 100) : null; var evolution = ep > 0 ? Math.round((e - ep) / ep * 100) : null; var resultat = e - s;
    var alertes = []; if (resultat < 0) alertes.push('resultat_negatif'); if (recouvrement !== null && recouvrement < 70) alertes.push('recouvrement_faible'); if (o.en_retard > 0 && du > 0 && o.en_retard > du * 0.3) alertes.push('retards_eleves');
    if (evolution !== null && evolution <= -20) alertes.push('baisse'); if (e > 0 && s > e * 0.9 && resultat >= 0) alertes.push('depenses_elevees'); if (o.paie_profs_due - o.paie_profs_payee > 0 && Number(today.slice(8)) > 25) alertes.push('paie_profs_a_payer');
    var jours = {}; pays.filter(function (p) { return p.date.slice(0, 7) === mois; }).forEach(function (p) { jours[p.date] = (jours[p.date] || 0) + Number(p.montant); }); var nbj = Number(today.slice(8)); var parJour = []; for (var dj = 1; dj <= nbj; dj += 1) { var kj = mois + '-' + ('0' + dj).slice(-2); parJour.push({ d: kj, e: jours[kj] || 0 }); }
    var niveau = resultat < 0 ? 'critique' : (alertes.length ? 'attention' : 'bon');
    return { mois: mois, niveau: niveau, alertes: alertes, encaisse: e, sorties: s, resultat: resultat, recouvrement: recouvrement, evolution: evolution, en_retard: o.en_retard, nb_retards: o.nb_retards, a_encaisser: o.a_encaisser, serie: o.serie, par_jour: parJour, par_mode: o.par_mode, par_groupe: o.par_groupe, depenses_par_categorie: o.depenses_par_categorie,
      jour: { encaisse: jour.encaisse, nb: jour.nb_encaisse, depenses: jour.sorties, par_encaisseur: jour.par_encaisseur.slice(0, 4), par_depenseur: jour.par_depenseur.slice(0, 4) } };
  }
  return { journal: journal, etat: etat, sante: sante, computeProf: computeProf, payroll: payroll, payProf: payProf, profView: profView, depenses: depenses, depenseSave: depenseSave, depenseRemove: depenseRemove, overview: overview };
})();
