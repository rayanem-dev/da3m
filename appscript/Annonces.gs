/** Annonces (avec cible : tous, rôles, niveaux, groupes, personnes) ; une annonce datée devient un événement du calendrier de l'école. */
var Annonces = (function () {
  function parse(c) { try { var o = JSON.parse(c || '{}'); return o && typeof o === 'object' ? o : {}; } catch (e) { return {}; } }
  function matches(user, cible, ctx) {
    if (Users.isStaff(user)) return true;
    if (cible.tous) return true;
    if ((cible.users || []).indexOf(user.id) >= 0) return true;
    if ((cible.roles || []).indexOf(user.role) >= 0) return true;
    if ((cible.niveaux || []).length || (cible.groupes || []).length) {
      var gs = ctx.groupes; var ns = ctx.niveaux;
      if ((cible.groupes || []).some(function (g) { return gs[g]; })) return true;
      if ((cible.niveaux || []).some(function (n) { return ns[n]; })) return true;
    }
    return false;
  }
  function context(user) {
    var gs = {}; var ns = {};
    Groups.visible(user).forEach(function (g) { gs[g.id] = 1; if (g.niveau_id) ns[g.niveau_id] = 1; });
    if (user.role === 'parent') Students.visible(user).forEach(function (e) { if (e.niveau_id) ns[e.niveau_id] = 1; });
    return { groupes: gs, niveaux: ns };
  }
  function cleanCible(actor, c) {
    c = c || {}; var out = { tous: !!c.tous, roles: (c.roles || []).filter(function (r) { return ['parent', 'prof', 'secretaire', 'admin'].indexOf(r) >= 0; }), niveaux: c.niveaux || [], groupes: c.groupes || [], users: c.users || [] };
    if (actor.role === 'prof') { // un prof n'écrit qu'à ses propres groupes
      var mine = Groups.mine(actor).map(function (g) { return g.id; });
      out = { tous: false, roles: [], niveaux: [], groupes: out.groupes.filter(function (g) { return mine.indexOf(g) >= 0; }), users: [] };
      if (!out.groupes.length) throw httpErr_('Choisissez au moins un de vos groupes');
    } else if (!out.tous && !out.roles.length && !out.niveaux.length && !out.groupes.length && !out.users.length) throw httpErr_('Choisissez à qui adresser cette annonce');
    return out;
  }
  function create(actor, o) {
    if (actor.role !== 'prof') Users.require_(actor, 'annonces');
    o = o || {}; var titre = Format.clip(o.titre, 120); var texte = Format.clip(o.texte, 3000);
    if (!titre) throw httpErr_('Titre obligatoire');
    var cible = cleanCible(actor, o.cible);
    var evt = Dates.isDate(o.date_evt) ? o.date_evt : '';
    if (o.date_evt && !evt) throw httpErr_("Date de l'événement invalide");
    var debut = Dates.isTime(o.debut) ? Dates.normTime(o.debut) : ''; var fin = Dates.isTime(o.fin) ? Dates.normTime(o.fin) : '';
    var a = { id: newId_('A'), titre: titre, texte: texte, cible: JSON.stringify(cible), auteur_id: actor.id, date: Dates.now(), epingle: o.epingle ? '1' : '0', date_evt: evt, debut: debut, fin: fin };
    var rows = Store.readTable('Annonces'); rows.push(a); Store.writeTable('Annonces', rows);
    var ids = Notify.audience(cible).filter(function (id) { return id !== actor.id; });
    var n = Notify.toUsers(ids, 'annonce', { t: titre }, { cle: 'ann_' + a.id });
    return { annonce: a, destinataires: ids.length, notifies: n };
  }
  function list(user) {
    var rows = Store.readTable('Annonces').sort(function (a, b) { return (b.epingle === '1') - (a.epingle === '1') || (a.date < b.date ? 1 : -1); }).slice(0, 150);
    var ctx = context(user); var users = Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {});
    var groups = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
    var niv = Store.readTable('Niveaux').reduce(function (m, g) { m[g.id] = g.nom; return m; }, {});
    return rows.filter(function (a) { var c = parse(a.cible); return a.auteur_id === user.id || matches(user, c, ctx); }).map(function (a) {
      var c = parse(a.cible);
      var out = { id: a.id, titre: a.titre, texte: a.texte, date: a.date, epingle: a.epingle === '1', date_evt: a.date_evt, debut: a.debut, fin: a.fin, auteur: users[a.auteur_id] || '', auteur_id: a.auteur_id };
      if (Users.isStaff(user) || a.auteur_id === user.id) out.cible = { tous: !!c.tous, roles: c.roles || [], groupes: (c.groupes || []).map(function (g) { return groups[g] || '?'; }), niveaux: (c.niveaux || []).map(function (n) { return niv[n] || '?'; }), nb_users: (c.users || []).length };
      return out;
    });
  }
  function events(user, from, to) {
    var ctx = context(user);
    return Store.readTable('Annonces').filter(function (a) { return a.date_evt && a.date_evt >= from && a.date_evt <= to && (a.auteur_id === user.id || matches(user, parse(a.cible), ctx)); }).map(function (a) { return { id: a.id, titre: a.titre, texte: a.texte, date: a.date_evt, debut: a.debut, fin: a.fin }; });
  }
  function remove(actor, id) {
    var rows = Store.readTable('Annonces'); var a = rows.filter(function (x) { return x.id === id; })[0];
    if (!a) throw httpErr_('Annonce introuvable');
    if (a.auteur_id !== actor.id && !Users.has(actor, 'annonces')) throw httpErr_('Accès refusé', 'FORBIDDEN');
    Store.writeTable('Annonces', rows.filter(function (x) { return x.id !== id; })); return true;
  }
  return { create: create, list: list, events: events, remove: remove };
})();
