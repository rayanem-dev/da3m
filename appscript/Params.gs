/** Réglages de l'école (onglet Params : clé / valeur) avec valeurs par défaut. */
var Params = (function () {
  var DEFAULTS = {
    nom: '', ville: '', tel: '', email: '', adresse: '', logo: '',
    theme: 'nuit', langue: 'fr',
    absence_regle: 'compte',   // compte | justifiee_credit | jamais : une absence consomme-t-elle une séance de la session ?
    prorata: '1',               // 1 : l'élève qui arrive en cours de session paye au prorata des séances restantes
    relance_jours: '-3,0,3,7',  // jours par rapport à l'échéance (négatif = avant)
    rappel_veille: '1', rappel_1h: '1',
    notif_rappel_veille: '1', notif_rappel_1h: '1', notif_horaire: '1', notif_annonce: '1', notif_absence: '1', notif_paiement_du: '1', notif_paiement_recu: '1', notif_fichier: '1', notif_evaluation: '1', notif_message: '1', notif_bilan_jour: '1',
    email_notifs: '1',
    vacances: '[]',            // [{du, au, nom}] : aucune séance générée pendant ces périodes
    recu_compteur: '0', recu_prefixe: 'R',
    horizon_semaines: '8',
    prof_voit_messages: '1', prof_voit_compta: '0',
    wa_indicatif: '213',
    sms_actif: '0', sms_types: 'invitation', sms_url: '', sms_user: '', sms_pass: '', sms_plafond: '40',   // passerelle SMS (Sms.gs) : désactivée par défaut
    mode_libre: '1'
  };
  var HIDDEN_FOR_PUBLIC = [];
  function get() {
    var o = {}; Object.keys(DEFAULTS).forEach(function (k) { o[k] = DEFAULTS[k]; });
    Store.readTable('Params').forEach(function (r) { if (r.cle) o[r.cle] = r.valeur; });
    return o;
  }
  function set(patch) {
    var rows = Store.readTable('Params'); var by = {}; rows.forEach(function (r) { by[r.cle] = r; });
    Object.keys(patch || {}).forEach(function (k) {
      if (!(k in DEFAULTS)) return;
      var v = patch[k]; v = v == null ? '' : String(v);
      if (k === 'logo') { if (v.length > 45000) throw httpErr_('Logo trop volumineux'); if (v && !/^data:image\/(png|jpeg|webp|gif);base64,[A-Za-z0-9+\/=]+$/.test(v)) throw httpErr_('Logo invalide'); }
      if (k === 'theme' && !Themes.has(v)) throw httpErr_('Thème inconnu');
      if (k === 'langue' && CFG.LANGUES.indexOf(v) < 0) throw httpErr_('Langue inconnue');
      if (k === 'absence_regle' && ['compte', 'justifiee_credit', 'jamais'].indexOf(v) < 0) throw httpErr_("Règle d'absence inconnue");
      if (k === 'relance_jours' && !/^\s*-?\d{1,3}(\s*,\s*-?\d{1,3})*\s*$|^\s*$/.test(v)) throw httpErr_('Relances : jours séparés par des virgules (ex. -3,0,3,7)');
      if (k === 'vacances') { try { var a = JSON.parse(v); if (!Array.isArray(a)) throw 0; v = JSON.stringify(a.filter(function (x) { return Dates.isDate(x.du) && Dates.isDate(x.au); }).map(function (x) { return { du: x.du, au: x.au, nom: Format.clip(x.nom, 60) }; })); } catch (e) { throw httpErr_('Vacances invalides'); } }
      if (k === 'sms_url') v = Sms.checkUrl(v);
      if (k === 'sms_types') v = v.split(',').filter(function (x) { return Sms.TYPES.indexOf(x) >= 0; }).join(',');
      if (k === 'sms_user') v = Format.clip(v, 80);
      if (k === 'sms_pass') { if (!v) return; v = Format.clip(v, 120); }
      if (k === 'sms_plafond') v = String(Math.max(1, Math.min(500, Math.round(Format.num(v, 40)))));
      if (/^(rappel_|notif_|email_notifs|prorata|prof_voit|mode_libre|sms_actif)/.test(k)) v = v === '1' || v === 'true' ? '1' : '0';
      if (['nom', 'ville', 'tel', 'email', 'adresse'].indexOf(k) >= 0) v = Format.clip(v, 120);
      if (by[k]) by[k].valeur = v; else { by[k] = { cle: k, valeur: v }; rows.push(by[k]); }
    });
    Store.writeTable('Params', rows);
    return get();
  }
  function pub(p) {
    p = p || get(); var o = {}; Object.keys(p).forEach(function (k) { o[k] = p[k]; });
    o.sms_pass_defini = p.sms_pass ? '1' : '0'; delete o.sms_pass; // le secret de la passerelle ne quitte jamais le serveur
    o.vacances_liste = []; try { o.vacances_liste = JSON.parse(p.vacances || '[]'); } catch (e) { /* ignore */ }
    return o;
  }
  function relanceJours(p) { return String((p || get()).relance_jours || '').split(',').map(function (x) { return x.trim(); }).filter(function (x) { return x !== ''; }).map(Number).filter(isFinite); }
  function enMaintenant() { return get(); }
  function nextReceipt() {
    var p = get(); var n = Number(p.recu_compteur) + 1; set({ recu_compteur: String(n) });
    return (p.recu_prefixe || 'R') + '-' + Dates.today().slice(0, 4) + '-' + ('0000' + n).slice(-4);
  }
  return { get: get, set: set, pub: pub, relanceJours: relanceJours, nextReceipt: nextReceipt, DEFAULTS: DEFAULTS, enMaintenant: enMaintenant, HIDDEN: HIDDEN_FOR_PUBLIC };
})();

/** Thèmes proposés aux écoles (couleurs appliquées côté interface ; ici seulement la liste des identifiants). */
var Themes = (function () {
  var LIST = ['nuit', 'emeraude', 'sahara', 'lagon', 'rubis', 'ardoise', 'lavande', 'clair'];
  return { list: LIST, has: function (t) { return LIST.indexOf(t) >= 0; } };
})();
