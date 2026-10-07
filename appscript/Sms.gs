/**
 * SMS automatiques via un « téléphone passerelle » Android (application de passerelle SMS en mode serveur cloud).
 * Siraj appelle l'adresse https de la passerelle avec l'identifiant / le mot de passe de l'école ; le téléphone envoie le SMS avec sa SIM.
 * Désactivé par défaut. Le directeur choisit les types de messages envoyés par SMS ; chaque personne choisit ses canaux (profil).
 * Le mot de passe de la passerelle reste côté serveur : il n'est jamais renvoyé à l'interface.
 */
var Sms = (function () {
  var TYPES = ['invitation', 'rappel_veille', 'rappel_1h', 'horaire', 'annonce', 'absence', 'paiement_du', 'paiement_recu', 'fichier', 'evaluation', 'message', 'bilan_jour'];
  var PRIVE = /^(localhost|127\.|10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[01])\.|0\.|\[|.*\.(local|internal|lan)$)/i;

  function checkUrl(v) {
    v = String(v || '').trim(); if (!v) return '';
    var m = /^https:\/\/([^\/:?#\s]+)(:\d{1,5})?(\/[^\s]*)?$/.exec(v);
    if (!m || v.length > 200 || PRIVE.test(m[1])) throw httpErr_('Passerelle SMS : adresse https publique requise');
    return v;
  }
  function types(p) { return String((p || Params.get()).sms_types || '').split(',').filter(function (x) { return TYPES.indexOf(x) >= 0; }); }
  function configured(p) { p = p || Params.get(); return p.sms_actif === '1' && !!p.sms_url && !!p.sms_user && !!p.sms_pass; }
  function typeOn(type, p) { return configured(p) && types(p).indexOf(type) >= 0; }
  function numero(tel, p) { var d = Format.phone(tel); return d && d.length >= 8 ? '+' + String((p || Params.get()).wa_indicatif || '213').replace(/\D/g, '') + d : ''; }
  function clipText(s) { return String(s || '').replace(/\s+\n/g, '\n').slice(0, 480); }
  function note(ok, info) { try { CacheService.getScriptCache().put('SMSLAST_' + Store.tenantCode(), JSON.stringify({ ok: ok, date: Dates.now(), info: String(info || '').slice(0, 120) }), 21600); } catch (e) { /* ignore */ } }
  function last() { try { var v = CacheService.getScriptCache().get('SMSLAST_' + Store.tenantCode()); return v ? JSON.parse(v) : null; } catch (e) { return null; } }
  function quota(p) { var max = Math.max(1, Math.min(500, Number(p.sms_plafond) || 40)); var tranche = Math.floor(Number(Dates.now().slice(11, 13)) / 6); return Format.allow('SMSD_' + Store.tenantCode() + '_' + Dates.today() + '_' + tranche, max, 21600); }

  // Envoie un SMS ; renvoie true si la passerelle l'a accepté. N'interrompt jamais l'action appelante.
  function post(to, text, p) {
    p = p || Params.get(); if (!configured(p) || !to) return false;
    if (!quota(p)) { note(false, 'plafond'); return false; }
    try {
      var r = UrlFetchApp.fetch(p.sms_url, { method: 'post', contentType: 'application/json', muteHttpExceptions: true, followRedirects: false,
        headers: { Authorization: 'Basic ' + Utilities.base64Encode(p.sms_user + ':' + p.sms_pass) }, payload: JSON.stringify({ message: clipText(text), phoneNumbers: [to] }) });
      var c = r.getResponseCode(); var ok = c >= 200 && c < 300; note(ok, ok ? 'ok' : 'HTTP ' + c); return ok;
    } catch (e) { note(false, 'réseau'); Logger.log('SMS non envoyé : ' + e.message); return false; }
  }
  // Notification : le type doit être coché par le directeur ET l'utilisateur doit avoir choisi le canal SMS.
  function notify(u, type, msg) {
    var p = Params.get(); if (!typeOn(type, p) || !Users.canal(u, 'sms')) return false;
    var to = numero(u.tel, p); if (!to) return false;
    return post(to, (p.nom || 'Siraj') + ' — ' + msg.t + (msg.b ? ' : ' + msg.b : ''), p);
  }
  // Invitation (identifiants du nouveau compte) : décision du directeur, indépendante du choix de l'utilisateur (qui n'a pas encore de compte).
  function invitation(u, message) {
    var p = Params.get(); if (!typeOn('invitation', p)) return false;
    var to = numero(u.tel, p); return to ? post(to, message, p) : false;
  }
  // Essai d'envoi vers le téléphone du directeur.
  function test(actor) {
    var p = Params.get(); if (!configured(p)) throw httpErr_('SMS non configuré');
    var to = numero(actor.tel, p); if (!to) throw httpErr_('Ajoutez votre téléphone dans votre profil pour tester');
    if (!post(to, (p.nom || 'Siraj') + ' — test SMS Siraj : tout fonctionne.', p)) throw httpErr_("Envoi SMS refusé par la passerelle");
    return { ok: true };
  }
  function status() { var p = Params.get(); return { configure: configured(p), actif: p.sms_actif === '1', dernier: last() }; }
  return { TYPES: TYPES, checkUrl: checkUrl, types: types, configured: configured, typeOn: typeOn, notify: notify, invitation: invitation, test: test, status: status, numero: numero };
})();
