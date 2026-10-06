/** Suivi pédagogique : évaluation mensuelle (points forts, difficultés, objectifs) et notes de contrôles. */
var Suivi = (function () {
  function isProfOf(user, groupeId) { var g = Groups.get(groupeId); return !!g && (g.prof_id === user.id || Users.has(user, 'groupes')); }
  function saveEval(user, o) {
    o = o || {}; var e = Students.get(o.eleve_id); var g = Groups.get(o.groupe_id);
    if (!e || !g) throw httpErr_('Élève ou groupe introuvable');
    if (!isProfOf(user, g.id) || (user.role !== 'prof' && !Users.has(user, 'groupes'))) throw httpErr_('Accès refusé', 'FORBIDDEN');
    if (!Dates.isMonthKey(o.mois)) throw httpErr_('Mois invalide (AAAA-MM)');
    var rows = Store.readTable('Suivis'); var s = rows.filter(function (x) { return x.eleve_id === e.id && x.groupe_id === g.id && x.mois === o.mois; })[0];
    var was = s && s.publie === '1';
    if (!s) { s = { id: newId_('V'), eleve_id: e.id, groupe_id: g.id, mois: o.mois }; rows.push(s); }
    var n = o.note20 === '' || o.note20 == null ? '' : Format.num(o.note20, NaN); if (n !== '' && (!isFinite(n) || n < 0 || n > 20)) throw httpErr_('Note : entre 0 et 20');
    s.auteur_id = user.id; s.note20 = n === '' ? '' : String(n); s.appreciation = Format.clip(o.appreciation, 40); s.forts = Format.clip(o.forts, 600); s.difficultes = Format.clip(o.difficultes, 600); s.objectifs = Format.clip(o.objectifs, 600);
    s.publie = o.publie ? '1' : '0'; s.date = Dates.today();
    Store.writeTable('Suivis', rows);
    if (s.publie === '1' && !was && e.parent_id) Notify.toUsers([e.parent_id], 'evaluation', { e: e.prenom || e.nom, mois: o.mois }, { cle: 'eval_' + s.id });
    return s;
  }
  function evalsOf(user, eleveId) {
    Students.must(user, eleveId);
    var users = Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {}); var groups = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    var rows = Store.readTable('Suivis').filter(function (s) { return s.eleve_id === eleveId; });
    if (user.role === 'parent') rows = rows.filter(function (s) { return s.publie === '1'; });
    else if (user.role === 'prof') rows = rows.filter(function (s) { return groups[s.groupe_id] && groups[s.groupe_id].prof_id === user.id; });
    return rows.map(function (s) { return Object.assign({}, s, { auteur: users[s.auteur_id] || '', groupe: groups[s.groupe_id] ? groups[s.groupe_id].nom : '?' }); }).sort(function (a, b) { return a.mois < b.mois ? 1 : -1; });
  }
  function saveNotes(user, o) {
    o = o || {}; var g = Groups.get(o.groupe_id); if (!g || !isProfOf(user, g.id)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var titre = Format.clip(o.titre, 80); if (!titre) throw httpErr_('Titre du contrôle obligatoire');
    var date = Dates.isDate(o.date) ? o.date : Dates.today(); var sur = Format.num(o.sur, 20); var coef = Format.num(o.coef, 1);
    if (sur <= 0 || sur > 100) throw httpErr_('Barème invalide');
    var rows = Store.readTable('Notes'); var n = 0;
    (o.notes || []).forEach(function (it) {
      if (it.note === '' || it.note == null) { rows = rows.filter(function (r) { return !(r.groupe_id === g.id && r.eleve_id === it.eleve_id && r.titre === titre && r.date === date); }); return; }
      var v = Format.num(it.note, NaN); if (!isFinite(v) || v < 0 || v > sur) throw httpErr_('Note invalide (0 à ' + sur + ')');
      var r = rows.filter(function (x) { return x.groupe_id === g.id && x.eleve_id === it.eleve_id && x.titre === titre && x.date === date; })[0];
      if (!r) { r = { id: newId_('O'), groupe_id: g.id, eleve_id: it.eleve_id, titre: titre, date: date }; rows.push(r); }
      r.note = String(v); r.sur = String(sur); r.coef = String(coef); r.auteur_id = user.id; n += 1;
    });
    Store.writeTable('Notes', rows); return { enregistrees: n };
  }
  function notesOf(user, eleveId) {
    Students.must(user, eleveId);
    var groups = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    var rows = Store.readTable('Notes').filter(function (n) { return n.eleve_id === eleveId && groups[n.groupe_id]; });
    if (user.role === 'prof') rows = rows.filter(function (n) { return groups[n.groupe_id].prof_id === user.id; });
    var list = rows.map(function (n) { return { id: n.id, groupe_id: n.groupe_id, groupe: groups[n.groupe_id].nom, titre: n.titre, date: n.date, note: Number(n.note), sur: Number(n.sur), coef: Number(n.coef) || 1, sur20: Math.round(Number(n.note) / Number(n.sur) * 200) / 10 }; }).sort(function (a, b) { return a.date < b.date ? -1 : 1; });
    var moy = {}; list.forEach(function (n) { var m = moy[n.groupe_id] = moy[n.groupe_id] || { groupe: n.groupe, s: 0, c: 0 }; m.s += n.sur20 * n.coef; m.c += n.coef; });
    return { notes: list, moyennes: Object.keys(moy).map(function (k) { return { groupe_id: k, groupe: moy[k].groupe, moyenne: Math.round(moy[k].s / moy[k].c * 10) / 10 }; }) };
  }
  function notesOfGroup(user, groupeId) {
    var g = Groups.get(groupeId); if (!g || !isProfOf(user, g.id)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var rows = Store.readTable('Notes').filter(function (n) { return n.groupe_id === groupeId; }); var by = {};
    rows.forEach(function (n) { var k = n.titre + '|' + n.date; by[k] = by[k] || { titre: n.titre, date: n.date, sur: Number(n.sur), coef: Number(n.coef), notes: {} }; by[k].notes[n.eleve_id] = Number(n.note); });
    return Object.keys(by).map(function (k) { return by[k]; }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
  }
  return { saveEval: saveEval, evalsOf: evalsOf, saveNotes: saveNotes, notesOf: notesOf, notesOfGroup: notesOfGroup };
})();
