/**
 * Facturation : sessions (paquets de N séances), échéances par élève, paiements hors ligne, soldes, reçus numérotés.
 * Une échéance = un élève × un groupe × un cycle (session de N séances, mois, ou séance). Le cycle est calculé sur les séances
 * non annulées du groupe : annuler ou ajouter une séance décale automatiquement les cycles. Un élève qui arrive en cours de session
 * paye au prorata des séances restantes ; la session suivante est entière.
 */
var Billing = (function () {
  function cycleKey(g, pos, s) {
    var N = Math.max(1, Number(g.seances_session) || 8);
    if (g.facturation === 'mois') return s.date.slice(0, 7);
    if (g.facturation === 'seance') return String(pos + 1);
    return String(Math.floor(pos / N) + 1);
  }
  function remiseOf(e, ins) { return Math.min(100, Math.max(0, (Number(e.remise) || 0) + (Number(ins.remise) || 0))); }

  // Recalcule les échéances (filtre : { eleve_id, groupe_id }). Les échéances figées (montant fixé à la main) gardent leur montant.
  function sync(filter) {
    filter = filter || {}; var p = Params.get(); var prorata = p.prorata === '1';
    var groups = Groups.list().filter(function (g) { return g.actif === '1' && g.facturation !== 'libre' && (!filter.groupe_id || g.id === filter.groupe_id); });
    var eleves = Students.list().reduce(function (m, e) { m[e.id] = e; return m; }, {});
    var ins = Store.readTable('Inscriptions').filter(function (i) { return i.statut === 'active' && i.libre !== '1' && (!filter.eleve_id || i.eleve_id === filter.eleve_id) && eleves[i.eleve_id] && eleves[i.eleve_id].actif === '1'; });
    var rows = Store.readTable('Echeances'); var byKey = {}; rows.forEach(function (r) { byKey[r.eleve_id + '|' + r.groupe_id + '|' + r.cycle] = r; });
    var seen = {}; var changed = false;
    groups.forEach(function (g) {
      var ordered = Seances.ordered(g.id); if (!ordered.length) return;
      var cycles = {}; var order = [];
      ordered.forEach(function (s, pos) { var k = cycleKey(g, pos, s); if (!cycles[k]) { cycles[k] = []; order.push(k); } cycles[k].push(s); });
      var N = Math.max(1, Number(g.seances_session) || 8); var tarif = Number(g.tarif) || 0;
      ins.filter(function (i) { return i.groupe_id === g.id; }).forEach(function (i) {
        var e = eleves[i.eleve_id];
        order.forEach(function (k) {
          var list = cycles[k];
          var before = list.filter(function (s) { return s.date < i.debut; }).length;
          var after = i.fin ? list.filter(function (s) { return s.date > i.fin; }).length : 0;
          var total = g.facturation === 'session' ? Math.max(N, list.length) : g.facturation === 'seance' ? 1 : list.length;
          var nb = total - before - after; if (nb <= 0) return;
          var du = tarif;
          if (g.facturation !== 'seance' && prorata && nb < total) du = Math.round(tarif * nb / total);
          var r = remiseOf(e, i); if (r) du = Math.round(du * (1 - r / 100));
          var key = i.eleve_id + '|' + g.id + '|' + k; seen[key] = 1;
          var ex = byKey[key];
          var first = list[0].date; var last = list[list.length - 1].date;
          var start = first < i.debut ? i.debut : first;
          if (!ex) { ex = { id: newId_('Q'), eleve_id: i.eleve_id, groupe_id: g.id, cycle: k, debut: start, fin: last, nb: String(nb), nb_total: String(total), du: String(du), libre: '0', fige: '0', rappel: '', note: '' }; rows.push(ex); byKey[key] = ex; changed = true; }
          else if (ex.fige !== '1') { var nv = [start, last, String(nb), String(total), String(du)]; if ([ex.debut, ex.fin, ex.nb, ex.nb_total, ex.du].join('|') !== nv.join('|')) { ex.debut = nv[0]; ex.fin = nv[1]; ex.nb = nv[2]; ex.nb_total = nv[3]; ex.du = nv[4]; changed = true; } }
        });
      });
    });
    // Échéances qui n'existent plus (cycle supprimé, inscription terminée) : supprimées si rien n'a été payé, sinon figées.
    var paid = {}; Store.readTable('Paiements').forEach(function (x) { if (x.annule !== '1' && x.echeance_id) paid[x.echeance_id] = 1; });
    var scope = function (r) { return (!filter.eleve_id || r.eleve_id === filter.eleve_id) && (!filter.groupe_id || r.groupe_id === filter.groupe_id); };
    var next = rows.filter(function (r) {
      if (!scope(r) || seen[r.eleve_id + '|' + r.groupe_id + '|' + r.cycle]) return true;
      if (paid[r.id]) { if (r.fige !== '1') { r.fige = '1'; changed = true; } return true; }
      changed = true; return false;
    });
    if (changed) Store.writeTable('Echeances', next);
    return changed;
  }

  // Répartition des paiements : d'abord ceux rattachés à une échéance, puis le reste à la plus ancienne échéance impayée.
  function allocate(eleveId) {
    var ech = Store.readTable('Echeances').filter(function (r) { return r.eleve_id === eleveId; }).sort(function (a, b) { return a.debut < b.debut ? -1 : a.debut > b.debut ? 1 : 0; });
    var pays = Store.readTable('Paiements').filter(function (x) { return x.eleve_id === eleveId && x.annule !== '1'; });
    var paye = {}; var pool = 0;
    ech.forEach(function (r) { paye[r.id] = 0; });
    pays.forEach(function (x) {
      var m = Number(x.montant) || 0;
      if (x.echeance_id && paye[x.echeance_id] !== undefined) {
        var du = Number(ech.filter(function (r) { return r.id === x.echeance_id; })[0].du) || 0;
        var take = Math.min(m, Math.max(0, du - paye[x.echeance_id])); paye[x.echeance_id] += take; pool += m - take;
      } else pool += m;
    });
    ech.forEach(function (r) { if (pool <= 0) return; var du = Number(r.du) || 0; var take = Math.min(pool, Math.max(0, du - paye[r.id])); paye[r.id] += take; pool -= take; });
    return { paye: paye, surplus: pool, echeances: ech };
  }
  function statutOf(r, paye, today) {
    var du = Number(r.du) || 0; var reste = Math.max(0, du - paye);
    if (reste <= 0) return 'paye';
    if (r.debut < today) return paye > 0 ? 'partiel_retard' : 'retard';
    if (r.debut <= Dates.addDays(today, 7)) return paye > 0 ? 'partiel' : 'impaye';
    return paye > 0 ? 'partiel' : 'a_venir';
  }
  function decorate(eleveIds) {
    var today = Dates.today(); var out = [];
    var eleves = Students.list().reduce(function (m, e) { m[e.id] = e; return m; }, {});
    var groups = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    eleveIds.forEach(function (id) {
      var a = allocate(id);
      a.echeances.forEach(function (r) {
        var du = Number(r.du) || 0; var paye = a.paye[r.id] || 0; var e = eleves[id]; var g = groups[r.groupe_id] || {};
        out.push({ id: r.id, eleve_id: id, eleve: e ? Students.full(e) : '?', groupe_id: r.groupe_id, groupe: g.nom || '?', cycle: r.cycle, debut: r.debut, fin: r.fin, nb: Number(r.nb), nb_total: Number(r.nb_total), partielle: Number(r.nb) < Number(r.nb_total), du: du, paye: paye, reste: Math.max(0, du - paye), statut: statutOf(r, paye, today), fige: r.fige === '1', note: r.note, parent_id: e ? e.parent_id : '' });
      });
    });
    return out;
  }
  function soldes() {
    var today = Dates.today(); var res = {};
    var ids = {}; Store.readTable('Echeances').forEach(function (r) { ids[r.eleve_id] = 1; });
    decorate(Object.keys(ids)).forEach(function (d) {
      var s = res[d.eleve_id] = res[d.eleve_id] || { du: 0, paye: 0, reste: 0, retard: 0 };
      if (d.debut <= Dates.addDays(today, 7)) { s.du += d.du; s.paye += d.paye; s.reste += d.reste; if (d.debut < today) s.retard += d.reste; }
    });
    return res;
  }
  function mayView(user) { return Users.has(user, 'paiements') || Users.has(user, 'compta'); }
  // Liste des échéances (filtres : statut, groupe, eleve, mois).
  function echeances(user, f) {
    f = f || {}; var ids;
    if (user.role === 'parent') ids = Students.visible(user).map(function (e) { return e.id; });
    else if (mayView(user)) ids = f.eleve_id ? [f.eleve_id] : Students.list().map(function (e) { return e.id; });
    else throw httpErr_('Accès refusé', 'FORBIDDEN');
    if (user.role === 'parent' && f.eleve_id) ids = ids.filter(function (i) { return i === f.eleve_id; });
    var list = decorate(ids);
    if (f.groupe_id) list = list.filter(function (d) { return d.groupe_id === f.groupe_id; });
    if (f.statut === 'impayes') list = list.filter(function (d) { return d.reste > 0 && d.statut !== 'a_venir'; });
    else if (f.statut) list = list.filter(function (d) { return d.statut === f.statut; });
    if (f.mois) list = list.filter(function (d) { return d.debut.slice(0, 7) === f.mois; });
    list.sort(function (a, b) { return a.debut < b.debut ? -1 : a.debut > b.debut ? 1 : a.eleve.localeCompare(b.eleve); });
    var pro = Users.has(user, 'paiements');
    if (!pro) list.forEach(function (d) { delete d.parent_id; });
    return list;
  }
  function payments(user, f) {
    f = f || {}; var eleves = Students.list().reduce(function (m, e) { m[e.id] = e; return m; }, {});
    var rows = Store.readTable('Paiements');
    if (user.role === 'parent') { var ids = Students.visible(user).map(function (e) { return e.id; }); rows = rows.filter(function (p) { return ids.indexOf(p.eleve_id) >= 0 && p.annule !== '1'; }); }
    else if (!mayView(user)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    if (f.eleve_id) rows = rows.filter(function (p) { return p.eleve_id === f.eleve_id; });
    if (f.mois) rows = rows.filter(function (p) { return p.date.slice(0, 7) === f.mois; });
    var users = Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {});
    return rows.map(function (p) { return Object.assign({}, p, { montant: Number(p.montant) || 0, eleve: eleves[p.eleve_id] ? Students.full(eleves[p.eleve_id]) : '?', par_nom: users[p.par] || '' }); }).sort(function (a, b) { return a.date < b.date ? 1 : a.date > b.date ? -1 : (a.recu < b.recu ? 1 : -1); });
  }
  function pay(actor, o) {
    Users.require_(actor, 'paiements'); o = o || {};
    var e = Students.get(o.eleve_id); if (!e) throw httpErr_('Élève introuvable');
    var m = Format.num(o.montant, NaN); var libre = o.libre === true;
    if (!isFinite(m) || m < 0 || (m === 0 && !libre)) throw httpErr_('Montant invalide');
    if (m > 10000000) throw httpErr_('Montant trop élevé');
    var mode = libre && m === 0 ? 'aucun' : (CFG.MODES_PAIEMENT.indexOf(o.mode) >= 0 ? o.mode : 'especes');
    if (o.echeance_id && !Store.readTable('Echeances').some(function (r) { return r.id === o.echeance_id && r.eleve_id === e.id; })) throw httpErr_('Échéance introuvable');
    var date = Dates.isDate(o.date) ? o.date : Dates.today(); if (date > Dates.addDays(Dates.today(), 1)) throw httpErr_('Date dans le futur');
    var rows = Store.readTable('Paiements');
    var p = { id: newId_('Y'), eleve_id: e.id, echeance_id: o.echeance_id || '', montant: String(m), mode: mode, date: date, recu: Params.nextReceipt(), par: actor.id, note: Format.clip(o.note, 160), annule: '0' };
    rows.push(p); Store.writeTable('Paiements', rows);
    if (e.parent_id && m > 0) Notify.toUsers([e.parent_id], 'paiement_recu', { e: e.prenom || e.nom, m: m, r: p.recu }, { cle: 'pay_' + p.id });
    return p;
  }
  function cancelPayment(actor, id, raison) {
    Users.require_(actor, 'paiements');
    if (actor.role !== 'admin') throw httpErr_("Dérogation de la direction requise : envoyez une demande d'annulation", 'FORBIDDEN'); // seule la direction annule un paiement
    var rows = Store.readTable('Paiements'); var p = rows.filter(function (x) { return x.id === id; })[0];
    if (!p) throw httpErr_('Paiement introuvable');
    p.annule = '1'; p.note = (p.note ? p.note + ' · ' : '') + 'Annulé par ' + actor.nom + ' le ' + Dates.today() + ' : ' + Format.clip(raison, 100); Store.writeTable('Paiements', rows); return p;
  }
  function setEcheance(actor, id, patch) {
    Users.require_(actor, 'paiements'); patch = patch || {};
    var rows = Store.readTable('Echeances'); var r = rows.filter(function (x) { return x.id === id; })[0];
    if (!r) throw httpErr_('Échéance introuvable');
    if (patch.du !== undefined) { var du = Format.num(patch.du, NaN); if (!isFinite(du) || du < 0) throw httpErr_('Montant invalide'); r.du = String(Math.round(du)); r.fige = '1'; }
    if (patch.fige === false) r.fige = '0';
    if (patch.note !== undefined) r.note = Format.clip(patch.note, 160);
    Store.writeTable('Echeances', rows); if (r.fige === '0') sync({ eleve_id: r.eleve_id }); return r;
  }
  // Reçu : données prêtes à imprimer (staff ou parent concerné).
  function receipt(user, id) {
    var p = Store.readTable('Paiements').filter(function (x) { return x.id === id; })[0]; if (!p) throw httpErr_('Paiement introuvable');
    var e = Students.get(p.eleve_id);
    if (user.role === 'parent') { if (!e || e.parent_id !== user.id) throw httpErr_('Accès refusé', 'FORBIDDEN'); } else if (!mayView(user)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var par = e && e.parent_id ? Users.get(e.parent_id) : null; var prm = Params.get();
    var lignes = []; if (p.echeance_id) { var d = decorate([p.eleve_id]).filter(function (x) { return x.id === p.echeance_id; })[0]; if (d) lignes.push({ libelle: d.groupe + ' — ' + (d.nb) + '/' + d.nb_total + ' séances', du: d.du }); }
    var solde = (soldes()[p.eleve_id] || { reste: 0 }).reste;
    return { numero: p.recu, date: p.date, montant: Number(p.montant), mode: p.mode, annule: p.annule === '1', eleve: e ? Students.full(e) : '?', parent: par ? par.nom : '', ecole: { nom: prm.nom, adresse: prm.adresse, tel: prm.tel, ville: prm.ville, logo: prm.logo }, lignes: lignes, reste: solde, note: p.note };
  }
  // Sessions restantes d'un élève dans un groupe : séances de la session en cours (pour l'écran « suivi des sessions »).
  function studentSessions(user, eleveId) {
    Students.must(user, eleveId); var today = Dates.today();
    var d = decorate([eleveId]); var p = Params.get(); var pres = Store.readTable('Presences').filter(function (x) { return x.eleve_id === eleveId; });
    var seances = Seances.list().reduce(function (m, s) { m[s.id] = s; return m; }, {});
    var credits = {};
    pres.forEach(function (x) { var s = seances[x.seance_id]; if (!s) return; var c = p.absence_regle === 'jamais' ? (x.statut === 'absent' || x.statut === 'justifie') : p.absence_regle === 'justifiee_credit' ? x.statut === 'justifie' : false; if (c) credits[s.groupe_id] = (credits[s.groupe_id] || 0) + 1; });
    var parGroupe = {};
    d.forEach(function (x) { if (x.debut <= today && x.fin >= today) parGroupe[x.groupe_id] = x; });
    return { echeances: d, courantes: Object.keys(parGroupe).map(function (k) { return parGroupe[k]; }), credits: credits };
  }
  // Relances automatiques : pour chaque échéance non payée, un message aux jours réglés (avant / après le début de la session).
  function relances() {
    var today = Dates.today(); var offs = Params.relanceJours(); if (!offs.length) return 0;
    var rows = Store.readTable('Echeances'); var sent = 0; var changed = false;
    var ids = {}; rows.forEach(function (r) { ids[r.eleve_id] = 1; });
    var dec = decorate(Object.keys(ids)).reduce(function (m, d) { m[d.id] = d; return m; }, {});
    rows.forEach(function (r) {
      var d = dec[r.id]; if (!d || d.reste <= 0) return;
      var e = Students.get(r.eleve_id); if (!e || !e.parent_id) return;
      var delta = Dates.diffDays(r.debut, today); // négatif : avant le début
      var hit = offs.filter(function (o) { return o === delta; })[0];
      if (hit === undefined || r.rappel === String(today)) return;
      var type = delta < 0 ? 'avant' : delta === 0 ? 'jour' : 'retard';
      Notify.toUsers([e.parent_id], 'paiement_du', { e: e.prenom || e.nom, m: d.reste, d: r.debut, j: Math.abs(delta), q: type }, { cle: 'due_' + r.id + '_' + delta });
      r.rappel = String(today); sent += 1; changed = true;
    });
    if (changed) Store.writeTable('Echeances', rows);
    return sent;
  }
  return { sync: sync, allocate: allocate, decorate: decorate, soldes: soldes, echeances: echeances, payments: payments, pay: pay, cancelPayment: cancelPayment, setEcheance: setEcheance, receipt: receipt, studentSessions: studentSessions, relances: relances, mayView: mayView };
})();
