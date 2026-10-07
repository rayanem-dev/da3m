/**
 * Plusieurs écoles sur un même déploiement : chaque école a son classeur ; l'annuaire (onglet « Clients » du classeur principal)
 * donne pour un code école le classeur, le statut, le plan et la fin de licence.
 * Le compte suprême (« owner ») vit dans le classeur principal ; il se connecte avec le code réservé ADMIN.
 */
var Tenants = (function () {
  var STATUTS = ['essai', 'actif', 'suspendu'];
  var PLANS = ['mensuel', 'annuel', 'unique'];

  function normCode(c) { return String(c == null ? '' : c).toUpperCase().replace(/[^A-Z0-9_-]/g, ''); }
  function validCode(c) { return /^[A-Z0-9][A-Z0-9_-]{1,19}$/.test(c) && c !== CFG.CODE_EDITEUR; }
  function list() { return Store.withMaster(function () { return Store.readTable('Clients'); }); }
  function save(rows) { Store.withMaster(function () { Store.writeTable('Clients', rows); }); }
  function find(code) { return list().filter(function (c) { return c.code === code; })[0]; }
  function lien(code) { return CFG.APP_SHELL_URL + '?c=' + code + '&go'; }

  function failedCode() {
    var cache = CacheService.getScriptCache(); var n = Number(cache.get('CODE_FAILS') || 0);
    if (n >= 60) throw httpErr_('Trop de codes incorrects, réessayez dans 10 minutes');
    cache.put('CODE_FAILS', String(n + 1), 600);
    throw httpErr_('Code école inconnu');
  }
  function checkLicense(c) {
    if (c.statut === 'suspendu') throw httpErr_("Accès suspendu : contactez l'éditeur ou votre direction", 'SUSPENDU');
    if (c.fin_licence && c.fin_licence < Dates.today()) throw httpErr_('Licence expirée le ' + Dates.frDate(c.fin_licence) + " : contactez l'éditeur", 'SUSPENDU');
  }
  // Positionne l'école courante. Code ADMIN (ou vide) : classeur principal (compte suprême).
  function use(code) {
    code = normCode(code);
    Store.setTenant('', '');
    if (!code || code === CFG.CODE_EDITEUR) return { code: '', nom: 'Siraj', master: true };
    var c = find(code);
    if (!c) failedCode();
    checkLicense(c);
    Store.setTenant(c.code, c.classeur_id);
    return c;
  }
  function isOwner(user) { return !!user && user.role === 'owner' && !Store.tenantId(); }
  // Éditeur du logiciel, même connecté dans une école (compte directeur / parent portant son adresse) : voit l'état de la version dans le pied de page.
  function isPublisher(user) {
    if (!user) return false; if (isOwner(user)) return true;
    var e = String(user.email || '').toLowerCase(); if (!e) return false; if (ownerEmails().indexOf(e) >= 0) return true;
    var code = Store.tenantCode(); var id = Store.tenantId();
    try { Store.setTenant('', ''); return Users.list().some(function (u) { return u.role === 'owner' && String(u.email || '').toLowerCase() === e; }); } catch (x) { return false; } finally { Store.setTenant(code, id); }
  }
  function requireOwner(user) { if (!isOwner(user)) throw httpErr_("Réservé à l'éditeur", 'FORBIDDEN'); }
  function ownerEmails() { return String(PropertiesService.getScriptProperties().getProperty('OWNER_EMAILS') || '').toLowerCase().split(/[\s,;]+/).filter(Boolean); }

  function jours(c) { return c.fin_licence ? Dates.diffDays(Dates.today(), c.fin_licence) : null; }
  function view(c) {
    return { code: c.code, nom: c.nom, statut: c.statut, plan: c.plan || 'mensuel', prix: Number(c.prix) || 0, fin_licence: c.fin_licence, jours: jours(c), contact: c.contact, ville: c.ville, exec_url: c.exec_url, note: c.note,
      cree_le: c.cree_le, vitrine: c.vitrine === '1', lien: lien(c.code), classeur: c.classeur_id ? 'https://docs.google.com/spreadsheets/d/' + c.classeur_id : '' };
  }
  function inClient(c, fn) {
    var keep = { code: Store.tenantCode(), id: Store.tenantId() };
    try { Store.setTenant(c.code, c.classeur_id); return fn(); } finally { Store.setTenant(keep.code, keep.id); }
  }
  function mustFind(code) { var c = find(normCode(code)); if (!c) throw httpErr_('École introuvable'); return c; }

  // ----- Statistiques d'une école (mises en cache 10 min) -----
  function statsOf(c) {
    var cache = CacheService.getScriptCache(); var k = 'ST_' + c.code; var hit = cache.get(k);
    if (hit) { try { return JSON.parse(hit); } catch (e) { /* recalcul */ } }
    var s = { eleves: 0, profs: 0, parents: 0, groupes: 0, encaisse_mois: 0, impayes: 0, erreur: '' };
    try {
      inClient(c, function () {
        s.eleves = Store.readTable('Eleves').filter(function (e) { return e.actif === '1'; }).length;
        var us = Store.readTable('Users').filter(function (u) { return u.actif === '1'; });
        s.profs = us.filter(function (u) { return u.role === 'prof'; }).length; s.parents = us.filter(function (u) { return u.role === 'parent'; }).length;
        s.groupes = Store.readTable('Groupes').filter(function (g) { return g.actif === '1'; }).length;
        var m = Dates.today().slice(0, 7);
        s.encaisse_mois = Store.readTable('Paiements').filter(function (p) { return p.annule !== '1' && p.date.slice(0, 7) === m; }).reduce(function (t, p) { return t + Number(p.montant || 0); }, 0);
      });
    } catch (e) { s.erreur = e.message; }
    cache.put(k, JSON.stringify(s), 600);
    return s;
  }
  function dashboard(user) {
    requireOwner(user);
    var rows = list(); var today = Dates.today(); var out = { ecoles: rows.length, actives: 0, essais: 0, suspendues: 0, expirent_bientot: [], eleves: 0, profs: 0, parents: 0, revenu_mensuel: 0, revenu_unique: 0, par_ecole: [], prospects_nouveaux: 0 };
    rows.forEach(function (c) {
      if (c.statut === 'actif') out.actives += 1; else if (c.statut === 'essai') out.essais += 1; else out.suspendues += 1;
      var j = jours(c); if (c.statut !== 'suspendu' && j !== null && j <= 15) out.expirent_bientot.push({ code: c.code, nom: c.nom, jours: j });
      var prix = Number(c.prix) || 0;
      if (c.statut === 'actif') { if (c.plan === 'annuel') out.revenu_mensuel += Math.round(prix / 12); else if (c.plan === 'unique') out.revenu_unique += prix; else out.revenu_mensuel += prix; }
      var s = statsOf(c); out.eleves += s.eleves; out.profs += s.profs; out.parents += s.parents;
      out.par_ecole.push({ code: c.code, nom: c.nom, statut: c.statut, eleves: s.eleves, profs: s.profs, groupes: s.groupes, encaisse_mois: s.encaisse_mois, erreur: s.erreur });
    });
    out.expirent_bientot.sort(function (a, b) { return a.jours - b.jours; });
    out.prospects_nouveaux = Store.withMaster(function () { return Store.readTable('Prospects'); }).filter(function (p) { return p.statut === 'nouveau'; }).length;
    return out;
  }
  function clients(user) { requireOwner(user); return { ecoles: list().map(view), base: CFG.APP_SHELL_URL }; }

  function create(user, o) {
    requireOwner(user); o = o || {};
    var code = normCode(o.code); var nom = Format.clip(o.nom, 80); var email = Format.email(o.admin_email);
    if (!validCode(code)) throw httpErr_('Code : 2 à 20 caractères (lettres, chiffres, - ou _)');
    if (!nom) throw httpErr_("Nom de l'école obligatoire");
    if (!email) throw httpErr_('E-mail du directeur invalide');
    if (o.fin_licence && !Dates.isDate(o.fin_licence)) throw httpErr_('Fin de licence : AAAA-MM-JJ');
    var plan = PLANS.indexOf(o.plan) >= 0 ? o.plan : 'mensuel';
    var rows = list();
    if (rows.some(function (c) { return c.code === code; })) throw httpErr_('Ce code existe déjà');
    var book = SpreadsheetApp.create('Siraj — ' + nom + ' (' + code + ')');
    var id = book.getId();
    try {
      var f = DriveApp.getFileById(id);
      var parents = DriveApp.getFileById(Store.masterSs().getId()).getParents();
      if (parents.hasNext() && f.moveTo) { var p = parents.next(); var it = p.getFoldersByName('Ecoles'); f.moveTo(it.hasNext() ? it.next() : p.createFolder('Ecoles')); }
    } catch (e) { Logger.log('Classeur non rangé : ' + e.message); }
    try { ownerEmails().forEach(function (e) { book.addEditor(e); }); } catch (e) { Logger.log('Partage du classeur : ' + e.message); }
    var password = String(o.admin_password || '') || Utilities.getUuid().replace(/-/g, '').slice(0, 8);
    var keep = { code: Store.tenantCode(), id: Store.tenantId() };
    var invite = { message: '', email_envoye: false };
    Store.setTenant(code, id);
    try {
      Setup.repairStructure();
      Setup.seedSchool(nom, o.ville);
      Users.ensureAdmin(email, password, Format.clip(o.admin_nom, 80) || 'Directeur ' + nom);
      var adm = Users.find(email); var all = Users.list(); all.forEach(function (u) { if (u.id === adm.id) { u.invite = '1'; u.tel = Format.phone(o.admin_tel); } }); Store.writeTable('Users', all);
      invite = Users.sendInvite(Users.find(email), password);
      Store.reset();
      try { var first = book.getSheets()[0]; if (first && book.getSheets().length > 1 && /^(Feuille 1|Sheet1)$/.test(first.getName())) book.deleteSheet(first); } catch (e) { /* ignore */ }
    } finally { Store.setTenant(keep.code, keep.id); }
    var fin = o.fin_licence || (o.statut === 'essai' ? Dates.addDays(Dates.today(), 30) : plan === 'mensuel' ? Dates.addDays(Dates.today(), 31) : plan === 'annuel' ? Dates.addDays(Dates.today(), 365) : '');
    var row = { code: code, nom: nom, classeur_id: id, statut: o.statut === 'essai' ? 'essai' : 'actif', plan: plan, prix: String(Format.num(o.prix, 0)), fin_licence: fin, contact: Format.clip(o.contact, 80), ville: Format.clip(o.ville, 60), exec_url: '', cree_le: Dates.today(), note: '', vitrine: '0' };
    rows.push(row); save(rows);
    return { ecole: view(row), admin: { email: email, password: password }, message: invite.message, email_envoye: invite.email_envoye };
  }

  function update(user, code, patch) {
    requireOwner(user); patch = patch || {};
    var rows = list(); var c = rows.filter(function (x) { return x.code === normCode(code); })[0];
    if (!c) throw httpErr_('École introuvable');
    if (patch.statut !== undefined) { if (STATUTS.indexOf(patch.statut) < 0) throw httpErr_('Statut invalide'); c.statut = patch.statut; }
    if (patch.plan !== undefined) { if (PLANS.indexOf(patch.plan) < 0) throw httpErr_('Plan invalide'); c.plan = patch.plan; }
    if (patch.prix !== undefined) c.prix = String(Math.max(0, Format.num(patch.prix, 0)));
    if (patch.fin_licence !== undefined) { if (patch.fin_licence && !Dates.isDate(patch.fin_licence)) throw httpErr_('Fin de licence : AAAA-MM-JJ'); c.fin_licence = patch.fin_licence; }
    if (patch.vitrine !== undefined) c.vitrine = patch.vitrine === true || patch.vitrine === '1' || patch.vitrine === 1 ? '1' : '0';
    if (patch.exec_url && !/^https:\/\/script\.google\.com\/(a\/macros\/[\w.-]+|macros)\/s\/[\w-]+\/exec$/.test(String(patch.exec_url).trim())) throw httpErr_('Adresse dédiée : https://script.google.com/macros/s/…/exec');
    ['nom', 'contact', 'note', 'exec_url', 'ville'].forEach(function (k) { if (patch[k] !== undefined) c[k] = Format.clip(patch[k], 200); });
    save(rows); CacheService.getScriptCache().remove('ST_' + c.code);
    return view(c);
  }
  // Renouvelle la licence d'une période selon le plan (mensuel +1 mois, annuel +1 an) à partir de la fin actuelle ou d'aujourd'hui.
  function renew(user, code) {
    requireOwner(user);
    var rows = list(); var c = rows.filter(function (x) { return x.code === normCode(code); })[0];
    if (!c) throw httpErr_('École introuvable');
    if (c.plan === 'unique') throw httpErr_('Plan à paiement unique : pas de renouvellement');
    var base = c.fin_licence && c.fin_licence > Dates.today() ? c.fin_licence : Dates.today();
    c.fin_licence = c.plan === 'annuel' ? Dates.addDays(base, 365) : Dates.addDays(base, 31);
    if (c.statut !== 'actif') c.statut = 'actif';
    save(rows); return view(c);
  }
  function remove(user, code, confirm) {
    requireOwner(user);
    var c = mustFind(code);
    if (normCode(confirm) !== c.code) throw httpErr_("Confirmation incorrecte : tapez le code de l'école (" + c.code + ')');
    try { DriveApp.getFileById(c.classeur_id).setTrashed(true); } catch (e) { Logger.log('Classeur non mis à la corbeille : ' + e.message); }
    save(list().filter(function (x) { return x.code !== c.code; }));
    return { supprime: c.code };
  }
  function test(user, code) {
    requireOwner(user); var c = mustFind(code);
    try { return inClient(c, function () { var b = Store.ss(); return { ok: true, classeur: b.getName(), onglets: b.getSheets().length, directeurs: Store.readTable('Users').filter(function (a) { return a.role === 'admin'; }).length }; }); }
    catch (e) { return { ok: false, detail: 'Le script ne peut pas ouvrir ce classeur : ' + e.message }; }
  }
  function activityAll(user) {
    requireOwner(user); var out = [];
    list().forEach(function (c) {
      var item = { code: c.code, nom: c.nom, statut: c.statut, gens: [], erreur: '' };
      try { item.gens = inClient(c, function () { return Auth.activity(); }); } catch (e) { item.erreur = e.message; }
      out.push(item);
    });
    return out;
  }
  function admins(user, code) {
    requireOwner(user);
    return inClient(mustFind(code), function () { return Store.readTable('Users').filter(function (a) { return a.role === 'admin'; }).map(function (a) { return { id: a.id, nom: a.nom, email: a.email, tel: a.tel, actif: a.actif, cgu_version: a.cgu_version, cgu_date: a.cgu_date }; }); });
  }
  function adminUpdate(user, code, o) {
    requireOwner(user); o = o || {};
    return inClient(mustFind(code), function () {
      var a = Store.readTable('Users').filter(function (x) { return x.role === 'admin' && x.id === o.id; })[0];
      if (!a) throw httpErr_('Directeur introuvable');
      var pseudo = { role: 'admin', id: '' }; var data = {};
      if (o.email !== undefined && String(o.email).trim().toLowerCase() !== a.email) data.email = o.email;
      if (o.nom !== undefined && String(o.nom).trim() && String(o.nom).trim() !== a.nom) data.nom = o.nom;
      if (Object.keys(data).length) Users.update(pseudo, a.id, data);
      var out = { id: a.id, password: '', message: '' };
      if (o.reinit || String(o.password || '')) { var r = Users.setPassword(pseudo, a.id, String(o.password || '')); out.password = r.password; out.message = r.message || ''; }
      var b = Users.get(a.id); out.nom = b.nom; out.email = b.email;
      return out;
    });
  }
  // Mode gérant : session du directeur (ou d'un autre compte) de l'école, sans mot de passe.
  function access(user, code, userId) {
    requireOwner(user); var c = mustFind(code); checkLicense(c);
    var cible = inClient(c, function () {
      var actifs = Store.readTable('Users').filter(function (a) { return a.actif === '1'; });
      return userId ? actifs.filter(function (a) { return a.id === userId; })[0] : actifs.filter(function (a) { return a.role === 'admin'; })[0];
    });
    if (!cible) throw httpErr_(userId ? 'Utilisateur introuvable' : 'Aucun directeur actif dans cette école');
    Auth.journalSupport(c.code, user, cible);
    return Object.assign({ code: c.code, ecole: c.nom, statut: c.statut }, Auth.openSession(c.code, cible));
  }
  function users(user, code) {
    requireOwner(user);
    var ordre = { admin: 1, secretaire: 2, prof: 3, parent: 4 };
    return inClient(mustFind(code), function () {
      return Store.readTable('Users').filter(function (a) { return a.actif === '1'; }).map(function (a) { return { id: a.id, nom: a.nom, role: a.role, email: a.email, tel: a.tel }; })
        .sort(function (x, y) { return ((ordre[x.role] || 9) - (ordre[y.role] || 9)) || String(x.nom).localeCompare(String(y.nom), 'fr', { sensitivity: 'base' }); });
    });
  }
  function contact() {
    var p = PropertiesService.getScriptProperties();
    return { nom: p.getProperty('EDITEUR_NOM') || CFG.EDITEUR, email: p.getProperty('EDITEUR_EMAIL') || '', tel: p.getProperty('EDITEUR_TEL') || '' };
  }
  function setContact(user, o) {
    requireOwner(user); o = o || {}; var email = String(o.email || '').trim();
    if (email && !Format.email(email)) throw httpErr_('E-mail invalide');
    var p = PropertiesService.getScriptProperties();
    p.setProperty('EDITEUR_NOM', Format.clip(o.nom, 80)); p.setProperty('EDITEUR_EMAIL', email); p.setProperty('EDITEUR_TEL', Format.clip(o.tel, 30));
    return contact();
  }
  // « À propos » (écoles) : licence et contact de l'éditeur.
  function apropos(user) {
    var code = Store.tenantCode(); var c = code ? find(code) : null; var lic = { statut: 'actif', fin: '', jours: null, illimitee: true, plan: '' };
    if (c) lic = { statut: c.statut, fin: c.fin_licence, jours: jours(c), illimitee: !c.fin_licence, plan: c.plan };
    return { ecole: c ? c.nom : '', code: code, licence: lic, editeur: contact(), version: CFG.VERSION, copyright: CFG.COPYRIGHT };
  }
  // Alerte de licence pour le directeur : moins de 10 jours restants.
  function licenceAlerte() {
    var code = Store.tenantCode(); var c = code ? find(code) : null; if (!c || !c.fin_licence) return null;
    var j = jours(c); return j <= 10 ? { jours: j, fin: c.fin_licence } : null;
  }
  function commentaire(user, o) {
    o = o || {}; var sujet = Format.clip(o.sujet, 120); var message = Format.clip(o.message, 4000);
    if (message.length < 5) throw httpErr_('Écrivez votre commentaire');
    if (!Format.allow('CMT_' + Store.tenantCode() + '_' + user.id, 5, 3600)) throw httpErr_('Trop de messages : réessayez dans une heure');
    var to = contact().email || ownerEmails()[0] || '';
    if (!to) throw httpErr_("L'éditeur n'a pas encore indiqué son adresse e-mail : contactez-le directement");
    var c = Store.tenantCode() ? find(Store.tenantCode()) : null;
    MailApp.sendEmail({ to: to, replyTo: user.email || undefined, subject: '[Siraj] ' + (c ? c.nom : 'École') + ' — ' + (sujet || 'Commentaire'), body: message + '\n\n— ' + user.nom + ' <' + (user.email || user.tel) + '>\nÉcole : ' + (c ? c.nom + ' (' + c.code + ')' : '') + '\nVersion : ' + CFG.VERSION });
    return { envoye: true };
  }
  function envoyerMessage(user, to, message, nom) {
    requireOwner(user); to = Format.email(to);
    if (!to) throw httpErr_('Adresse e-mail invalide');
    message = String(message || '').trim();
    if (message.length < 10 || message.length > 3000) throw httpErr_('Message vide ou trop long');
    MailApp.sendEmail({ to: to, replyTo: contact().email || undefined, subject: 'Votre espace Siraj' + (nom ? ' — ' + String(nom).slice(0, 80) : ''), body: message });
    return { envoye: true, to: to };
  }
  function vitrine() {
    return list().filter(function (c) { return c.vitrine === '1' && c.statut !== 'suspendu'; }).map(function (c) { return { code: c.code, nom: c.nom, ville: c.ville }; }).sort(function (a, b) { return a.nom < b.nom ? -1 : 1; });
  }
  function resolve(code) {
    code = normCode(code); if (!code) throw httpErr_('Code école requis');
    if (code === CFG.CODE_EDITEUR) return { nom: 'Siraj', exec_url: '' };
    var c = find(code); if (!c) failedCode(); checkLicense(c);
    return { nom: c.nom, exec_url: c.exec_url || '' };
  }
  // Jumelage des profs : un prof déjà enregistré dans une autre école garde son mot de passe (l'école voit seulement « compte jumelé »).
  function findProfElsewhere(email) {
    email = String(email || '').toLowerCase(); if (!email) return null;
    var here = Store.tenantCode(); var rows = list().filter(function (c) { return c.code !== here && c.statut !== 'suspendu'; }).slice(0, 60);
    for (var i = 0; i < rows.length; i += 1) {
      var found = null;
      try { found = inClient(rows[i], function () { return Store.readTable('Users').filter(function (u) { return u.actif === '1' && u.role === 'prof' && u.email && u.email.toLowerCase() === email; })[0] || null; }); } catch (e) { found = null; }
      if (found) return found;
    }
    return null;
  }
  // Écoles où le même prof (même e-mail) a un compte : sert au tableau de bord « cumul ».
  function jumelles(email) {
    email = String(email || '').toLowerCase(); if (!email) return [];
    var here = Store.tenantCode(); var out = [];
    list().filter(function (c) { return c.code !== here && c.statut !== 'suspendu'; }).slice(0, 60).forEach(function (c) {
      try {
        var u = inClient(c, function () { return Store.readTable('Users').filter(function (x) { return x.actif === '1' && x.role === 'prof' && x.email && x.email.toLowerCase() === email; })[0]; });
        if (u) out.push({ c: c, uid: u.id });
      } catch (e) { /* école inaccessible : ignorée */ }
    });
    return out;
  }
  return { jumelles: jumelles, findProfElsewhere: findProfElsewhere, list: list, find: find, use: use, normCode: normCode, lien: lien, isOwner: isOwner, isPublisher: isPublisher, requireOwner: requireOwner, dashboard: dashboard, clients: clients, create: create, update: update, renew: renew, remove: remove, test: test, activityAll: activityAll,
    admins: admins, adminUpdate: adminUpdate, access: access, users: users, contact: contact, setContact: setContact, apropos: apropos, licenceAlerte: licenceAlerte, commentaire: commentaire, envoyerMessage: envoyerMessage, vitrine: vitrine, resolve: resolve, inClient: inClient, ownerEmails: ownerEmails, view: view, checkLicense: checkLicense };
})();
