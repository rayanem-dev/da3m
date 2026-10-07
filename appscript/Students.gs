/** Élèves (fiche), liaison parent, inscriptions aux groupes. */
var Students = (function () {
  function list() { return Store.readTable('Eleves'); }
  function get(id) { return list().filter(function (e) { return e.id === id; })[0] || null; }
  function full(e) { return (e.prenom + ' ' + e.nom).trim(); }
  // Élèves visibles : personnel -> tous ; parent -> ses enfants ; prof -> élèves de ses groupes.
  function visible(user) {
    var all = list();
    if (Users.isStaff(user)) return all;
    if (user.role === 'parent') return all.filter(function (e) { return e.parent_id === user.id; });
    if (user.role === 'prof') {
      var mine = Groups.mine(user).map(function (g) { return g.id; });
      var ids = {}; Store.readTable('Inscriptions').forEach(function (i) { if (i.statut === 'active' && mine.indexOf(i.groupe_id) >= 0) ids[i.eleve_id] = 1; });
      return all.filter(function (e) { return ids[e.id]; });
    }
    return [];
  }
  function canSee(user, eleveId) { return visible(user).some(function (e) { return e.id === eleveId; }); }
  function must(user, id) { var e = get(id); if (!e || !canSee(user, id)) throw httpErr_('Élève introuvable', 'FORBIDDEN'); return e; }
  function save(actor, o) {
    Users.require_(actor, 'eleves'); o = o || {};
    var nom = Format.clip(o.nom, 60); var prenom = Format.clip(o.prenom, 60);
    if (!nom) throw httpErr_('Nom obligatoire');
    var rows = list(); var e = o.id ? rows.filter(function (x) { return x.id === o.id; })[0] : null;
    if (o.id && !e) throw httpErr_('Élève introuvable');
    if (!e) { e = { id: newId_('E'), actif: '1', cree_le: Dates.today() }; rows.push(e); }
    e.nom = nom; e.prenom = prenom;
    e.naissance = Dates.isDate(o.naissance) ? o.naissance : (o.naissance ? (function () { throw httpErr_('Date de naissance : AAAA-MM-JJ'); })() : '');
    e.niveau_id = o.niveau_id || ''; e.etablissement = Format.clip(o.etablissement, 80); e.tel = Format.phone(o.tel); e.adresse = Format.clip(o.adresse, 160); e.notes = Format.clip(o.notes, 400);
    e.remise = String(Math.min(100, Math.max(0, Format.num(o.remise, 0))));
    if (o.consentement !== undefined) { if (o.consentement && !Dates.isDate(o.consentement)) throw httpErr_('Date du consentement : AAAA-MM-JJ'); e.consentement = o.consentement || ''; }
    if (o.parent_id !== undefined) { if (o.parent_id && !Users.get(o.parent_id)) throw httpErr_('Parent introuvable'); e.parent_id = o.parent_id || ''; }
    if (o.actif !== undefined) e.actif = o.actif === true || o.actif === '1' || o.actif === 1 ? '1' : '0';
    e.parent_id = e.parent_id || ''; e.actif = e.actif || '1';
    Store.writeTable('Eleves', rows); return e;
  }
  // Création d'un élève et (si besoin) de son compte parent en une opération.
  function createWithParent(actor, o) {
    Users.require_(actor, 'eleves'); o = o || {}; var parent = null; var cred = null;
    if (!o.parent_id && (o.parent_nom || o.parent_email || o.parent_tel)) {
      var existing = o.parent_email || o.parent_tel ? Users.find(o.parent_email || o.parent_tel) : null;
      if (existing && existing.role === 'parent') parent = existing;
      else { var r = Users.create(actor, { role: 'parent', nom: o.parent_nom || ('Parent ' + (o.nom || '')), email: o.parent_email, tel: o.parent_tel, langue: o.parent_langue }); parent = Users.get(r.user.id); cred = { password: r.password, message: r.message, email_envoye: r.email_envoye, user: r.user }; }
      o.parent_id = parent.id;
    }
    var e = save(actor, o);
    if (o.groupes && o.groupes.length) o.groupes.forEach(function (gid) { enroll(actor, { eleve_id: e.id, groupe_id: gid, debut: o.debut }); });
    return { eleve: e, parent: cred };
  }
  function enrollments(eleveId) { return Store.readTable('Inscriptions').filter(function (i) { return i.eleve_id === eleveId; }); }
  function enroll(actor, o) {
    Users.require_(actor, 'eleves'); o = o || {};
    var e = get(o.eleve_id); var g = Groups.get(o.groupe_id);
    if (!e || !g) throw httpErr_('Élève ou groupe introuvable');
    var rows = Store.readTable('Inscriptions');
    var cur = rows.filter(function (i) { return i.eleve_id === e.id && i.groupe_id === g.id && i.statut !== 'terminee'; })[0];
    if (cur) throw httpErr_('Déjà inscrit à ce groupe');
    var actifs = rows.filter(function (i) { return i.groupe_id === g.id && i.statut === 'active'; }).length;
    var attente = Number(g.capacite) > 0 && actifs >= Number(g.capacite);
    if (attente && !o.forcer && o.liste_attente !== true) { var err = httpErr_('Groupe complet (' + actifs + '/' + g.capacite + ')', 'FULL'); throw err; }
    var debut = Dates.isDate(o.debut) ? o.debut : Dates.today();
    var ins = { id: newId_('I'), eleve_id: e.id, groupe_id: g.id, debut: debut, fin: '', statut: attente && !o.forcer ? 'attente' : 'active', remise: String(Math.min(100, Math.max(0, Format.num(o.remise, 0)))), libre: o.libre ? '1' : '0' };
    rows.push(ins); Store.writeTable('Inscriptions', rows);
    if (ins.statut === 'active') Billing.sync({ eleve_id: e.id });
    return ins;
  }
  function unenroll(actor, id, fin) {
    Users.require_(actor, 'eleves');
    var rows = Store.readTable('Inscriptions'); var i = rows.filter(function (x) { return x.id === id; })[0];
    if (!i) throw httpErr_('Inscription introuvable');
    i.statut = 'terminee'; i.fin = Dates.isDate(fin) ? fin : Dates.today();
    Store.writeTable('Inscriptions', rows); Billing.sync({ eleve_id: i.eleve_id }); return i;
  }
  function promoteWaiting(groupeId) {
    var g = Groups.get(groupeId); if (!g) return;
    var rows = Store.readTable('Inscriptions'); var actifs = rows.filter(function (i) { return i.groupe_id === groupeId && i.statut === 'active'; }).length;
    var cap = Number(g.capacite) || 0; if (!cap) return;
    rows.filter(function (i) { return i.groupe_id === groupeId && i.statut === 'attente'; }).forEach(function (i) { if (actifs < cap) { i.statut = 'active'; actifs += 1; } });
    Store.writeTable('Inscriptions', rows);
  }
  function inscriptionSet(actor, id, patch) {
    Users.require_(actor, 'eleves'); patch = patch || {};
    var rows = Store.readTable('Inscriptions'); var i = rows.filter(function (x) { return x.id === id; })[0];
    if (!i) throw httpErr_('Inscription introuvable');
    if (patch.remise !== undefined) i.remise = String(Math.min(100, Math.max(0, Format.num(patch.remise, 0))));
    if (patch.libre !== undefined) i.libre = patch.libre ? '1' : '0';
    if (patch.statut === 'active' || patch.statut === 'attente') i.statut = patch.statut;
    Store.writeTable('Inscriptions', rows); Billing.sync({ eleve_id: i.eleve_id }); return i;
  }
  function detail(user, id) {
    var e = must(user, id); var niv = Store.readTable('Niveaux'); var ins = enrollments(id);
    var groupes = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    return { eleve: e, nom_complet: full(e), niveau: (niv.filter(function (n) { return n.id === e.niveau_id; })[0] || {}).nom || '', parent: e.parent_id ? (function () { var p = Users.get(e.parent_id); return p ? { id: p.id, nom: p.nom, email: p.email, tel: p.tel, invite: p.invite === '1' } : null; })() : null,
      inscriptions: ins.filter(function (i) { return user.role !== 'prof' || (groupes[i.groupe_id] && groupes[i.groupe_id].prof_id === user.id); }).map(function (i) { return Object.assign({}, i, { groupe_nom: groupes[i.groupe_id] ? groupes[i.groupe_id].nom : '?' }); }) };
  }
  function summaries(user) {
    var niv = Store.readTable('Niveaux').reduce(function (m, n) { m[n.id] = n.nom; return m; }, {});
    var parents = Users.list().reduce(function (m, u) { m[u.id] = u; return m; }, {});
    var ins = Store.readTable('Inscriptions').filter(function (i) { return i.statut === 'active'; });
    var groupes = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    var solde = Billing.soldes();
    return visible(user).map(function (e) {
      var p = parents[e.parent_id];
      var mine = ins.filter(function (i) { return i.eleve_id === e.id; });
      var row = { id: e.id, nom: e.nom, prenom: e.prenom, nom_complet: full(e), niveau: niv[e.niveau_id] || '', niveau_id: e.niveau_id, actif: e.actif, parent_id: e.parent_id, parent_nom: p ? p.nom : '', parent_tel: p ? p.tel : '', tel: e.tel,
        groupes: mine.map(function (i) { return { id: i.groupe_id, nom: groupes[i.groupe_id] ? groupes[i.groupe_id].nom : '?' }; }) };
      if (Users.has(user, 'paiements') || user.role === 'parent') { var s = solde[e.id] || { du: 0, paye: 0, reste: 0, retard: 0 }; row.reste = s.reste; row.retard = s.retard; }
      return row;
    }).sort(function (a, b) { return a.nom_complet.localeCompare(b.nom_complet, 'fr', { sensitivity: 'base' }); });
  }
  return { list: list, get: get, full: full, visible: visible, canSee: canSee, must: must, save: save, createWithParent: createWithParent, enroll: enroll, unenroll: unenroll, inscriptionSet: inscriptionSet, promoteWaiting: promoteWaiting, detail: detail, summaries: summaries, enrollments: enrollments };
})();
