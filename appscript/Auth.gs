/** Authentification : e-mail ou téléphone + mot de passe (haché + sel), sessions dans le cache du script. */
var Auth = (function () {
  var ITER = 300;
  function hash(password, salt) {
    var d = salt + password;
    for (var i = 0; i < ITER; i += 1) d = Utilities.base64Encode(Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, d));
    return d;
  }
  // ----- Activité : dernière connexion (propriétés du script) et présence en ligne (cache) -----
  var ONLINE_SECONDS = 180;
  function tkey(code) { return code || 'MAIN'; }
  function journalAdd(code, user) {
    var props = PropertiesService.getScriptProperties(); var list = [];
    try { list = JSON.parse(props.getProperty('LOG_ALL') || '[]'); } catch (e) { list = []; }
    list.unshift([new Date().toISOString(), code || '', String(user.nom || '').slice(0, 40), user.role || '']);
    list = list.slice(0, 60); var s = JSON.stringify(list);
    while (s.length > 8500 && list.length > 5) { list.pop(); s = JSON.stringify(list); }
    props.setProperty('LOG_ALL', s);
  }
  function journalSupport(code, user, cible) { try { journalAdd(code, { nom: 'Support → ' + (cible && cible.nom || user && user.nom || 'éditeur'), role: 'support' }); } catch (e) { Logger.log('Accès support non journalisé : ' + e.message); } }
  function journal() { try { return JSON.parse(PropertiesService.getScriptProperties().getProperty('LOG_ALL') || '[]'); } catch (e) { return []; } }
  function noteLogin(code, user) {
    try {
      var props = PropertiesService.getScriptProperties(); var k = 'LC_' + tkey(code) + '_' + user.id; var v = {};
      try { v = JSON.parse(props.getProperty(k) || '{}'); } catch (e) { v = {}; }
      props.setProperty(k, JSON.stringify({ last: new Date().toISOString(), prev: v.last || '', n: (Number(v.n) || 0) + 1 }));
      touch(code, user.id, true); journalAdd(code, user);
    } catch (e) { Logger.log('Connexion non notée : ' + e.message); }
  }
  function touch(code, id, force) {
    try {
      var cache = CacheService.getScriptCache(); var k = 'PRES_' + tkey(code); var m = {};
      try { m = JSON.parse(cache.get(k) || '{}'); } catch (e) { m = {}; }
      var now = Date.now();
      if (!force && m[id] && now - m[id] < 60000) return;
      m[id] = now; Object.keys(m).forEach(function (x) { if (now - m[x] > 3600000) delete m[x]; });
      cache.put(k, JSON.stringify(m), 3600);
    } catch (e) { /* présence facultative */ }
  }
  function activity() {
    var code = Store.tenantCode(); var all = PropertiesService.getScriptProperties().getProperties(); var m = {};
    try { m = JSON.parse(CacheService.getScriptCache().get('PRES_' + tkey(code)) || '{}'); } catch (e) { m = {}; }
    var now = Date.now();
    return Store.readTable('Users').filter(function (a) { return a.actif === '1'; }).map(function (a) {
      var v = {}; try { v = JSON.parse(all['LC_' + tkey(code) + '_' + a.id] || '{}'); } catch (e) { v = {}; }
      var seen = m[a.id] || 0;
      return { id: a.id, nom: a.nom, role: a.role, email: a.email, tel: a.tel, en_ligne: !!seen && now - seen < ONLINE_SECONDS * 1000, vu: seen ? new Date(seen).toISOString() : '', derniere: v.last || '', n: Number(v.n) || 0 };
    }).sort(function (x, y) { return (y.en_ligne - x.en_ligne) || (x.derniere < y.derniere ? 1 : x.derniere > y.derniere ? -1 : String(x.nom).localeCompare(String(y.nom), 'fr')); });
  }
  function newSalt() { return Utilities.getUuid().replace(/-/g, ''); }
  function makeCredentials(password) {
    if (!password || String(password).length < 6) throw httpErr_('Mot de passe : 6 caractères minimum');
    var salt = newSalt();
    return { salt: salt, password_hash: hash(String(password), salt) };
  }
  function check(user, password) { return !!user && !!user.salt && hash(String(password || ''), user.salt) === user.password_hash; }
  function newToken() { return Utilities.getUuid() + Utilities.getUuid().replace(/-/g, ''); }

  function login(ident, password, code, remember) {
    ident = String(ident || '').trim().toLowerCase();
    if (!ident) throw httpErr_('Identifiant ou mot de passe incorrect');
    var tenant = Tenants.use(code);
    var cache = CacheService.getScriptCache();
    var key = 'L_' + tenant.code + '_' + ident.replace(/\s/g, '');
    var tries = Number(cache.get(key) || 0);
    if (tries >= 8) throw httpErr_('Trop de tentatives, réessayez dans 15 minutes');
    var user = Users.find(ident);
    if (!Auth.check(user, password)) { cache.put(key, String(tries + 1), 900); throw httpErr_('Identifiant ou mot de passe incorrect'); }
    cache.remove(key);
    var token = newToken();
    cache.put('S_' + token, tenant.code + '|' + user.id, CFG.SESSION_SECONDS);
    noteLogin(tenant.code, user);
    var out = { token: token, user: Users.pub(user) };
    if (remember) out.remember = issueRemember(tenant.code, user.id);
    return out;
  }

  // ----- « Rester connecté » : jeton de reconnexion (30 jours), seule son empreinte est conservée côté serveur -----
  function rmKey(token) { return 'RM_' + Utilities.base64Encode(Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, String(token))).replace(/[^A-Za-z0-9]/g, '').slice(0, 40); }
  function issueRemember(code, userId) {
    var props = PropertiesService.getScriptProperties(); var all = props.getProperties(); var now = Date.now(); var mine = [];
    Object.keys(all).forEach(function (k) {
      if (k.indexOf('RM_') !== 0) return;
      var v; try { v = JSON.parse(all[k]); } catch (e) { v = null; }
      if (!v || v.e < now) { props.deleteProperty(k); return; }
      if (v.a === userId && v.c === code) mine.push({ k: k, e: v.e });
    });
    mine.sort(function (x, y) { return x.e - y.e; }); while (mine.length >= 3) props.deleteProperty(mine.shift().k);
    var token = newToken();
    props.setProperty(rmKey(token), JSON.stringify({ c: code, a: userId, e: now + CFG.REMEMBER_DAYS * 86400000 }));
    return token;
  }
  function resume(rmToken) {
    var props = PropertiesService.getScriptProperties(); var key = rmKey(rmToken || 'x'); var raw = props.getProperty(key); var v = null;
    try { v = raw ? JSON.parse(raw) : null; } catch (e) { v = null; }
    if (!v || v.e < Date.now()) { if (raw) props.deleteProperty(key); throw httpErr_('Session expirée', 'SESSION'); }
    try { Tenants.use(v.c || CFG.CODE_EDITEUR); } catch (e) { throw httpErr_(e.message, 'SESSION'); }
    var user = Users.get(v.a);
    if (!user || user.actif !== '1') { props.deleteProperty(key); throw httpErr_('Session expirée', 'SESSION'); }
    props.deleteProperty(key);
    var token = newToken();
    CacheService.getScriptCache().put('S_' + token, v.c + '|' + user.id, CFG.SESSION_SECONDS);
    noteLogin(v.c, user);
    return { token: token, user: Users.pub(user), remember: issueRemember(v.c, user.id), code: v.c };
  }
  function forget(rmToken) { if (rmToken) PropertiesService.getScriptProperties().deleteProperty(rmKey(rmToken)); return true; }
  function revokeAll(code, userId) {
    var props = PropertiesService.getScriptProperties(); var all = props.getProperties();
    Object.keys(all).forEach(function (k) { if (k.indexOf('RM_') !== 0) return; var v; try { v = JSON.parse(all[k]); } catch (e) { v = null; } if (!v || (v.a === userId && v.c === code)) props.deleteProperty(k); });
  }

  // ----- Mot de passe oublié : code à 6 chiffres par e-mail (30 min, 5 essais) ; sans e-mail, l'école réinitialise -----
  function forgotKey(code, ident) { return 'P_' + code + '_' + ident; }
  function forgot(ident, code) {
    ident = String(ident || '').trim().toLowerCase();
    var tenant = Tenants.use(code); var cache = CacheService.getScriptCache();
    if (/^\S+@\S+\.\S+$/.test(ident)) {
      var rl = 'F_' + tenant.code + '_' + ident; var n = Number(cache.get(rl) || 0);
      if (n >= 3) throw httpErr_('Trop de demandes pour cette adresse, réessayez dans une heure');
      if (!Format.allow('F_ALL_' + tenant.code, 40, 3600)) throw httpErr_('Trop de demandes en ce moment, réessayez plus tard');
      cache.put(rl, String(n + 1), 3600);
      var user = Users.find(ident);
      if (user) {
        var secret = ('000000' + (parseInt(Utilities.getUuid().replace(/-/g, '').slice(0, 8), 16) % 1000000)).slice(-6);
        cache.put(forgotKey(tenant.code, ident), JSON.stringify({ h: hash(secret, ident), n: 0 }), 1800);
        try { MailApp.sendEmail({ to: ident, subject: 'Siraj — code de réinitialisation', body: 'Bonjour ' + user.nom + ',\n\nVotre code de réinitialisation du mot de passe Siraj : ' + secret + '\n\nIl est valable 30 minutes.\n\nSi vous n\'avez rien demandé, ignorez ce message.' }); }
        catch (e) { Logger.log('Code non envoyé : ' + e.message); }
      }
    }
    return { envoye: true };
  }
  function resetPassword(ident, secret, newPassword, code) {
    ident = String(ident || '').trim().toLowerCase();
    var tenant = Tenants.use(code); var cache = CacheService.getScriptCache(); var key = forgotKey(tenant.code, ident);
    var raw = cache.get(key); var st = null; try { st = raw ? JSON.parse(raw) : null; } catch (e) { st = null; }
    if (!st) throw httpErr_('Code invalide ou expiré');
    if (st.n >= 5) { cache.remove(key); throw httpErr_("Trop d'essais : demandez un nouveau code"); }
    if (hash(String(secret || '').trim(), ident) !== st.h) { st.n += 1; cache.put(key, JSON.stringify(st), 1800); throw httpErr_('Code invalide ou expiré'); }
    var cred = makeCredentials(newPassword);
    var all = Users.list(); var user = all.filter(function (a) { return a.actif === '1' && a.email.toLowerCase() === ident; })[0];
    if (!user) throw httpErr_('Code invalide ou expiré');
    user.password_hash = cred.password_hash; user.salt = cred.salt; user.invite = '0'; Store.writeTable('Users', all);
    cache.remove(key); revokeAll(tenant.code, user.id);
    return { ok: true };
  }
  function openSession(code, user) {
    var token = newToken();
    CacheService.getScriptCache().put('S_' + token, code + '|' + user.id + '|S', CFG.SESSION_SECONDS); // « |S » : session de support (l'éditeur ne peut pas accepter les conditions à la place de l'utilisateur)
    return { token: token, user: Users.pub(user) };
  }
  function logout(token) { CacheService.getScriptCache().remove('S_' + token); }
  function userFromToken(token) {
    if (!token) throw httpErr_('Session expirée', 'SESSION');
    var v = CacheService.getScriptCache().get('S_' + token);
    var i = v ? v.indexOf('|') : -1;
    if (i < 0) throw httpErr_('Session expirée', 'SESSION');
    var code = v.slice(0, i); var rest = v.slice(i + 1).split('|'); var id = rest[0]; var support = rest[1] === 'S';
    Tenants.use(code || CFG.CODE_EDITEUR); // refuse une école suspendue ou à licence expirée
    var user = Users.get(id);
    if (!user || user.actif !== '1') throw httpErr_('Session expirée', 'SESSION');
    touch(code, user.id); if (support) user._support = true;
    return user;
  }
  return { journalSupport: journalSupport, journal: journal, activity: activity, forgot: forgot, resetPassword: resetPassword, resume: resume, forget: forget, revokeAll: revokeAll, openSession: openSession, makeCredentials: makeCredentials, check: check, login: login, logout: logout, userFromToken: userFromToken };
})();
