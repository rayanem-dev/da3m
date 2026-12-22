/** Demandes d'essai déposées depuis la page d'accueil : suivies dans la console de l'éditeur, transformées en école en essai en un clic. */
var Prospects = (function () {
  function all() { return Store.withMaster(function () { return Store.readTable('Prospects'); }); }
  function save(rows) { Store.withMaster(function () { Store.writeTable('Prospects', rows); }); }
  function list(user) { Tenants.requireOwner(user); return all().sort(function (a, b) { return a.date < b.date ? 1 : -1; }); }
  function update(user, id, patch) {
    Tenants.requireOwner(user); patch = patch || {}; var rows = all(); var p = rows.filter(function (x) { return x.id === id; })[0];
    if (!p) throw httpErr_('Demande introuvable');
    if (patch.statut !== undefined) { if (['nouveau', 'contacté', 'converti', 'rejeté'].indexOf(patch.statut) < 0) throw httpErr_('Statut invalide'); p.statut = patch.statut; }
    if (patch.note !== undefined) p.note = Format.clip(patch.note, 500);
    save(rows); return p;
  }
  function convertir(user, id, o) {
    Tenants.requireOwner(user); o = o || {}; var p = all().filter(function (x) { return x.id === id; })[0];
    if (!p) throw httpErr_('Demande introuvable'); if (p.statut === 'converti') throw httpErr_('Déjà transformée en école (' + p.client + ')');
    var jours = Math.max(1, Math.min(365, Number(o.jours) || 30));
    var res = Tenants.create(user, { code: o.code, nom: p.ecole, admin_email: p.email, admin_nom: p.nom, admin_tel: p.tel, contact: p.tel, statut: 'essai', plan: o.plan || 'mensuel', prix: o.prix, fin_licence: Dates.addDays(Dates.today(), jours) });
    var rows = all(); var q = rows.filter(function (x) { return x.id === id; })[0]; q.statut = 'converti'; q.client = res.ecole.code; save(rows);
    return res;
  }
  return { list: list, update: update, convertir: convertir };
})();
