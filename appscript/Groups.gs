/** Groupes (classes) : matière, niveau, prof, salle, créneaux hebdomadaires, tarification. */
var Groups = (function () {
  function list() { return Store.readTable('Groupes'); }
  function get(id) { return list().filter(function (g) { return g.id === id; })[0] || null; }
  function slots(g) { try { var a = JSON.parse(g.creneaux || '[]'); return Array.isArray(a) ? a : []; } catch (e) { return []; } }
  function mine(user) { return list().filter(function (g) { return g.prof_id === user.id && g.actif === '1'; }); }
  function visible(user) {
    if (Users.isStaff(user)) return list();
    if (user.role === 'prof') return list().filter(function (g) { return g.prof_id === user.id; });
    if (user.role === 'parent') {
      var kids = Students.visible(user).map(function (e) { return e.id; });
      var gids = {}; Store.readTable('Inscriptions').forEach(function (i) { if (i.statut === 'active' && kids.indexOf(i.eleve_id) >= 0) gids[i.groupe_id] = 1; });
      return list().filter(function (g) { return gids[g.id]; });
    }
    return [];
  }
  function cleanSlots(raw) {
    var a = Array.isArray(raw) ? raw : (function () { try { return JSON.parse(raw || '[]'); } catch (e) { return []; } })();
    return a.map(function (s) {
      var j = Number(s.j); if (!(j >= 0 && j <= 6)) throw httpErr_('Créneau : jour invalide');
      if (!Dates.isTime(s.h) || !Dates.isTime(s.f)) throw httpErr_('Créneau : heures invalides (HH:MM)');
      var h = Dates.normTime(s.h); var f = Dates.normTime(s.f);
      if (Dates.minutes(f) <= Dates.minutes(h)) throw httpErr_("Créneau : la fin doit être après le début");
      return { j: j, h: h, f: f, salle_id: s.salle_id || '' };
    });
  }
  function save(actor, o) {
    Users.require_(actor, 'groupes'); o = o || {};
    var nom = Format.clip(o.nom, 80); if (!nom) throw httpErr_('Nom du groupe obligatoire');
    var rows = list(); var g = o.id ? rows.filter(function (x) { return x.id === o.id; })[0] : null;
    if (o.id && !g) throw httpErr_('Groupe introuvable');
    var creating = !g; var oldSlots = g ? g.creneaux : '';
    if (!g) { g = { id: newId_('G'), actif: '1' }; rows.push(g); }
    g.nom = nom; g.matiere_id = o.matiere_id || ''; g.niveau_id = o.niveau_id || '';
    if (o.prof_id) { var p = Users.get(o.prof_id); if (!p || p.role !== 'prof') throw httpErr_('Prof introuvable'); }
    g.prof_id = o.prof_id || ''; g.salle_id = o.salle_id || '';
    g.type = CFG.TYPES_GROUPE.indexOf(o.type) >= 0 ? o.type : 'normal';
    g.capacite = String(Math.max(0, Format.num(o.capacite, 0)));
    g.tarif = String(Math.max(0, Format.num(o.tarif, 0)));
    g.seances_session = String(Math.max(1, Math.round(Format.num(o.seances_session, 8))));
    g.facturation = CFG.FACTURATIONS.indexOf(o.facturation) >= 0 ? o.facturation : 'session';
    if (g.facturation === 'libre' && Params.get().mode_libre !== '1') throw httpErr_('Le tarif libre est désactivé dans les réglages');
    g.creneaux = JSON.stringify(cleanSlots(o.creneaux !== undefined ? o.creneaux : g.creneaux));
    g.debut = Dates.isDate(o.debut) ? o.debut : (g.debut || Dates.today()); g.fin = Dates.isDate(o.fin) ? o.fin : '';
    if (o.actif !== undefined) g.actif = o.actif === true || o.actif === '1' || o.actif === 1 ? '1' : '0';
    g.couleur = /^#[0-9a-fA-F]{6}$/.test(o.couleur || '') ? o.couleur : (g.couleur || '');
    Store.writeTable('Groupes', rows);
    var gen = Seances.generate(g.id);
    if (!creating) Seances.applySlotChange(g.id, oldSlots);
    Billing.sync({ groupe_id: g.id });
    return { groupe: g, seances_creees: gen };
  }
  function detail(user, id) {
    var g = get(id); if (!g || !visible(user).some(function (x) { return x.id === id; })) throw httpErr_('Groupe introuvable', 'FORBIDDEN');
    var eleves = Store.readTable('Inscriptions').filter(function (i) { return i.groupe_id === id && i.statut !== 'terminee'; });
    var byId = Students.list().reduce(function (m, e) { m[e.id] = e; return m; }, {});
    return { groupe: g, creneaux: slots(g), eleves: eleves.filter(function (i) { return byId[i.eleve_id]; }).map(function (i) { var e = byId[i.eleve_id]; return { inscription_id: i.id, id: e.id, nom_complet: Students.full(e), statut: i.statut, debut: i.debut, libre: i.libre, remise: i.remise, tel: e.tel }; }).sort(function (a, b) { return a.nom_complet.localeCompare(b.nom_complet, 'fr', { sensitivity: 'base' }); }) };
  }
  function summaries(user) {
    var ins = Store.readTable('Inscriptions'); var users = Users.list().reduce(function (m, u) { m[u.id] = u; return m; }, {});
    return visible(user).map(function (g) {
      var n = ins.filter(function (i) { return i.groupe_id === g.id && i.statut === 'active'; }).length; var att = ins.filter(function (i) { return i.groupe_id === g.id && i.statut === 'attente'; }).length;
      var row = Object.assign({}, g, { creneaux: slots(g), nb_eleves: n, nb_attente: att, prof_nom: users[g.prof_id] ? users[g.prof_id].nom : '' });
      if (user.role === 'parent') { delete row.tarif_prof; }
      return row;
    });
  }
  return { list: list, get: get, slots: slots, mine: mine, visible: visible, save: save, detail: detail, summaries: summaries };
})();
