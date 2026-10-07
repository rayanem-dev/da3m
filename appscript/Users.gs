/** Comptes de l'école : directeur (admin), secrétaire (droits à la carte), prof, parent (parent / élève : même compte). */
var Users = (function () {
  function list() { return Store.readTable('Users'); }
  function get(id) { return list().filter(function (u) { return u.id === id; })[0] || null; }
  function droitsOf(u) { return String(u.droits || '').split(',').map(function (x) { return x.trim(); }).filter(Boolean); }
  function has(u, droit) { return u.role === 'admin' || u.role === 'owner' || (u.role === 'secretaire' && droitsOf(u).indexOf(droit) >= 0); }
  function require_(u, droit) { if (!has(u, droit)) throw httpErr_('Accès refusé', 'FORBIDDEN'); }
  function isStaff(u) { return u.role === 'admin' || u.role === 'secretaire' || u.role === 'owner'; }
  function pub(u) {
    return { id: u.id, nom: u.nom, email: u.email, tel: u.tel, role: u.role, droits: u.role === 'admin' || u.role === 'owner' ? CFG.DROITS.slice() : droitsOf(u), actif: u.actif, cree_le: u.cree_le,
      cgu_ok: u.role === 'owner' || u.cgu_version === CFG.CGU_VERSION, cgu_doc: u.role === 'admin' ? 'ecole' : (u.role === 'parent' ? 'parent' : 'utilisateur'), cgu_date: u.cgu_date || '',
      mode_paie: u.mode_paie, taux: u.taux, notif_off: String(u.notif_off || '').split(',').filter(Boolean), canaux: canaux(u), langue: u.langue || '', invite: u.invite === '1', note: u.note };
  }
  // Canaux choisis par la personne : e-mail et / ou SMS (la boîte de l'application est toujours active). Vide = e-mail (comportement d'origine), « aucun » = ni l'un ni l'autre.
  function canaux(u) { var v = String(u.canaux || ''); if (!v) return ['email']; return v.split(',').filter(function (x) { return x === 'email' || x === 'sms'; }); }
  function canal(u, c) { return canaux(u).indexOf(c) >= 0; }
  function find(ident) {
    ident = String(ident || '').trim().toLowerCase(); if (!ident) return null;
    var ph = ident.indexOf('@') < 0 ? Format.phone(ident) : '';
    return list().filter(function (u) { return u.actif === '1' && ((u.email && u.email.toLowerCase() === ident) || (ph && ph.length >= 8 && Format.phone(u.tel) === ph)); })[0] || null;
  }
  function tempPassword() { return Utilities.getUuid().replace(/-/g, '').slice(0, 8); }
  function lang(u) { return CFG.LANGUES.indexOf(u.langue) >= 0 ? u.langue : (Params.get().langue || 'fr'); }
  function inviteText(u, password) {
    var p = Params.get(); var code = Store.tenantCode(); var l = lang(u); var link = Tenants.lien(code);
    var ident = u.email || (u.tel ? '0' + u.tel : '');
    var T = {
      fr: 'Bonjour ' + u.nom + ',\nVotre espace « ' + p.nom + ' » est prêt sur Siraj.\nLien : ' + link + '\nCode école : ' + code + '\nIdentifiant : ' + ident + '\nMot de passe provisoire : ' + password + '\n(à changer à la première connexion)',
      ar: 'مرحبا ' + u.nom + '،\nفضاؤكم في « ' + p.nom + ' » جاهز على سراج.\nالرابط: ' + link + '\nرمز المدرسة: ' + code + '\nالمعرّف: ' + ident + '\nكلمة السر المؤقتة: ' + password + '\n(يُرجى تغييرها عند أول دخول)',
      en: 'Hello ' + u.nom + ',\nYour "' + p.nom + '" space is ready on Siraj.\nLink: ' + link + '\nSchool code: ' + code + '\nLogin: ' + ident + '\nTemporary password: ' + password + '\n(change it at first login)'
    };
    return T[l];
  }
  function sendInvite(u, password) {
    var msg = inviteText(u, password); var sent = false;
    if (u.email && Format.allow('INV_' + Store.tenantCode(), 60, 3600)) {
      try { MailApp.sendEmail({ to: u.email, subject: 'Siraj — ' + (Params.get().nom || 'École'), body: msg }); sent = true; } catch (e) { Logger.log('Invitation non envoyée : ' + e.message); }
    }
    return { message: msg, email_envoye: sent, sms_envoye: Sms.invitation(u, msg) };
  }
  function canCreate(actor, role) {
    if (actor.role === 'admin') return true;
    if (actor.role !== 'secretaire') return false;
    if (role === 'prof') return has(actor, 'profs');
    if (role === 'parent') return has(actor, 'eleves');
    return false;
  }
  function create(actor, o) {
    o = o || {}; var role = String(o.role || '');
    if (CFG.ROLES.indexOf(role) < 0) throw httpErr_('Rôle invalide');
    if (!canCreate(actor, role)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var nom = Format.clip(o.nom, 80); if (nom.length < 2) throw httpErr_('Nom obligatoire');
    var email = Format.email(o.email); var tel = Format.phone(o.tel);
    if (String(o.email || '').trim() && !email) throw httpErr_('E-mail invalide');
    if (!email && !tel) throw httpErr_('Indiquez un e-mail ou un téléphone (identifiant de connexion)');
    if (tel && (tel.length < 8 || tel.length > 12)) throw httpErr_('Téléphone invalide');
    var all = list();
    if (email && all.some(function (u) { return u.email && u.email.toLowerCase() === email; })) throw httpErr_('Cet e-mail est déjà utilisé dans cette école');
    if (tel && all.some(function (u) { return Format.phone(u.tel) === tel; })) throw httpErr_('Ce téléphone est déjà utilisé dans cette école');
    var password = String(o.password || '') || tempPassword();
    var cred; var jumele = false;
    if (role === 'prof' && email) { var other = Tenants.findProfElsewhere(email); if (other) { cred = { salt: other.salt, password_hash: other.password_hash }; jumele = true; password = ''; } }
    if (!cred) cred = Auth.makeCredentials(password);
    var droits = role === 'secretaire' ? (Array.isArray(o.droits) ? o.droits : String(o.droits || '').split(',')).filter(function (d) { return CFG.DROITS.indexOf(d) >= 0; }).join(',') : '';
    var u = { id: newId_('U'), nom: nom, email: email, tel: tel, role: role, droits: droits, actif: '1', password_hash: cred.password_hash, salt: cred.salt, cree_le: Dates.today(),
      mode_paie: role === 'prof' ? (CFG.MODES_PAIE.indexOf(o.mode_paie) >= 0 ? o.mode_paie : 'heure') : '', taux: role === 'prof' ? String(Format.num(o.taux, 0)) : '', notif_off: '', langue: CFG.LANGUES.indexOf(o.langue) >= 0 ? o.langue : '', ical: '', note: Format.clip(o.note, 300), invite: jumele ? '0' : '1', cgu_version: '', cgu_date: '' };
    all.push(u); Store.writeTable('Users', all);
    var out = { user: pub(u), jumele: jumele, password: password };
    if (!jumele) { var inv = sendInvite(u, password); out.message = inv.message; out.email_envoye = inv.email_envoye; out.sms_envoye = inv.sms_envoye; }
    else out.message = '';
    return out;
  }
  function update(actor, id, patch) {
    patch = patch || {}; var all = list(); var u = all.filter(function (x) { return x.id === id; })[0];
    if (!u) throw httpErr_('Compte introuvable');
    var own = actor.id === id;
    if (!own && !canCreate(actor, u.role) && !(actor.role === 'admin')) throw httpErr_('Accès refusé', 'FORBIDDEN');
    if (patch.nom !== undefined) { var n = Format.clip(patch.nom, 80); if (n.length < 2) throw httpErr_('Nom obligatoire'); u.nom = n; }
    if (patch.email !== undefined) {
      var e = Format.email(patch.email); if (String(patch.email).trim() && !e) throw httpErr_('E-mail invalide');
      if (e && all.some(function (x) { return x.id !== id && x.email && x.email.toLowerCase() === e; })) throw httpErr_('Cet e-mail est déjà utilisé');
      u.email = e;
    }
    if (patch.tel !== undefined) {
      var t = Format.phone(patch.tel); if (t && (t.length < 8 || t.length > 12)) throw httpErr_('Téléphone invalide');
      if (t && all.some(function (x) { return x.id !== id && Format.phone(x.tel) === t; })) throw httpErr_('Ce téléphone est déjà utilisé');
      u.tel = t;
    }
    if (!u.email && !u.tel) throw httpErr_('Indiquez un e-mail ou un téléphone');
    if (patch.langue !== undefined && (CFG.LANGUES.indexOf(patch.langue) >= 0 || patch.langue === '')) u.langue = patch.langue;
    if (patch.canaux !== undefined) { var cs = (Array.isArray(patch.canaux) ? patch.canaux : String(patch.canaux).split(',')).filter(function (x) { return x === 'email' || x === 'sms'; }); u.canaux = cs.length ? cs.join(',') : 'aucun'; }
    if (patch.notif_off !== undefined) u.notif_off = (Array.isArray(patch.notif_off) ? patch.notif_off : String(patch.notif_off).split(',')).filter(function (x) { return CFG.NOTIF_TYPES.indexOf(x) >= 0; }).join(',');
    if (actor.role === 'admin' || (!own && canCreate(actor, u.role))) {
      if (patch.note !== undefined) u.note = Format.clip(patch.note, 300);
      if (u.role === 'prof') {
        if (patch.mode_paie !== undefined && CFG.MODES_PAIE.indexOf(patch.mode_paie) >= 0) u.mode_paie = patch.mode_paie;
        if (patch.taux !== undefined) u.taux = String(Format.num(patch.taux, 0));
      }
    }
    if (actor.role === 'admin') {
      if (patch.droits !== undefined && u.role === 'secretaire') u.droits = (Array.isArray(patch.droits) ? patch.droits : String(patch.droits).split(',')).filter(function (d) { return CFG.DROITS.indexOf(d) >= 0; }).join(',');
      if (patch.actif !== undefined) {
        if (own && !patch.actif) throw httpErr_('Vous ne pouvez pas désactiver votre propre compte');
        u.actif = patch.actif === true || patch.actif === '1' || patch.actif === 1 ? '1' : '0';
        if (u.role === 'admin' && u.actif === '0' && !all.some(function (x) { return x.id !== id && x.role === 'admin' && x.actif === '1'; })) throw httpErr_("Il faut au moins un directeur actif");
      }
    }
    Store.writeTable('Users', all);
    return pub(u);
  }
  function setPassword(actor, id, password) {
    var all = list(); var u = all.filter(function (x) { return x.id === id; })[0];
    if (!u) throw httpErr_('Compte introuvable');
    if (actor.id !== id && !(actor.role === 'admin' || (actor.role === 'secretaire' && canCreate(actor, u.role)))) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var pw = String(password || ''); var temp = false;
    if (!pw) { pw = tempPassword(); temp = true; }
    var cred = Auth.makeCredentials(pw);
    u.password_hash = cred.password_hash; u.salt = cred.salt; if (temp) u.invite = '1'; else if (actor.id === id) u.invite = '0';
    Store.writeTable('Users', all); Auth.revokeAll(Store.tenantCode(), id);
    var out = { password: temp ? pw : '' };
    if (temp) { var inv = sendInvite(u, pw); out.message = inv.message; out.email_envoye = inv.email_envoye; out.sms_envoye = inv.sms_envoye; }
    return out;
  }
  function changeOwnPassword(user, oldPw, newPw) {
    if (!Auth.check(user, oldPw)) throw httpErr_('Mot de passe actuel incorrect');
    setPassword(user, user.id, newPw); return true;
  }
  function setInvited(id) { var all = list(); var u = all.filter(function (x) { return x.id === id; })[0]; if (u && u.invite === '1') { u.invite = '0'; Store.writeTable('Users', all); } }
  // Acceptation des conditions d'utilisation (date et version conservées comme preuve).
  function accept(user) {
    var all = list(); var u = all.filter(function (x) { return x.id === user.id; })[0]; if (!u) throw httpErr_('Compte introuvable');
    u.cgu_version = CFG.CGU_VERSION; u.cgu_date = Dates.now(); Store.writeTable('Users', all); return pub(u);
  }
  function icalToken(user) {
    var all = list(); var u = all.filter(function (x) { return x.id === user.id; })[0];
    if (!u.ical) { u.ical = Utilities.getUuid().replace(/-/g, '').slice(0, 24); Store.writeTable('Users', all); }
    return Store.tenantCode() + '.' + u.ical;
  }
  function byIcal(token) { return list().filter(function (u) { return u.ical && u.ical === token && u.actif === '1'; })[0] || null; }
  function ensureAdmin(email, password, nom) {
    var all = list(); var e = Format.email(email);
    var u = all.filter(function (x) { return x.role === 'admin' && x.email === e; })[0];
    var cred = Auth.makeCredentials(password);
    if (u) { u.password_hash = cred.password_hash; u.salt = cred.salt; u.actif = '1'; }
    else all.push({ id: newId_('U'), nom: nom || 'Directeur', email: e, tel: '', role: 'admin', droits: '', actif: '1', password_hash: cred.password_hash, salt: cred.salt, cree_le: Dates.today(), mode_paie: '', taux: '', notif_off: '', langue: '', ical: '', note: '', invite: '0' });
    Store.writeTable('Users', all);
  }
  function ensureOwner(email, password, nom) {
    var all = list(); var e = Format.email(email); var cred = Auth.makeCredentials(password);
    var u = all.filter(function (x) { return x.role === 'owner' && x.email === e; })[0];
    if (u) { u.password_hash = cred.password_hash; u.salt = cred.salt; u.actif = '1'; }
    else all.push({ id: newId_('U'), nom: nom || 'Éditeur', email: e, tel: '', role: 'owner', droits: '', actif: '1', password_hash: cred.password_hash, salt: cred.salt, cree_le: Dates.today(), mode_paie: '', taux: '', notif_off: '', langue: '', ical: '', note: '', invite: '0' });
    Store.writeTable('Users', all);
  }
  return { list: list, get: get, has: has, require_: require_, isStaff: isStaff, pub: pub, find: find, create: create, update: update, setPassword: setPassword, changeOwnPassword: changeOwnPassword, setInvited: setInvited, accept: accept,
    icalToken: icalToken, byIcal: byIcal, ensureAdmin: ensureAdmin, ensureOwner: ensureOwner, lang: lang, droitsOf: droitsOf, sendInvite: sendInvite, canaux: canaux, canal: canal, inviteText: inviteText };
})();
