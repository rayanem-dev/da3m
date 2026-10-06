/** Messagerie par élève : le parent écrit à l'administration ; l'administration et les profs écrivent au parent. Le prof ne voit que ce que la direction lui ouvre. */
var Messages = (function () {
  function mayStaff(u) { return Users.has(u, 'messages'); }
  function profSees(m) { return m.prof_voit === '1'; }
  function visibleRows(user, eleveId) {
    var rows = Store.readTable('Messages').filter(function (m) { return m.eleve_id === eleveId; });
    if (user.role === 'prof') rows = rows.filter(function (m) { return m.de_id === user.id || profSees(m); });
    return rows.sort(function (a, b) { return a.date < b.date ? -1 : 1; });
  }
  function threads(user) {
    var eleves = Students.visible(user); if (user.role !== 'parent' && !mayStaff(user) && user.role !== 'prof') throw httpErr_('Accès refusé', 'FORBIDDEN');
    var all = Store.readTable('Messages'); var out = [];
    eleves.forEach(function (e) {
      var rows = all.filter(function (m) { return m.eleve_id === e.id; });
      if (user.role === 'prof') rows = rows.filter(function (m) { return m.de_id === user.id || profSees(m); });
      if (!rows.length && user.role !== 'parent') return;
      rows.sort(function (a, b) { return a.date < b.date ? -1 : 1; });
      var last = rows[rows.length - 1];
      var unread = rows.filter(function (m) { return m.lu !== '1' && (user.role === 'parent' ? m.vers === 'parent' : (mayStaff(user) ? m.vers === 'admin' : false)); }).length;
      out.push({ eleve_id: e.id, eleve: Students.full(e), dernier: last ? last.texte.slice(0, 80) : '', date: last ? last.date : '', non_lus: unread });
    });
    return out.sort(function (a, b) { return a.date < b.date ? 1 : -1; });
  }
  function thread(user, eleveId) {
    Students.must(user, eleveId);
    var rows = Store.readTable('Messages'); var changed = false;
    var users = Users.list().reduce(function (m, u) { m[u.id] = u; return m; }, {});
    rows.forEach(function (m) { if (m.eleve_id === eleveId && m.lu !== '1' && ((user.role === 'parent' && m.vers === 'parent') || (mayStaff(user) && m.vers === 'admin'))) { m.lu = '1'; changed = true; } });
    if (changed) Store.writeTable('Messages', rows);
    return visibleRows(user, eleveId).map(function (m) { var u = users[m.de_id]; return { id: m.id, de: u ? u.nom : '?', de_role: m.de_role, vers: m.vers, texte: m.texte, date: m.date, prof_voit: m.prof_voit === '1', moi: m.de_id === user.id }; });
  }
  function send(user, o) {
    o = o || {}; var e = Students.must(user, o.eleve_id); var texte = Format.clip(o.texte, 2000);
    if (!texte) throw httpErr_('Message vide');
    if (!Format.allow('MSG_' + Store.tenantCode() + '_' + user.id, 40, 3600)) throw httpErr_('Trop de messages : réessayez plus tard');
    var p = Params.get(); var vers; var profVoit = '0';
    if (user.role === 'parent') { vers = 'admin'; profVoit = p.prof_voit_messages === '1' ? '1' : '0'; }
    else if (user.role === 'prof') { vers = 'parent'; profVoit = '1'; }
    else if (mayStaff(user)) { vers = 'parent'; profVoit = o.prof_voit ? '1' : '0'; }
    else throw httpErr_('Accès refusé', 'FORBIDDEN');
    var m = { id: newId_('G'), eleve_id: e.id, de_id: user.id, de_role: user.role, vers: vers, texte: texte, date: Dates.now(), lu: '0', prof_voit: profVoit };
    var rows = Store.readTable('Messages'); rows.push(m); Store.writeTable('Messages', rows);
    if (vers === 'admin') Notify.toStaff('messages', 'message', { de: user.nom }, { sans_email: false });
    else if (e.parent_id) Notify.toUsers([e.parent_id], 'message', { de: user.nom });
    return m;
  }
  function setProfVoit(actor, id, v) {
    if (!mayStaff(actor)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var rows = Store.readTable('Messages'); var m = rows.filter(function (x) { return x.id === id; })[0]; if (!m) throw httpErr_('Message introuvable');
    m.prof_voit = v ? '1' : '0'; Store.writeTable('Messages', rows); return true;
  }
  function unread(user) {
    var rows = Store.readTable('Messages').filter(function (m) { return m.lu !== '1'; });
    if (user.role === 'parent') { var ids = Students.visible(user).map(function (e) { return e.id; }); return rows.filter(function (m) { return m.vers === 'parent' && ids.indexOf(m.eleve_id) >= 0; }).length; }
    if (mayStaff(user)) return rows.filter(function (m) { return m.vers === 'admin'; }).length;
    return 0;
  }
  return { threads: threads, thread: thread, send: send, setProfVoit: setProfVoit, unread: unread };
})();
