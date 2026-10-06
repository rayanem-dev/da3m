/** Listes libres de l'école : niveaux, matières, salles. */
var Catalog = (function () {
  var DEF = { Niveaux: { prefix: 'N', fields: ['nom', 'ordre'] }, Matieres: { prefix: 'M', fields: ['nom', 'couleur'] }, Salles: { prefix: 'S', fields: ['nom', 'capacite'] } };
  function all() { return { niveaux: Store.readTable('Niveaux').sort(function (a, b) { return (Number(a.ordre) || 0) - (Number(b.ordre) || 0); }), matieres: Store.readTable('Matieres'), salles: Store.readTable('Salles') }; }
  function save(actor, table, o) {
    Users.require_(actor, 'reglages'); var d = DEF[table]; if (!d) throw httpErr_('Liste inconnue');
    o = o || {}; var nom = Format.clip(o.nom, 60); if (!nom) throw httpErr_('Nom obligatoire');
    var rows = Store.readTable(table); var r = o.id ? rows.filter(function (x) { return x.id === o.id; })[0] : null;
    if (o.id && !r) throw httpErr_('Introuvable');
    if (!r) { r = { id: newId_(d.prefix) }; rows.push(r); d.fields.forEach(function (f) { r[f] = ''; }); }
    r.nom = nom;
    if (table === 'Niveaux') r.ordre = String(Format.num(o.ordre, rows.length));
    if (table === 'Matieres') r.couleur = /^#[0-9a-fA-F]{6}$/.test(o.couleur || '') ? o.couleur : (r.couleur || '#2563eb');
    if (table === 'Salles') r.capacite = String(Math.max(0, Format.num(o.capacite, 0)));
    Store.writeTable(table, rows); return r;
  }
  function remove(actor, table, id) {
    Users.require_(actor, 'reglages');
    var used = { Niveaux: [['Groupes', 'niveau_id'], ['Eleves', 'niveau_id']], Matieres: [['Groupes', 'matiere_id']], Salles: [['Groupes', 'salle_id']] }[table];
    if (!used) throw httpErr_('Liste inconnue');
    if (used.some(function (u) { return Store.readTable(u[0]).some(function (x) { return x[u[1]] === id; }); })) throw httpErr_('Utilisé par des groupes ou des élèves : modifiez-les d\'abord');
    Store.writeTable(table, Store.readTable(table).filter(function (x) { return x.id !== id; })); return true;
  }
  return { all: all, save: save, remove: remove };
})();
