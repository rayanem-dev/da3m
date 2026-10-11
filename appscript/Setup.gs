/** Installation : structure des classeurs (onglets + en-têtes), données de départ d'une école, compte suprême. */
var Setup = (function () {
  var MASTER_ONLY = ['Clients', 'Prospects'];
  var SCHOOL_ONLY = Object.keys(CFG.TABLES).filter(function (t) { return MASTER_ONLY.indexOf(t) < 0 && t !== 'Users' && t !== 'Params'; });
  function tablesFor(master) { return master ? ['Params', 'Users'].concat(MASTER_ONLY) : ['Params', 'Users'].concat(SCHOOL_ONLY); }
  // Crée les onglets manquants et complète les colonnes manquantes (sans toucher aux données).
  function repairStructure() {
    var master = !Store.tenantId();
    tablesFor(master).forEach(function (name) {
      var cols = CFG.TABLES[name]; var rows = Store.getRows(name);
      if (!rows.length) { Store.setRows(name, [cols], { text: true }); return; }
      var header = rows[0].map(function (h) { return String(h).trim(); });
      var missing = cols.filter(function (c) { return header.indexOf(c) < 0; });
      if (missing.length) { rows[0] = header.concat(missing); Store.setRows(name, rows, { text: true }); }
    });
    try { var s = Store.ss().getSheetByName('Params'); if (s && s.setTabColor) s.setTabColor('#888888'); } catch (e) { /* cosmétique */ }
    return true;
  }
  var NIVEAUX = ['1AM', '2AM', '3AM', '4AM', '1AS', '2AS', '3AS'];
  var MATIERES = [['Mathématiques', '#2563eb'], ['Physique-Chimie', '#7c3aed'], ['Sciences naturelles', '#16a34a'], ['Français', '#dc2626'], ['Anglais', '#ea580c'], ['Arabe', '#0d9488'], ['Informatique', '#475569']];
  function seedSchool(nom, ville) {
    Params.set({ nom: nom, ville: ville || '' });
    if (!Store.readTable('Niveaux').length) Store.writeTable('Niveaux', NIVEAUX.map(function (n, i) { return { id: newId_('N'), nom: n, ordre: String(i + 1) }; }));
    if (!Store.readTable('Matieres').length) Store.writeTable('Matieres', MATIERES.map(function (m) { return { id: newId_('M'), nom: m[0], couleur: m[1] }; }));
    if (!Store.readTable('Salles').length) Store.writeTable('Salles', [{ id: newId_('S'), nom: 'Salle 1', capacite: '20' }, { id: newId_('S'), nom: 'Salle 2', capacite: '12' }]);
  }
  // Classeur principal : compte suprême.
  function install(email, password, nom) {
    Store.setTenant('', '');
    repairStructure();
    Users.ensureOwner(email, password, nom || 'Éditeur');
    Store.reset();
    return { ok: true };
  }
  return { repairStructure: repairStructure, seedSchool: seedSchool, install: install };
})();

// ----- Menu du classeur principal (script lié à la feuille) -----
function onOpen() {
  try { SpreadsheetApp.getUi().createMenu('Siraj').addItem('Installer / mettre à jour la structure', 'installDa3m').addItem('Activer les rappels automatiques', 'activerRappels').addToUi(); } catch (e) { /* hors classeur */ }
}
// À lancer une fois depuis l'éditeur : renseignez d'abord OWNER_EMAIL et OWNER_PASSWORD (Paramètres du projet → Propriétés du script).
function installDa3m() {
  var p = PropertiesService.getScriptProperties(); var email = p.getProperty('OWNER_EMAIL'); var pw = p.getProperty('OWNER_PASSWORD');
  if (!email || !pw) throw new Error('Renseignez OWNER_EMAIL et OWNER_PASSWORD dans Paramètres du projet → Propriétés du script, puis relancez.');
  Setup.install(email, pw, p.getProperty('OWNER_NAME') || 'Éditeur'); p.deleteProperty('OWNER_PASSWORD'); // le mot de passe n'est conservé que sous forme d'empreinte
  if (!p.getProperty('OWNER_EMAILS')) p.setProperty('OWNER_EMAILS', email);
  Logger.log('Siraj installé. Connectez-vous avec le code ADMIN et ' + email + '.');
}
function activerRappels() { if (!ScriptApp.getProjectTriggers().some(function (t) { return t.getHandlerFunction() === 'tickAll'; })) ScriptApp.newTrigger('tickAll').timeBased().everyMinutes(15).create(); }

// ----- Retrouver (et remplacer) une adresse e-mail partout où Siraj la garde -----
// Propriétés du script, compte principal, annuaire des écoles, utilisateurs et réglages de chaque école.
// Utile quand des e-mails partent encore vers une ancienne adresse : l'adresse est souvent gardée à plusieurs endroits
// (changer un utilisateur ne change ni les propriétés du script ni les autres écoles).
// Depuis l'éditeur Apps Script : chercherEmail('ancienne@gmail.com') puis, si besoin, remplacerEmail('ancienne@gmail.com', 'nouvelle@gmail.com').
function emailPartout_(ancien, nouveau) {
  var a = String(ancien || '').trim().toLowerCase(); if (!a) throw new Error('Indiquez l\'adresse à chercher.');
  var n = null; if (nouveau !== undefined) { n = Format.email(nouveau); if (!n) throw new Error('La nouvelle adresse est invalide.'); }
  var trouve = []; var p = PropertiesService.getScriptProperties();
  var motif = new RegExp(a.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'ig');
  ['OWNER_EMAIL', 'OWNER_EMAILS', 'EDITEUR_EMAIL'].forEach(function (k) {
    var v = p.getProperty(k);
    if (v && v.toLowerCase().indexOf(a) >= 0) { trouve.push('Propriété du script ' + k + ' = ' + v); if (n) p.setProperty(k, v.replace(motif, n)); }
  });
  function users(lieu) {
    var all = Users.list(), ch = false;
    all.forEach(function (u) { if (String(u.email || '').toLowerCase() === a) { trouve.push(lieu + ' : utilisateur « ' + u.nom + ' » (' + u.role + (u.actif === '1' ? '' : ', inactif') + ')'); if (n) { u.email = n; ch = true; } } });
    if (ch) Store.writeTable('Users', all);
    var prm = Params.get(), patch = {}, cp = false;
    Object.keys(prm).forEach(function (k) { if (typeof prm[k] === 'string' && prm[k].toLowerCase() === a) { trouve.push(lieu + ' : réglage « ' + k + ' »'); if (n) { patch[k] = n; cp = true; } } });
    if (cp) Params.set(patch);
  }
  Store.setTenant('', ''); users('Classeur principal');
  var rows = Tenants.list(), chc = false;
  rows.forEach(function (c) { Object.keys(c).forEach(function (k) { if (typeof c[k] === 'string' && c[k].toLowerCase() === a) { trouve.push('Annuaire des écoles : ' + c.code + ' → ' + k); if (n) { c[k] = n; chc = true; } } }); });
  if (chc) Tenants.save(rows);
  rows.forEach(function (c) {
    try { Tenants.use(c.code); users('École ' + c.code); } catch (e) { trouve.push('École ' + c.code + ' non lue (' + e.message + ') : à vérifier à la main'); }
  });
  Store.setTenant('', '');
  Logger.log(trouve.length ? (n ? 'Remplacé par ' + n + ' :\n' : 'Trouvé :\n') + trouve.join('\n') : 'Adresse introuvable (rien à changer).');
  return trouve;
}
function chercherEmail(adresse) { return emailPartout_(adresse); }
function remplacerEmail(ancien, nouveau) { return emailPartout_(ancien, nouveau); }

// Test d'envoi d'e-mail : à lancer depuis l'éditeur Apps Script (journal d'exécution). Envoie un message à OWNER_EMAIL et affiche le quota restant.
function testerEmail() {
  var to = PropertiesService.getScriptProperties().getProperty('OWNER_EMAIL') || Session.getEffectiveUser().getEmail();
  Logger.log('Quota restant avant envoi : ' + MailApp.getRemainingDailyQuota());
  MailApp.sendEmail({ to: to, subject: 'Siraj — test d\'envoi', body: 'Si vous lisez ce message, l\'envoi d\'e-mails fonctionne. (Regardez aussi les Spams.)' });
  Logger.log('Message envoyé à ' + to + ' depuis ' + Session.getEffectiveUser().getEmail() + '. Quota restant : ' + MailApp.getRemainingDailyQuota());
}
