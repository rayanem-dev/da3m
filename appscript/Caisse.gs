/**
 * Caisse et contrôle de l'argent : caisse personnelle du jour (secrétaire), clôture de caisse avec écart signalé à la direction,
 * dérogations : seule la direction annule un paiement ; une secrétaire fait une demande motivée que la direction accorde ou refuse.
 */
var Caisse = (function () {
  function nm() { return Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {}); }
  function admins() { return Users.list().filter(function (u) { return u.role === 'admin' && u.actif === '1'; }).map(function (u) { return u.id; }); }
  function cloture(userId, date) { return Store.readTable('Clotures').filter(function (c) { return c.user_id === userId && c.date === date; })[0] || null; }
  // Caisse du jour de l'utilisateur : uniquement ce qu'il a lui-même encaissé.
  function mine(user, date) {
    Users.require_(user, 'paiements'); date = Dates.isDate(date) ? date : Dates.today();
    var el = Students.list().reduce(function (m, e) { m[e.id] = Students.full(e); return m; }, {});
    var rows = Store.readTable('Paiements').filter(function (p) { return p.par === user.id && p.date === date; });
    var ok = rows.filter(function (p) { return p.annule !== '1'; }); var parMode = {}; ok.forEach(function (p) { parMode[p.mode] = (parMode[p.mode] || 0) + Number(p.montant); });
    var c = cloture(user.id, date);
    return { date: date, operations: rows.map(function (p) { return { id: p.id, recu: p.recu, eleve: el[p.eleve_id] || '?', montant: Number(p.montant), mode: p.mode, annule: p.annule === '1' }; }),
      encaisse: ok.reduce(function (t, p) { return t + Number(p.montant); }, 0), nb: ok.length, annules: rows.length - ok.length, par_mode: parMode, especes: parMode.especes || 0,
      cloture: c ? { compte: Number(c.compte), attendu: Number(c.attendu), ecart: Number(c.ecart), note: c.note } : null };
  }
  function cloturer(user, o) {
    o = o || {}; var date = Dates.today(); var m = mine(user, date); if (m.cloture) throw httpErr_('Caisse déjà clôturée pour aujourd\'hui');
    var compte = Format.num(o.compte, NaN); if (!isFinite(compte) || compte < 0) throw httpErr_('Montant invalide');
    var ecart = Math.round(compte) - m.especes; var rows = Store.readTable('Clotures');
    var r = { id: newId_('K'), date: date, user_id: user.id, attendu: String(m.especes), compte: String(Math.round(compte)), ecart: String(ecart), note: Format.clip(o.note, 160), cree_le: Dates.now() }; rows.push(r); Store.writeTable('Clotures', rows);
    if (ecart !== 0) Notify.toUsers(admins(), 'cloture_ecart', { p: user.nom, a: m.especes, c: Math.round(compte), e: ecart, d: date });
    return { attendu: m.especes, compte: Math.round(compte), ecart: ecart };
  }
  function clotures(user, date) {
    Users.require_(user, 'compta'); date = Dates.isDate(date) ? date : Dates.today(); var n = nm();
    return Store.readTable('Clotures').filter(function (c) { return c.date === date; }).map(function (c) { return { id: c.id, user_id: c.user_id, nom: n[c.user_id] || '—', attendu: Number(c.attendu), compte: Number(c.compte), ecart: Number(c.ecart), note: c.note }; });
  }
  // ----- Dérogations (annulation de paiement) -----
  function demandeAnnulation(user, o) {
    o = o || {}; Users.require_(user, 'paiements'); var p = Store.readTable('Paiements').filter(function (x) { return x.id === o.paiement_id; })[0];
    if (!p) throw httpErr_('Paiement introuvable'); if (p.annule === '1') throw httpErr_('Paiement déjà annulé');
    var motif = Format.clip(o.motif, 160); if (motif.length < 5) throw httpErr_('Expliquez la raison (5 caractères minimum)');
    var rows = Store.readTable('Derogations'); if (rows.some(function (d) { return d.cible_id === p.id && d.statut === 'attente'; })) throw httpErr_('Une demande est déjà en attente pour ce paiement');
    var r = { id: newId_('D'), type: 'annulation_paiement', cible_id: p.id, demandeur_id: user.id, motif: motif, statut: 'attente', cree_le: Dates.now(), decideur_id: '', reponse: '', date_decision: '' };
    rows.push(r); Store.writeTable('Derogations', rows);
    Notify.toUsers(admins(), 'derogation_demande', { p: user.nom, r: p.recu, m: Number(p.montant), mo: motif }); return r;
  }
  function list(user) {
    if (!Users.isStaff(user)) throw httpErr_('Accès refusé', 'FORBIDDEN'); var n = nm(); var pay = Store.readTable('Paiements').reduce(function (m, p) { m[p.id] = p; return m; }, {});
    var el = Students.list().reduce(function (m, e) { m[e.id] = Students.full(e); return m; }, {});
    return Store.readTable('Derogations').filter(function (d) { return user.role === 'admin' || d.demandeur_id === user.id; }).sort(function (a, b) { return a.cree_le < b.cree_le ? 1 : -1; }).slice(0, 60).map(function (d) {
      var p = pay[d.cible_id] || {}; return { id: d.id, statut: d.statut, motif: d.motif, reponse: d.reponse, cree_le: d.cree_le, demandeur: n[d.demandeur_id] || '—', decideur: n[d.decideur_id] || '', recu: p.recu || '', montant: Number(p.montant || 0), date_paiement: p.date || '', eleve: el[p.eleve_id] || '' };
    });
  }
  function pending(user) { return user.role === 'admin' ? Store.readTable('Derogations').filter(function (d) { return d.statut === 'attente'; }).length : 0; }
  function repondre(actor, id, accepter, reponse) {
    if (actor.role !== 'admin') throw httpErr_('Accès refusé', 'FORBIDDEN');
    var rows = Store.readTable('Derogations'); var d = rows.filter(function (x) { return x.id === id; })[0]; if (!d || d.statut !== 'attente') throw httpErr_('Demande introuvable ou déjà traitée');
    reponse = Format.clip(reponse, 160); var p = Store.readTable('Paiements').filter(function (x) { return x.id === d.cible_id; })[0];
    if (accepter) Billing.cancelPayment(actor, d.cible_id, d.motif + ' (dérogation accordée)');
    d.statut = accepter ? 'accordee' : 'refusee'; d.decideur_id = actor.id; d.reponse = reponse; d.date_decision = Dates.now(); Store.writeTable('Derogations', rows);
    Notify.toUsers([d.demandeur_id], 'derogation_reponse', { ok: accepter ? 1 : 0, r: p ? p.recu : '', rep: reponse }); return d;
  }
  return { mine: mine, cloturer: cloturer, clotures: clotures, demandeAnnulation: demandeAnnulation, list: list, pending: pending, repondre: repondre };
})();
