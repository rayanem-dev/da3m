/** Appel (présences) : présent / absent / retard / justifié ; visible par les parents ; notifie les absences. */
var Presences = (function () {
  var STATUTS = ['present', 'absent', 'retard', 'justifie'];
  function mayMark(user, s) {
    if (Users.has(user, 'planning')) return true;
    return user.role === 'prof' && (s.prof_id === user.id || (Groups.get(s.groupe_id) || {}).prof_id === user.id);
  }
  // Fiche d'appel d'une séance : élèves inscrits + statut déjà saisi.
  function sheet(user, seanceId) {
    var s = Seances.get(seanceId); if (!s || !mayMark(user, s)) throw httpErr_('Séance introuvable', 'FORBIDDEN');
    var g = Groups.get(s.groupe_id); var pres = Store.readTable('Presences').filter(function (p) { return p.seance_id === seanceId; });
    var eleves = Store.readTable('Inscriptions').filter(function (i) { return i.groupe_id === s.groupe_id && i.statut === 'active' && i.debut <= s.date && (!i.fin || i.fin >= s.date); });
    var byId = Students.list().reduce(function (m, e) { m[e.id] = e; return m; }, {});
    return { seance: s, groupe: g.nom, eleves: eleves.filter(function (i) { return byId[i.eleve_id]; }).map(function (i) { var p = pres.filter(function (x) { return x.eleve_id === i.eleve_id; })[0]; return { id: i.eleve_id, nom_complet: Students.full(byId[i.eleve_id]), statut: p ? p.statut : '', note: p ? p.note : '' }; }).sort(function (a, b) { return a.nom_complet.localeCompare(b.nom_complet, 'fr', { sensitivity: 'base' }); }) };
  }
  function mark(user, seanceId, items) {
    var s = Seances.get(seanceId); if (!s || !mayMark(user, s)) throw httpErr_('Séance introuvable', 'FORBIDDEN');
    if (s.statut === 'annulee') throw httpErr_('Séance annulée');
    if (s.date > Dates.today()) throw httpErr_("Impossible de faire l'appel d'une séance à venir");
    var rows = Store.readTable('Presences'); var absents = [];
    (items || []).forEach(function (it) {
      if (STATUTS.indexOf(it.statut) < 0) return;
      var p = rows.filter(function (x) { return x.seance_id === seanceId && x.eleve_id === it.eleve_id; })[0];
      var wasAbsent = p && (p.statut === 'absent' || p.statut === 'justifie');
      if (!p) { p = { id: newId_('P'), seance_id: seanceId, eleve_id: it.eleve_id }; rows.push(p); }
      p.statut = it.statut; p.note = Format.clip(it.note, 120);
      if ((it.statut === 'absent' || it.statut === 'justifie') && !wasAbsent) absents.push(it.eleve_id);
    });
    Store.writeTable('Presences', rows);
    var all = Seances.list(); var row = all.filter(function (x) { return x.id === seanceId; })[0]; if (row.statut === 'prevue') { row.statut = 'faite'; Store.writeTable('Seances', all); }
    absents.forEach(function (eid) { var e = Students.get(eid); if (e && e.parent_id) Notify.toUsers([e.parent_id], 'absence', { e: e.prenom || e.nom, g: (Groups.get(s.groupe_id) || {}).nom, d: s.date }, { cle: 'abs_' + seanceId + '_' + eid }); });
    Billing.sync({ groupe_id: s.groupe_id });
    return { ok: true, absents: absents.length };
  }
  // Historique de présence d'un élève (pour parents, profs, direction).
  function ofStudent(user, eleveId, groupeId) {
    Students.must(user, eleveId);
    var seances = Seances.list().reduce(function (m, s) { m[s.id] = s; return m; }, {});
    var groups = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
    var rows = Store.readTable('Presences').filter(function (p) { return p.eleve_id === eleveId && seances[p.seance_id] && (!groupeId || seances[p.seance_id].groupe_id === groupeId); });
    if (user.role === 'prof') rows = rows.filter(function (p) { var g = Groups.get(seances[p.seance_id].groupe_id); return g && g.prof_id === user.id; });
    var list = rows.map(function (p) { var s = seances[p.seance_id]; return { date: s.date, debut: s.debut, groupe: groups[s.groupe_id] || '', groupe_id: s.groupe_id, statut: p.statut, note: p.note }; }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
    var c = { present: 0, absent: 0, retard: 0, justifie: 0 }; list.forEach(function (x) { c[x.statut] += 1; });
    return { liste: list.slice(0, 120), compte: c, total: list.length };
  }
  return { sheet: sheet, mark: mark, ofStudent: ofStudent, STATUTS: STATUTS };
})();
