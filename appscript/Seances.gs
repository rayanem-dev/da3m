/** Séances : génération depuis les créneaux hebdomadaires, annulation, déplacement, rattrapage, calendrier, demandes des profs. */
var Seances = (function () {
  function list() { return Store.readTable('Seances'); }
  function get(id) { return list().filter(function (s) { return s.id === id; })[0] || null; }
  function vacances() { try { return JSON.parse(Params.get().vacances || '[]'); } catch (e) { return []; } }
  function enVacances(date, vac) { return vac.some(function (v) { return date >= v.du && date <= v.au; }); }
  function key(s) { return s.groupe_id + '|' + s.date + '|' + s.debut; }

  // Crée les séances manquantes d'un groupe (jusqu'à l'horizon réglé, ou la fin du groupe).
  function generate(groupeId, horizonEnd) {
    var g = Groups.get(groupeId); if (!g || g.actif !== '1') return 0;
    var slots = Groups.slots(g); if (!slots.length) return 0;
    var today = Dates.today(); var weeks = Math.max(1, Number(Params.get().horizon_semaines) || 8);
    var from = g.debut > Dates.addDays(today, -400) ? g.debut : Dates.addDays(today, -400);
    var to = horizonEnd || Dates.addDays(today, weeks * 7); if (g.fin && g.fin < to) to = g.fin;
    if (from > to) return 0;
    var rows = list(); var have = {}; rows.forEach(function (s) { if (s.groupe_id === g.id) have[key(s)] = 1; });
    var vac = vacances(); var n = 0;
    for (var d = from; d <= to; d = Dates.addDays(d, 1)) {
      if (enVacances(d, vac)) continue;
      var dw = Dates.dow(d);
      slots.forEach(function (sl) {
        if (sl.j !== dw) return;
        var s = { id: newId_('S'), groupe_id: g.id, date: d, debut: sl.h, fin: sl.f, salle_id: sl.salle_id || g.salle_id || '', prof_id: g.prof_id, statut: 'prevue', motif: '', rattrapage: '0', note: '' };
        if (have[key(s)]) return;
        rows.push(s); have[key(s)] = 1; n += 1;
      });
    }
    if (n) Store.writeTable('Seances', rows);
    return n;
  }
  function generateAll() { var n = 0; Groups.list().forEach(function (g) { n += generate(g.id); }); return n; }

  // Les créneaux du groupe ont changé : les séances futures automatiques sont recalculées et les familles prévenues.
  function applySlotChange(groupeId, oldSlotsRaw) {
    var g = Groups.get(groupeId); if (!g) return;
    var changed = String(oldSlotsRaw || '') !== String(g.creneaux || '');
    var today = Dates.today(); var pres = {}; Store.readTable('Presences').forEach(function (p) { pres[p.seance_id] = 1; });
    var rows = list();
    var keep = rows.filter(function (s) { return !(s.groupe_id === groupeId && s.date >= today && s.statut === 'prevue' && s.motif === '' && s.rattrapage !== '1' && !pres[s.id]); });
    var removed = rows.length - keep.length;
    if (removed) Store.writeTable('Seances', keep);
    var n = generate(groupeId);
    if (changed && (removed || n)) Notify.toGroup(groupeId, 'horaire', { g: g.nom }, { include_prof: true });
    return { retirees: removed, creees: n };
  }
  function overlaps(a, b) { return a.date === b.date && Dates.minutes(a.debut) < Dates.minutes(b.fin) && Dates.minutes(b.debut) < Dates.minutes(a.fin); }
  function conflicts(cand, ignoreId) {
    var out = [];
    list().forEach(function (s) {
      if (s.statut === 'annulee' || s.id === ignoreId || s.date !== cand.date || !overlaps(s, cand)) return;
      if (cand.prof_id && s.prof_id === cand.prof_id) out.push({ type: 'prof', seance: s.id, groupe_id: s.groupe_id });
      if (cand.salle_id && s.salle_id === cand.salle_id) out.push({ type: 'salle', seance: s.id, groupe_id: s.groupe_id });
    });
    return out;
  }
  function conflictsOfGroup(groupeId) {
    var today = Dates.today(); var rows = list().filter(function (s) { return s.date >= today && s.statut !== 'annulee'; }); var out = []; var seen = {};
    rows.filter(function (s) { return s.groupe_id === groupeId; }).forEach(function (s) {
      rows.forEach(function (o) {
        if (o.id === s.id || o.groupe_id === groupeId || !overlaps(s, o)) return;
        var t = (s.prof_id && s.prof_id === o.prof_id) ? 'prof' : (s.salle_id && s.salle_id === o.salle_id) ? 'salle' : '';
        if (t && !seen[s.id + o.id]) { seen[s.id + o.id] = 1; seen[o.id + s.id] = 1; out.push({ type: t, date: s.date, debut: s.debut, groupe_id: s.groupe_id, autre_groupe_id: o.groupe_id }); }
      });
    });
    return out;
  }
  function mayManage(actor, g) { return Users.has(actor, 'planning'); }
  function validTimes(o) {
    if (!Dates.isDate(o.date)) throw httpErr_('Date invalide');
    if (!Dates.isTime(o.debut) || !Dates.isTime(o.fin)) throw httpErr_('Heures invalides (HH:MM)');
    if (Dates.minutes(o.fin) <= Dates.minutes(o.debut)) throw httpErr_('La fin doit être après le début');
  }
  function add(actor, o) {
    if (!mayManage(actor)) throw httpErr_('Accès refusé', 'FORBIDDEN'); o = o || {};
    var g = Groups.get(o.groupe_id); if (!g) throw httpErr_('Groupe introuvable'); validTimes(o);
    var s = { id: newId_('S'), groupe_id: g.id, date: o.date, debut: Dates.normTime(o.debut), fin: Dates.normTime(o.fin), salle_id: o.salle_id || g.salle_id || '', prof_id: o.prof_id || g.prof_id, statut: 'prevue', motif: 'manuel', rattrapage: o.rattrapage ? '1' : '0', note: Format.clip(o.note, 200) };
    var c = conflicts(s); if (c.length && !o.forcer) { var e = httpErr_('Conflit de ' + (c[0].type === 'prof' ? 'prof' : 'salle') + ' à cette heure', 'CONFLICT'); throw e; }
    var rows = list(); rows.push(s); Store.writeTable('Seances', rows);
    Billing.sync({ groupe_id: g.id });
    Notify.toGroup(g.id, 'horaire', { g: g.nom, d: s.date, h: s.debut, nouveau: 1 }, { include_prof: true });
    return s;
  }
  function cancel(actor, id, motif, silent) {
    var rows = list(); var s = rows.filter(function (x) { return x.id === id; })[0];
    if (!s) throw httpErr_('Séance introuvable');
    if (!mayManage(actor)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    if (s.statut === 'annulee') return s;
    s.statut = 'annulee'; s.motif = s.motif === 'manuel' ? 'manuel' : (Format.clip(motif, 120) || 'annulée');
    s.note = Format.clip(motif, 200) || s.note;
    Store.writeTable('Seances', rows); Billing.sync({ groupe_id: s.groupe_id });
    if (!silent) Notify.toGroup(s.groupe_id, 'horaire', { g: (Groups.get(s.groupe_id) || {}).nom, d: s.date, h: s.debut, annule: 1, m: motif || '' }, { include_prof: true });
    return s;
  }
  // Déplacement = annulation de l'ancienne séance + création de la nouvelle (l'historique reste lisible).
  function move(actor, id, o) {
    o = o || {}; var s0 = get(id); if (!s0) throw httpErr_('Séance introuvable');
    if (!mayManage(actor)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var cand = { date: o.date || s0.date, debut: o.debut || s0.debut, fin: o.fin || s0.fin }; validTimes(cand);
    cand.salle_id = o.salle_id !== undefined ? o.salle_id : s0.salle_id; cand.prof_id = o.prof_id || s0.prof_id;
    var c = conflicts(cand, id); if (c.length && !o.forcer) throw httpErr_('Conflit de ' + (c[0].type === 'prof' ? 'prof' : 'salle') + ' à cette heure', 'CONFLICT');
    var rows = list(); var s = rows.filter(function (x) { return x.id === id; })[0];
    s.statut = 'annulee'; s.motif = 'manuel'; s.note = 'Déplacée vers le ' + Dates.frDate(cand.date) + ' ' + cand.debut;
    var n = { id: newId_('S'), groupe_id: s.groupe_id, date: cand.date, debut: Dates.normTime(cand.debut), fin: Dates.normTime(cand.fin), salle_id: cand.salle_id, prof_id: cand.prof_id, statut: 'prevue', motif: 'manuel', rattrapage: s.rattrapage, note: 'Déplacée du ' + Dates.frDate(s.date) + ' ' + s.debut };
    rows.push(n); Store.writeTable('Seances', rows); Billing.sync({ groupe_id: s.groupe_id });
    Notify.toGroup(s.groupe_id, 'horaire', { g: (Groups.get(s.groupe_id) || {}).nom, d: n.date, h: n.debut, ancien_d: s.date, ancien_h: s.debut, deplace: 1 }, { include_prof: true });
    return n;
  }
  // Séances visibles pour l'utilisateur entre deux dates, avec le décor (groupe, matière, couleur, prof, salle).
  function between(user, from, to) {
    var groups = Groups.visible(user).reduce(function (m, g) { m[g.id] = g; return m; }, {});
    var mat = Store.readTable('Matieres').reduce(function (m, x) { m[x.id] = x; return m; }, {});
    var salles = Store.readTable('Salles').reduce(function (m, x) { m[x.id] = x.nom; return m; }, {});
    var users = Users.list().reduce(function (m, x) { m[x.id] = x.nom; return m; }, {});
    var kids = user.role === 'parent' ? Students.visible(user) : [];
    var kidIns = Store.readTable('Inscriptions').filter(function (i) { return i.statut === 'active' && kids.some(function (k) { return k.id === i.eleve_id; }); });
    var pres = user.role === 'parent' ? Store.readTable('Presences') : [];
    return list().filter(function (s) { return s.date >= from && s.date <= to && groups[s.groupe_id] && (user.role !== 'prof' || s.prof_id === user.id || groups[s.groupe_id].prof_id === user.id); }).map(function (s) {
      var g = groups[s.groupe_id]; var m = mat[g.matiere_id] || {};
      var out = { id: s.id, groupe_id: s.groupe_id, groupe: g.nom, matiere: m.nom || '', couleur: g.couleur || m.couleur || '#2563eb', date: s.date, debut: s.debut, fin: s.fin, salle: salles[s.salle_id] || '', prof: users[s.prof_id] || '', statut: s.statut, motif: s.motif === 'manuel' ? '' : s.motif, note: s.note, rattrapage: s.rattrapage, type: g.type };
      if (user.role === 'parent') {
        out.enfants = kidIns.filter(function (i) { return i.groupe_id === s.groupe_id; }).map(function (i) { var k = kids.filter(function (x) { return x.id === i.eleve_id; })[0]; var p = pres.filter(function (x) { return x.seance_id === s.id && x.eleve_id === i.eleve_id; })[0]; return { id: k.id, nom: k.prenom || k.nom, presence: p ? p.statut : '' }; });
      }
      return out;
    }).sort(function (a, b) { return a.date < b.date ? -1 : a.date > b.date ? 1 : Dates.minutes(a.debut) - Dates.minutes(b.debut); });
  }
  // Calendrier unique de l'école : séances + annonces datées (événements) visibles pour l'utilisateur.
  function calendar(user, from, to) {
    if (!Dates.isDate(from) || !Dates.isDate(to)) throw httpErr_('Période invalide');
    if (Dates.diffDays(from, to) > 120) throw httpErr_('Période trop longue');
    return { seances: between(user, from, to), evenements: Annonces.events(user, from, to), vacances: vacances().filter(function (v) { return v.au >= from && v.du <= to; }), semaine_debut: CFG.WEEK_START };
  }
  // ----- Demandes des profs (annuler / déplacer) validées par la direction -----
  function demandeCreate(prof, o) {
    o = o || {}; var s = get(o.seance_id);
    if (!s || s.prof_id !== prof.id) throw httpErr_('Séance introuvable');
    var type = o.type === 'deplacer' ? 'deplacer' : 'annuler';
    if (type === 'deplacer') validTimes({ date: o.date, debut: o.debut, fin: o.fin });
    var rows = Store.readTable('Demandes');
    var d = { id: newId_('D'), prof_id: prof.id, seance_id: s.id, type: type, date: type === 'deplacer' ? o.date : '', debut: type === 'deplacer' ? Dates.normTime(o.debut) : '', fin: type === 'deplacer' ? Dates.normTime(o.fin) : '', motif: Format.clip(o.motif, 200), statut: 'attente', cree_le: Dates.today(), reponse: '' };
    rows.push(d); Store.writeTable('Demandes', rows);
    Notify.toStaff('planning', 'horaire_demande', { p: prof.nom, g: (Groups.get(s.groupe_id) || {}).nom, d: s.date, t: type });
    return d;
  }
  function demandes(user) {
    var rows = Store.readTable('Demandes'); var users = Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {});
    if (user.role === 'prof') rows = rows.filter(function (d) { return d.prof_id === user.id; }); else if (!Users.has(user, 'planning')) throw httpErr_('Accès refusé', 'FORBIDDEN');
    return rows.map(function (d) { var s = get(d.seance_id) || {}; var g = Groups.get(s.groupe_id) || {}; return Object.assign({}, d, { prof_nom: users[d.prof_id] || '', groupe: g.nom || '', seance_date: s.date, seance_debut: s.debut }); }).sort(function (a, b) { return a.cree_le < b.cree_le ? 1 : -1; });
  }
  function demandeRepondre(actor, id, accepter, reponse) {
    if (!Users.has(actor, 'planning')) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var rows = Store.readTable('Demandes'); var d = rows.filter(function (x) { return x.id === id; })[0];
    if (!d || d.statut !== 'attente') throw httpErr_('Demande introuvable ou déjà traitée');
    if (accepter) { if (d.type === 'annuler') cancel(actor, d.seance_id, d.motif || 'Demande du prof'); else move(actor, d.seance_id, { date: d.date, debut: d.debut, fin: d.fin, forcer: true }); }
    d.statut = accepter ? 'acceptee' : 'refusee'; d.reponse = Format.clip(reponse, 200); Store.writeTable('Demandes', rows);
    Notify.toUsers([d.prof_id], 'horaire_reponse', { ok: accepter ? 1 : 0, r: d.reponse });
    return d;
  }
  // Rang d'une séance parmi les séances non annulées du groupe (sert à la facturation par session).
  function ordered(groupeId) {
    return list().filter(function (s) { return s.groupe_id === groupeId && s.statut !== 'annulee'; }).sort(function (a, b) { return a.date < b.date ? -1 : a.date > b.date ? 1 : Dates.minutes(a.debut) - Dates.minutes(b.debut); });
  }
  return { list: list, get: get, generate: generate, generateAll: generateAll, applySlotChange: applySlotChange, conflicts: conflicts, conflictsOfGroup: conflictsOfGroup, add: add, cancel: cancel, move: move, between: between, calendar: calendar, demandeCreate: demandeCreate, demandes: demandes, demandeRepondre: demandeRepondre, ordered: ordered, vacances: vacances };
})();
