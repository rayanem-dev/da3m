/** Point d'entrée de l'application Web et dispatcher RPC (contrôle des droits). */
function json_(o) { return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON); }
function doGet(e) {
  var p = (e && e.parameter) || {};
  if (p.resolve !== undefined) { var out; try { Store.setTenant('', ''); out = Object.assign({ ok: true }, Tenants.resolve(p.resolve)); } catch (err) { out = { ok: false, error: err.message }; } return json_(out); }
  if (p.entreprises !== undefined || p.ecoles !== undefined) { var v; try { Store.setTenant('', ''); v = { ok: true, ecoles: Tenants.vitrine() }; } catch (err) { v = { ok: false, error: err.message }; } return json_(v); }
  if (p.prospect !== undefined) { var d; try { Store.setTenant('', ''); d = Prospects.soumettre(JSON.parse(Utilities.newBlob(Utilities.base64Decode(String(p.prospect).replace(/-/g, '+').replace(/_/g, '/'))).getDataAsString('UTF-8'))); } catch (err) { d = { ok: false, error: err.message }; } return json_(d); }
  if (p.ical) { try { return ContentService.createTextOutput(Ical.feed(p.ical)).setMimeType(ContentService.MimeType.ICAL); } catch (err) { return ContentService.createTextOutput('Lien invalide').setMimeType(ContentService.MimeType.TEXT); } }
  if (p.ping) return json_({ ok: true, version: CFG.VERSION });
  return HtmlService.createTemplateFromFile('Index').evaluate().setTitle('Siraj')
    .setFaviconUrl(CFG.APP_SHELL_URL + 'favicon-32.png').addMetaTag('viewport', 'width=device-width, initial-scale=1, viewport-fit=cover').setXFrameOptionsMode(HtmlService.XFrameOptionsMode.ALLOWALL);
}
function include(name) { return HtmlService.createHtmlOutputFromFile(name).getContent(); }

var STAFF = ['admin', 'secretaire'];
var ALL = ['admin', 'secretaire', 'prof', 'parent'];
function owner_(u) { Tenants.requireOwner(u); }
function a_(a, i) { return a[i]; }

// ----- Tableaux de bord -----
function dashboard_(u) {
  var today = Dates.today(); var out = { role: u.role, today: today };
  var seances = Seances.between(u, today, Dates.addDays(today, 7));
  out.aujourdhui = seances.filter(function (s) { return s.date === today; });
  out.semaine = seances.filter(function (s) { return s.date > today; }).slice(0, 8);
  out.annonces = Annonces.list(u).slice(0, 4);
  out.non_lues = Notify.unread(u); out.messages_non_lus = Messages.unread(u);
  if (Users.isStaff(u)) {
    out.eleves = Students.list().filter(function (e) { return e.actif === '1'; }).length;
    out.profs = Users.list().filter(function (x) { return x.role === 'prof' && x.actif === '1'; }).length;
    out.groupes = Groups.list().filter(function (g) { return g.actif === '1'; }).length;
    out.parents = Users.list().filter(function (x) { return x.role === 'parent' && x.actif === '1'; }).length;
    out.invites_en_attente = Users.list().filter(function (x) { return x.actif === '1' && x.invite === '1' && x.role !== 'admin'; }).length;
    if (Users.has(u, 'planning')) out.demandes_en_attente = Store.readTable('Demandes').filter(function (d) { return d.statut === 'attente'; }).length;
    if (Users.has(u, 'paiements')) { var s = Billing.soldes(); var tot = 0; var ret = 0; var nb = 0; Object.keys(s).forEach(function (k) { tot += s[k].reste; ret += s[k].retard; if (s[k].retard > 0) nb += 1; }); out.a_encaisser = tot; out.en_retard = ret; out.nb_retards = nb; }
    if (Users.has(u, 'compta')) { var m = Dates.today().slice(0, 7); out.finance = Accounting.sante(u); out.encaisse_mois = Store.readTable('Paiements').filter(function (p) { return p.annule !== '1' && p.date.slice(0, 7) === m; }).reduce(function (t, p) { return t + Number(p.montant); }, 0); }
    if (Users.has(u, 'paiements') && u.role !== 'admin') out.ma_caisse = Caisse.mine(u);
    out.derogations_en_attente = Caisse.pending(u); out.mes_derogations = u.role === 'admin' ? [] : Caisse.list(u).slice(0, 5);
    out.sans_appel = Seances.list().filter(function (x) { return x.date < today && x.statut === 'prevue' && x.date >= Dates.addDays(today, -7); }).length;
    out.licence = Tenants.licenceAlerte();
  } else if (u.role === 'prof') {
    out.groupes = Groups.summaries(u); out.demandes = Seances.demandes(u).slice(0, 5);
    out.sans_appel = Seances.list().filter(function (x) { return x.prof_id === u.id && x.date < today && x.statut === 'prevue' && x.date >= Dates.addDays(today, -7); }).length;
    out.paie = Accounting.profView(u, today.slice(0, 7));
  } else if (u.role === 'parent') {
    var sol = Billing.soldes(); var all = Billing.decorate(Students.visible(u).map(function (e) { return e.id; }));
    out.enfants = Students.visible(u).map(function (e) { return { id: e.id, nom: e.prenom || e.nom, nom_complet: Students.full(e), reste: (sol[e.id] || { reste: 0 }).reste, retard: (sol[e.id] || { retard: 0 }).retard, prochaine: all.filter(function (d) { return d.eleve_id === e.id && d.reste > 0; }).sort(function (a, b) { return a.debut < b.debut ? -1 : 1; })[0] || null }; });
    out.reste_total = out.enfants.reduce(function (t, k) { return t + k.reste; }, 0);
  }
  return out;
}
function boot_(u) {
  var p = Params.pub(Params.get());
  var cat = u.role === 'owner' ? { niveaux: [], matieres: [], salles: [] } : Catalog.all();
  return { user: Users.pub(u), owner: Tenants.isOwner(u), editeur: Tenants.isPublisher(u), code: Store.tenantCode(), ecole: { nom: p.nom, theme: p.theme, logo: p.logo, langue: p.langue, ville: p.ville }, params: u.role === 'owner' ? {} : (Users.isStaff(u) ? p : { relance_jours: p.relance_jours, absence_regle: p.absence_regle, vacances_liste: p.vacances_liste, mode_libre: p.mode_libre, sms_actif: p.sms_actif, sms_types: p.sms_types }),
    catalog: cat, version: CFG.VERSION, copyright: CFG.COPYRIGHT, shell: CFG.APP_SHELL_URL, non_lues: u.role === 'owner' ? 0 : Notify.unread(u), messages_non_lus: u.role === 'owner' ? 0 : Messages.unread(u), licence: Tenants.licenceAlerte(), droits_liste: CFG.DROITS };
}

// Tant que les conditions d'utilisation ne sont pas acceptées, seules ces actions sont permises.
var CGU_LIBRES = ['boot', 'cguAccept', 'logout', 'appInfo', 'apropos', 'passwordOwn', 'profileUpdate'];
var HANDLERS = {
  // ----- public -----
  appInfo: { pub: true, fn: function (u, a) {
    var base = { version: CFG.VERSION, copyright: CFG.COPYRIGHT, shell: CFG.APP_SHELL_URL, themes: Themes.list };
    if (!a[0]) return base;
    var t = Tenants.use(a[0]);
    if (t.master) { base.ecole = { nom: 'Siraj', theme: 'nuit', logo: '', langue: 'fr' }; base.master = true; return base; }
    var p = Params.get(); base.ecole = { nom: p.nom, theme: p.theme, logo: p.logo, langue: p.langue, ville: p.ville }; base.code = t.code; return base;
  } },
  // La démonstration en un clic n'existe que dans la version en ligne (PHP / MySQL, siraj.jawladev.com) ; ici l'action est refusée proprement.
  demoStart: { pub: true, fn: function () { throw httpErr_('Démonstration disponible sur siraj.jawladev.com'); } },
  login: { pub: true, fn: function (u, a) { return Auth.login(a[0], a[1], a[2], a[3]); } },
  resume: { pub: true, fn: function (u, a) { return Auth.resume(a[0]); } },
  forget: { pub: true, fn: function (u, a) { return Auth.forget(a[0]); } },
  passwordForgot: { pub: true, fn: function (u, a) { return Auth.forgot(a[0], a[1]); } },
  passwordReset: { pub: true, write: true, fn: function (u, a) { return Auth.resetPassword(a[0], a[1], a[2], a[3]); } },
  // ----- tout utilisateur connecté -----
  cguAccept: { roles: ALL, write: true, fn: function (u) { if (u._support) throw httpErr_('Accès refusé', 'FORBIDDEN'); return Users.accept(u); } },
  logout: { fn: function (u, a, token) { Auth.logout(token); return true; } },
  boot: { fn: function (u) { return boot_(u); } },
  dashboard: { roles: ALL, fn: function (u) { return dashboard_(u); } },
  passwordOwn: { write: true, fn: function (u, a) { Users.changeOwnPassword(u, a[0], a[1]); return true; } },
  profileUpdate: { write: true, fn: function (u, a) { var o = a[0] || {}; var patch = {}; ['nom', 'email', 'tel', 'langue', 'notif_off', 'canaux'].forEach(function (k) { if (o[k] !== undefined) patch[k] = o[k]; }); return Users.update(u, u.id, patch); } },
  icalLink: { roles: ALL, fn: function (u) { return { token: Users.icalToken(u), url: ScriptApp.getService().getUrl() + '?ical=' + encodeURIComponent(Users.icalToken(u)) }; } },
  apropos: { fn: function (u) { return Tenants.apropos(u); } },
  commentaire: { write: true, fn: function (u, a) { return Tenants.commentaire(u, a[0]); } },
  notifs: { roles: ALL, fn: function (u) { return Notify.inbox(u, 80); } },
  notifsRead: { roles: ALL, write: true, fn: function (u, a) { return Notify.markRead(u, a[0]); } },
  // ----- calendrier -----
  calendar: { roles: ALL, fn: function (u, a) { return Seances.calendar(u, a[0], a[1]); } },
  // ----- éditeur (compte suprême) -----
  ownerDashboard: { roles: ['owner'], fn: function (u) { return Tenants.dashboard(u); } },
  ecoles: { roles: ['owner'], fn: function (u) { return Tenants.clients(u); } },
  ecoleCreate: { roles: ['owner'], write: true, fn: function (u, a) { return Tenants.create(u, a[0]); } },
  ecoleUpdate: { roles: ['owner'], write: true, fn: function (u, a) { return Tenants.update(u, a[0], a[1]); } },
  ecoleRenew: { roles: ['owner'], write: true, fn: function (u, a) { return Tenants.renew(u, a[0]); } },
  ecoleRemove: { roles: ['owner'], write: true, fn: function (u, a) { return Tenants.remove(u, a[0], a[1]); } },
  ecoleTest: { roles: ['owner'], fn: function (u, a) { return Tenants.test(u, a[0]); } },
  ecoleAccess: { roles: ['owner'], fn: function (u, a) { return Tenants.access(u, a[0], a[1]); } },
  ecoleUsers: { roles: ['owner'], fn: function (u, a) { return Tenants.users(u, a[0]); } },
  ecoleAdmins: { roles: ['owner'], fn: function (u, a) { return Tenants.admins(u, a[0]); } },
  ecoleAdminUpdate: { roles: ['owner'], write: true, fn: function (u, a) { return Tenants.adminUpdate(u, a[0], a[1] || {}); } },
  activityAll: { roles: ['owner'], fn: function (u) { return { ecoles: Tenants.activityAll(u), journal: Auth.journal() }; } },
  prospectsList: { roles: ['owner'], fn: function (u) { return Prospects.list(u); } },
  prospectUpdate: { roles: ['owner'], write: true, fn: function (u, a) { return Prospects.update(u, a[0], a[1]); } },
  prospectConvert: { roles: ['owner'], write: true, fn: function (u, a) { return Prospects.convertir(u, a[0], a[1] || {}); } },
  contactGet: { roles: ['owner'], fn: function () { return Tenants.contact(); } },
  contactSet: { roles: ['owner'], fn: function (u, a) { return Tenants.setContact(u, a[0]); } },
  messageEnvoyer: { roles: ['owner'], fn: function (u, a) { return Tenants.envoyerMessage(u, a[0], a[1], a[2]); } },
  triggersStatus: { roles: ['owner'], fn: function () { return { actif: ScriptApp.getProjectTriggers().some(function (t) { return t.getHandlerFunction() === 'tickAll'; }) }; } },
  triggersInstall: { roles: ['owner'], fn: function () {
    if (!ScriptApp.getProjectTriggers().some(function (t) { return t.getHandlerFunction() === 'tickAll'; })) ScriptApp.newTrigger('tickAll').timeBased().everyMinutes(15).create();
    return { actif: true };
  } },
  // ----- réglages de l'école -----
  smsTest: { roles: ['admin'], fn: function (u) { return Sms.test(u); } },
  smsStatus: { roles: ['admin'], fn: function () { return Sms.status(); } },
  paramsSet: { roles: STAFF, write: true, fn: function (u, a) { Users.require_(u, 'reglages'); return Params.pub(Params.set(a[0] || {})); } },
  catalogSave: { roles: STAFF, write: true, fn: function (u, a) { Catalog.save(u, a[0], a[1]); return Catalog.all(); } },
  catalogRemove: { roles: STAFF, write: true, fn: function (u, a) { Catalog.remove(u, a[0], a[1]); return Catalog.all(); } },
  // ----- comptes -----
  usersList: { roles: STAFF, fn: function (u, a) { if (!(Users.has(u, 'profs') || Users.has(u, 'eleves'))) throw httpErr_('Accès refusé', 'FORBIDDEN'); var role = a[0]; return Users.list().filter(function (x) { return !role || x.role === role; }).filter(function (x) { return u.role === 'admin' || x.role === 'prof' || x.role === 'parent'; }).map(Users.pub); } },
  userCreate: { roles: STAFF, write: true, fn: function (u, a) { return Users.create(u, a[0]); } },
  userUpdate: { roles: ALL, write: true, fn: function (u, a) { return Users.update(u, a[0], a[1]); } },
  userPassword: { roles: STAFF, write: true, fn: function (u, a) { return Users.setPassword(u, a[0], a[1]); } },
  // ----- élèves, groupes -----
  eleves: { roles: ALL, fn: function (u) { return Students.summaries(u); } },
  eleveDetail: { roles: ALL, fn: function (u, a) { return Students.detail(u, a[0]); } },
  eleveSave: { roles: STAFF, write: true, fn: function (u, a) { var o = a[0] || {}; return o.id ? { eleve: Students.save(u, o) } : Students.createWithParent(u, o); } },
  enroll: { roles: STAFF, write: true, fn: function (u, a) { return Students.enroll(u, a[0]); } },
  unenroll: { roles: STAFF, write: true, fn: function (u, a) { var r = Students.unenroll(u, a[0], a[1]); return r; } },
  inscriptionSet: { roles: STAFF, write: true, fn: function (u, a) { return Students.inscriptionSet(u, a[0], a[1]); } },
  groupes: { roles: ALL, fn: function (u) { return Groups.summaries(u); } },
  groupeDetail: { roles: ALL, fn: function (u, a) { return Groups.detail(u, a[0]); } },
  groupeSave: { roles: STAFF, write: true, fn: function (u, a) { var r = Groups.save(u, a[0]); r.conflits = Seances.conflictsOfGroup(r.groupe.id); return r; } },
  // ----- séances, appel -----
  seanceAdd: { roles: STAFF, write: true, fn: function (u, a) { return Seances.add(u, a[0]); } },
  seanceCancel: { roles: STAFF, write: true, fn: function (u, a) { return Seances.cancel(u, a[0], a[1]); } },
  seanceMove: { roles: STAFF, write: true, fn: function (u, a) { return Seances.move(u, a[0], a[1]); } },
  demandeCreate: { roles: ['prof'], write: true, fn: function (u, a) { return Seances.demandeCreate(u, a[0]); } },
  demandes: { roles: ['prof', 'admin', 'secretaire'], fn: function (u) { return Seances.demandes(u); } },
  demandeRepondre: { roles: STAFF, write: true, fn: function (u, a) { return Seances.demandeRepondre(u, a[0], !!a[1], a[2]); } },
  appel: { roles: ['prof', 'admin', 'secretaire'], fn: function (u, a) { return Presences.sheet(u, a[0]); } },
  appelMark: { roles: ['prof', 'admin', 'secretaire'], write: true, fn: function (u, a) { return Presences.mark(u, a[0], a[1]); } },
  presencesOf: { roles: ALL, fn: function (u, a) { return Presences.ofStudent(u, a[0], a[1]); } },
  // ----- paiements -----
  echeances: { roles: ['admin', 'secretaire', 'parent'], fn: function (u, a) { return Billing.echeances(u, a[0]); } },
  paiements: { roles: ['admin', 'secretaire', 'parent'], fn: function (u, a) { return Billing.payments(u, a[0]); } },
  pay: { roles: STAFF, write: true, fn: function (u, a) { return Billing.pay(u, a[0]); } },
  payCancel: { roles: STAFF, write: true, fn: function (u, a) { return Billing.cancelPayment(u, a[0], a[1]); } },
  payCancelRequest: { roles: STAFF, write: true, fn: function (u, a) { return Caisse.demandeAnnulation(u, a[0]); } },
  derogations: { roles: STAFF, fn: function (u) { return Caisse.list(u); } },
  derogationRepondre: { roles: ['admin'], write: true, fn: function (u, a) { return Caisse.repondre(u, a[0], !!a[1], a[2]); } },
  maCaisse: { roles: STAFF, fn: function (u, a) { return Caisse.mine(u, a[0]); } },
  clotureCaisse: { roles: STAFF, write: true, fn: function (u, a) { return Caisse.cloturer(u, a[0]); } },
  clotures: { roles: STAFF, fn: function (u, a) { return Caisse.clotures(u, a[0]); } },
  echeanceSet: { roles: STAFF, write: true, fn: function (u, a) { return Billing.setEcheance(u, a[0], a[1]); } },
  receipt: { roles: ['admin', 'secretaire', 'parent'], fn: function (u, a) { return Billing.receipt(u, a[0]); } },
  sessionsOf: { roles: ALL, fn: function (u, a) { return Billing.studentSessions(u, a[0]); } },
  // ----- comptabilité, paie -----
  compta: { roles: STAFF, fn: function (u, a) { return Accounting.overview(u, a[0]); } },
  payProf: { roles: STAFF, write: true, fn: function (u, a) { return Accounting.payProf(u, a[0]); } },
  depenses: { roles: STAFF, fn: function (u, a) { return Accounting.depenses(u, a[0]); } },
  journal: { roles: STAFF, fn: function (u, a) { return Accounting.journal(u, a[0]); } },
  etatPeriode: { roles: STAFF, fn: function (u, a) { return Accounting.etat(u, a[0], a[1]); } },
  depenseSave: { roles: STAFF, write: true, fn: function (u, a) { return Accounting.depenseSave(u, a[0]); } },
  depenseRemove: { roles: STAFF, write: true, fn: function (u, a) { return Accounting.depenseRemove(u, a[0]); } },
  profView: { roles: ['prof'], fn: function (u, a) { return Accounting.profView(u, a[0]); } },
  // ----- annonces, messages -----
  annonces: { roles: ALL, fn: function (u) { return Annonces.list(u); } },
  annonceCreate: { roles: ['admin', 'secretaire', 'prof'], write: true, fn: function (u, a) { return Annonces.create(u, a[0]); } },
  annonceRemove: { roles: ['admin', 'secretaire', 'prof'], write: true, fn: function (u, a) { return Annonces.remove(u, a[0]); } },
  audiencePreview: { roles: ['admin', 'secretaire', 'prof'], fn: function (u, a) { return { n: Notify.audience(a[0]).length }; } },
  threads: { roles: ['admin', 'secretaire', 'prof', 'parent'], fn: function (u) { return Messages.threads(u); } },
  thread: { roles: ['admin', 'secretaire', 'prof', 'parent'], write: true, fn: function (u, a) { return Messages.thread(u, a[0]); } },
  messageSend: { roles: ['admin', 'secretaire', 'prof', 'parent'], write: true, fn: function (u, a) { return Messages.send(u, a[0]); } },
  messageProfVoit: { roles: STAFF, write: true, fn: function (u, a) { return Messages.setProfVoit(u, a[0], !!a[1]); } },
  // ----- suivi pédagogique, fichiers -----
  evalSave: { roles: ['prof', 'admin', 'secretaire'], write: true, fn: function (u, a) { return Suivi.saveEval(u, a[0]); } },
  evalsOf: { roles: ALL, fn: function (u, a) { return Suivi.evalsOf(u, a[0]); } },
  notesSave: { roles: ['prof', 'admin', 'secretaire'], write: true, fn: function (u, a) { return Suivi.saveNotes(u, a[0]); } },
  notesOf: { roles: ALL, fn: function (u, a) { return Suivi.notesOf(u, a[0]); } },
  notesOfGroup: { roles: ['prof', 'admin', 'secretaire'], fn: function (u, a) { return Suivi.notesOfGroup(u, a[0]); } },
  fileUpload: { roles: ['prof', 'admin', 'secretaire'], write: true, fn: function (u, a) { return Files.upload(u, a[0]); } },
  files: { roles: ALL, fn: function (u, a) { return Files.list(u, a[0]); } },
  fileDownload: { roles: ALL, fn: function (u, a) { return Files.download(u, a[0]); } },
  fileRemove: { roles: ['prof', 'admin', 'secretaire'], write: true, fn: function (u, a) { return Files.remove(u, a[0]); } },
  exportData: { roles: STAFF, fn: function (u, a) { return Archive.exportData(u, a[0], a[1]); } },
  promoteLevels: { roles: ['admin'], write: true, fn: function (u) { return Archive.promote(u); } },
  // ----- maintenance manuelle (direction) -----
  rappelsRun: { roles: ['admin'], write: true, fn: function () { return Notify.tick(); } },
  syncBilling: { roles: STAFF, write: true, fn: function (u) { Users.require_(u, 'paiements'); Seances.generateAll(); Billing.sync({}); return true; } }
};

function rpc(token, name, args) {
  Store.setTenant('', ''); // chaque appel repart du classeur principal ; la session désigne ensuite l'école
  try {
    var h = HANDLERS[name];
    if (!h) throw httpErr_('Fonction inconnue : ' + name);
    var user = h.pub ? null : Auth.userFromToken(token);
    if (h.roles && h.roles.indexOf(user.role) < 0) throw httpErr_('Accès refusé', 'FORBIDDEN');
    if (user && user.role !== 'owner' && !user._support && user.cgu_version !== CFG.CGU_VERSION && CGU_LIBRES.indexOf(name) < 0) throw httpErr_("Conditions d'utilisation à accepter", 'CGU');
    var run = function () { return h.fn(user, args || [], token); };
    return { ok: true, data: h.write ? Store.withLock(run) : run() };
  } catch (e) {
    if (!e.code) Logger.log(e.stack || e.message);
    return { ok: false, error: e.message, code: e.code || 'ERR' };
  }
}
