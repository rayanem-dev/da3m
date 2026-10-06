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
  return { computeProf: computeProf, payroll: payroll, payProf: payProf, profView: profView, depenses: depenses, depenseSave: depenseSave, depenseRemove: depenseRemove, overview: overview };
})();
