/** Demandes d'essai déposées depuis la page d'accueil : suivies dans la console de l'éditeur, transformées en école en essai en un clic. */
var Prospects = (function () {
  function all() { return Store.withMaster(function () { return Store.readTable('Prospects'); }); }
  function save(rows) { Store.withMaster(function () { Store.writeTable('Prospects', rows); }); }
  function soumettre(raw) {
    raw = raw || {};
    if (Format.clip(raw.site, 50)) return { ok: true }; // champ piège (robot)
    var ecole = Format.clip(raw.ecole, 80); var email = Format.email(raw.email);
    if (ecole.length < 2) throw httpErr_("Indiquez le nom de votre école");
    if (!email) throw httpErr_('Adresse e-mail invalide');
    if (!Format.allow('PROSP_RL', 30, 3600)) throw httpErr_('Trop de demandes pour le moment, réessayez plus tard');
    var rows = all(); var stamp = new Date().toISOString().slice(0, 16).replace('T', ' ');
    var open = rows.filter(function (p) { return p.email === email && (p.statut === 'nouveau' || p.statut === 'contacté'); })[0];
    var data = { ecole: ecole, nom: Format.clip(raw.nom, 80), tel: Format.clip(raw.tel, 30), message: Format.clip(raw.message, 1000) };
    var isNew = !open;
    if (open) { Object.keys(data).forEach(function (k) { if (data[k]) open[k] = data[k]; }); open.date = stamp; }
    else rows.push({ id: newId_('P'), date: stamp, ecole: ecole, nom: data.nom, email: email, tel: data.tel, message: data.message, statut: 'nouveau', note: '', client: '' });
    save(rows);
    if (isNew) { try { var to = Store.withMaster(function () { return Tenants.contact().email; }); if (to) MailApp.sendEmail({ to: to, replyTo: email, subject: "[Siraj] Demande d'essai — " + ecole, body: "Nouvelle demande d'essai\n\nÉcole : " + ecole + '\nContact : ' + data.nom + ' <' + email + '>\nTéléphone : ' + data.tel + '\n\n' + data.message }); } catch (e) { Logger.log('Prospect non notifié : ' + e.message); } }
    return { ok: true };
  }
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
  return { soumettre: soumettre, list: list, update: update, convertir: convertir };
})();
