/**
 * Notifications : boîte dans l'application + e-mail (selon les réglages de l'école et les préférences de chacun).
 * Messages dans la langue de l'utilisateur (fr / ar / en). Rappels de séance (veille + 1 h avant), relances de paiement,
 * génération des séances : tout se fait dans tick(), appelé par un déclencheur toutes les 15 minutes.
 */
var Notify = (function () {
  var D = function (s) { return Dates.frDate(s); };
  var M = function (n) { return Format.money(n); };
  var T = {
    rappel_veille: {
      fr: function (c) { return { t: 'Séance demain', b: c.g + ' demain à ' + c.h + (c.s ? ' — ' + c.s : '') }; },
      ar: function (c) { return { t: 'حصة غدًا', b: c.g + ' غدًا على الساعة ' + c.h + (c.s ? ' — ' + c.s : '') }; },
      en: function (c) { return { t: 'Class tomorrow', b: c.g + ' tomorrow at ' + c.h + (c.s ? ' — ' + c.s : '') }; } },
    rappel_1h: {
      fr: function (c) { return { t: 'Séance dans 1 heure', b: c.g + ' à ' + c.h + (c.s ? ' — ' + c.s : '') }; },
      ar: function (c) { return { t: 'حصة بعد ساعة', b: c.g + ' على الساعة ' + c.h + (c.s ? ' — ' + c.s : '') }; },
      en: function (c) { return { t: 'Class in 1 hour', b: c.g + ' at ' + c.h + (c.s ? ' — ' + c.s : '') }; } },
    horaire: {
      fr: function (c) { return { t: 'Changement d\'horaire — ' + c.g, b: c.annule ? 'Séance du ' + D(c.d) + ' à ' + c.h + ' annulée' + (c.m ? ' (' + c.m + ')' : '') : c.deplace ? 'Séance du ' + D(c.ancien_d) + ' ' + c.ancien_h + ' déplacée au ' + D(c.d) + ' à ' + c.h : c.nouveau ? 'Nouvelle séance le ' + D(c.d) + ' à ' + c.h : "L'emploi du temps du groupe a changé : consultez le calendrier." }; },
      ar: function (c) { return { t: 'تغيير في التوقيت — ' + c.g, b: c.annule ? 'أُلغيت حصة ' + D(c.d) + ' على الساعة ' + c.h + (c.m ? ' (' + c.m + ')' : '') : c.deplace ? 'نُقلت حصة ' + D(c.ancien_d) + ' ' + c.ancien_h + ' إلى ' + D(c.d) + ' على الساعة ' + c.h : c.nouveau ? 'حصة جديدة يوم ' + D(c.d) + ' على الساعة ' + c.h : 'تغيّر جدول المجموعة: راجعوا الجدول.' }; },
      en: function (c) { return { t: 'Schedule change — ' + c.g, b: c.annule ? 'Class of ' + D(c.d) + ' at ' + c.h + ' cancelled' + (c.m ? ' (' + c.m + ')' : '') : c.deplace ? 'Class of ' + D(c.ancien_d) + ' ' + c.ancien_h + ' moved to ' + D(c.d) + ' at ' + c.h : c.nouveau ? 'New class on ' + D(c.d) + ' at ' + c.h : 'The group schedule changed: see the calendar.' }; } },
    annonce: {
      fr: function (c) { return { t: 'Annonce', b: c.t }; }, ar: function (c) { return { t: 'إعلان', b: c.t }; }, en: function (c) { return { t: 'Announcement', b: c.t }; } },
    absence: {
      fr: function (c) { return { t: 'Absence', b: c.e + ' était absent(e) au cours ' + c.g + ' du ' + D(c.d) }; },
      ar: function (c) { return { t: 'غياب', b: 'تغيّب ' + c.e + ' عن حصة ' + c.g + ' بتاريخ ' + D(c.d) }; },
      en: function (c) { return { t: 'Absence', b: c.e + ' was absent from ' + c.g + ' on ' + D(c.d) }; } },
    paiement_du: {
      fr: function (c) { return { t: c.q === 'retard' ? 'Paiement en retard' : 'Paiement à venir', b: c.e + ' : ' + M(c.m) + (c.q === 'avant' ? ' à régler avant le ' + D(c.d) : c.q === 'jour' ? " à régler aujourd'hui" : ' en retard depuis le ' + D(c.d)) }; },
      ar: function (c) { return { t: c.q === 'retard' ? 'دفع متأخر' : 'دفع قريب', b: c.e + ' : ' + M(c.m) + (c.q === 'avant' ? ' يُدفع قبل ' + D(c.d) : c.q === 'jour' ? ' يُدفع اليوم' : ' متأخر منذ ' + D(c.d)) }; },
      en: function (c) { return { t: c.q === 'retard' ? 'Payment overdue' : 'Payment due soon', b: c.e + ': ' + M(c.m) + (c.q === 'avant' ? ' due before ' + D(c.d) : c.q === 'jour' ? ' due today' : ' overdue since ' + D(c.d)) }; } },
    paiement_recu: {
      fr: function (c) { return { t: 'Paiement reçu', b: M(c.m) + ' pour ' + c.e + ' — reçu ' + c.r }; },
      ar: function (c) { return { t: 'تم استلام الدفع', b: M(c.m) + ' عن ' + c.e + ' — وصل ' + c.r }; },
      en: function (c) { return { t: 'Payment received', b: M(c.m) + ' for ' + c.e + ' — receipt ' + c.r }; } },
    fichier: {
      fr: function (c) { return { t: 'Nouveau fichier — ' + c.g, b: c.t }; }, ar: function (c) { return { t: 'ملف جديد — ' + c.g, b: c.t }; }, en: function (c) { return { t: 'New file — ' + c.g, b: c.t }; } },
    evaluation: {
      fr: function (c) { return { t: 'Évaluation publiée', b: 'Le suivi de ' + c.e + ' (' + c.mois + ') est disponible.' }; },
      ar: function (c) { return { t: 'تقييم جديد', b: 'متابعة ' + c.e + ' (' + c.mois + ') متوفرة.' }; },
      en: function (c) { return { t: 'Evaluation published', b: 'The progress report of ' + c.e + ' (' + c.mois + ') is available.' }; } },
    message: {
      fr: function (c) { return { t: 'Nouveau message', b: 'De ' + c.de }; }, ar: function (c) { return { t: 'رسالة جديدة', b: 'من ' + c.de }; }, en: function (c) { return { t: 'New message', b: 'From ' + c.de }; } },
    horaire_demande: {
      fr: function (c) { return { t: 'Demande du prof', b: c.p + ' demande ' + (c.t === 'annuler' ? "l'annulation" : 'le déplacement') + ' de la séance ' + c.g + ' du ' + D(c.d) }; },
      ar: function (c) { return { t: 'طلب من الأستاذ', b: c.p + ' يطلب ' + (c.t === 'annuler' ? 'إلغاء' : 'نقل') + ' حصة ' + c.g + ' بتاريخ ' + D(c.d) }; },
      en: function (c) { return { t: 'Teacher request', b: c.p + ' asks to ' + (c.t === 'annuler' ? 'cancel' : 'move') + ' the ' + c.g + ' class of ' + D(c.d) }; } },
    horaire_reponse: {
      fr: function (c) { return { t: 'Réponse à votre demande', b: (c.ok ? 'Acceptée' : 'Refusée') + (c.r ? ' — ' + c.r : '') }; },
      ar: function (c) { return { t: 'الرد على طلبكم', b: (c.ok ? 'مقبول' : 'مرفوض') + (c.r ? ' — ' + c.r : '') }; },
      en: function (c) { return { t: 'Reply to your request', b: (c.ok ? 'Accepted' : 'Declined') + (c.r ? ' — ' + c.r : '') }; } },
    bilan_jour: {
      fr: function (c) { return { t: 'Bilan de caisse du ' + D(c.d), b: 'Encaissé ' + M(c.e) + ' (' + c.n + ' paiement(s))' + (c.qui ? ' — ' + c.qui : '') + ' · Dépensé ' + M(c.s) + ' · Solde ' + M(c.r) }; },
      ar: function (c) { return { t: 'حصيلة صندوق ' + D(c.d), b: 'المحصَّل ' + M(c.e) + ' (' + c.n + ' دفعة)' + (c.qui ? ' — ' + c.qui : '') + ' · المصروف ' + M(c.s) + ' · الرصيد ' + M(c.r) }; },
      en: function (c) { return { t: 'Cash report of ' + D(c.d), b: 'Collected ' + M(c.e) + ' (' + c.n + ' payment(s))' + (c.qui ? ' — ' + c.qui : '') + ' · Spent ' + M(c.s) + ' · Balance ' + M(c.r) }; } },
    derogation_demande: {
      fr: function (c) { return { t: 'Demande de dérogation', b: c.p + ' demande l\'annulation du paiement ' + c.r + ' (' + M(c.m) + ') : ' + c.mo }; },
      ar: function (c) { return { t: 'طلب استثناء', b: c.p + ' يطلب إلغاء الدفعة ' + c.r + ' (' + M(c.m) + ') : ' + c.mo }; },
      en: function (c) { return { t: 'Exception request', b: c.p + ' asks to cancel payment ' + c.r + ' (' + M(c.m) + '): ' + c.mo }; } },
    derogation_reponse: {
      fr: function (c) { return { t: 'Réponse à votre demande de dérogation', b: (c.ok ? 'Accordée' : 'Refusée') + (c.r ? ' — paiement ' + c.r : '') + (c.rep ? ' — ' + c.rep : '') }; },
      ar: function (c) { return { t: 'الرد على طلب الاستثناء', b: (c.ok ? 'مقبول' : 'مرفوض') + (c.r ? ' — الدفعة ' + c.r : '') + (c.rep ? ' — ' + c.rep : '') }; },
      en: function (c) { return { t: 'Reply to your exception request', b: (c.ok ? 'Granted' : 'Declined') + (c.r ? ' — payment ' + c.r : '') + (c.rep ? ' — ' + c.rep : '') }; } },
    cloture_ecart: {
      fr: function (c) { return { t: 'Écart de caisse', b: c.p + ' : espèces attendues ' + M(c.a) + ', comptées ' + M(c.c) + ' (écart ' + (c.e > 0 ? '+' : '') + M(c.e) + ')' }; },
      ar: function (c) { return { t: 'فرق في الصندوق', b: c.p + ' : المنتظر ' + M(c.a) + '، المعدود ' + M(c.c) + ' (الفرق ' + (c.e > 0 ? '+' : '') + M(c.e) + ')' }; },
      en: function (c) { return { t: 'Cash difference', b: c.p + ': expected cash ' + M(c.a) + ', counted ' + M(c.c) + ' (difference ' + (c.e > 0 ? '+' : '') + M(c.e) + ')' }; } },
    licence: {
      fr: function (c) { var q = c.j < 0 ? '' : c.j == 0 ? 'aujourd\'hui' : c.j == 1 ? 'demain' : 'dans ' + c.j + ' jours';
        return { t: q ? 'Licence Siraj : se termine ' + q : 'Licence Siraj terminée', b: (q ? 'Votre licence Siraj se termine ' + q + '.' : 'Votre licence Siraj est terminée.') + ' Pour continuer à utiliser Siraj sans interruption (élèves, paiements, espace parents), pensez à la renouveler auprès de JawlaDev. Sans renouvellement, l\'école passe en lecture seule.' }; },
      ar: function (c) { var q = c.j < 0 ? '' : c.j == 0 ? 'اليوم' : c.j == 1 ? 'غدًا' : c.j == 2 ? 'بعد يومين' : c.j <= 10 ? 'بعد ' + c.j + ' أيام' : 'بعد ' + c.j + ' يومًا';
        return { t: q ? 'ترخيص سراج: ينتهي ' + q : 'انتهى ترخيص سراج', b: (q ? 'ينتهي ترخيص سراج ' + q + '.' : 'انتهى ترخيص سراج.') + ' لمواصلة استعمال سراج دون انقطاع (التلاميذ، المدفوعات، فضاء الأولياء)، جدّدوه لدى JawlaDev. دون تجديد، تصبح المدرسة للقراءة فقط.' }; },
      en: function (c) { var q = c.j < 0 ? '' : c.j == 0 ? 'today' : c.j == 1 ? 'tomorrow' : 'in ' + c.j + ' days';
        return { t: q ? 'Siraj licence ends ' + q : 'Siraj licence has ended', b: (q ? 'Your Siraj licence ends ' + q + '.' : 'Your Siraj licence has ended.') + ' To keep using Siraj without interruption (students, payments, parent space), renew it with JawlaDev. Without renewal, the school becomes read-only.' }; } }
  };
  var ALWAYS = ['horaire_demande', 'horaire_reponse', 'licence', 'derogation_demande', 'derogation_reponse', 'cloture_ecart'];

  function render(type, lang, ctx) { var t = T[type]; if (!t) return { t: type, b: '' }; return (t[lang] || t.fr)(ctx || {}); }
  // Quota d'e-mails : le quota réel du compte Google s'il est lisible, plus un plafond de 40 par école et par tranche de 6 h.
  function mailAllowed() {
    try { if (MailApp.getRemainingDailyQuota() < 10) return false; } catch (e) { /* quota illisible : plafond local seul */ }
    return Format.allow('MAILD_' + Store.tenantCode() + '_' + Dates.today() + '_' + Math.floor(Number(Dates.now().slice(11, 13)) / 6), 40, 21600);
  }

  // Envoie la notification à chaque utilisateur (boîte + e-mail), en respectant les réglages de l'école et les préférences.
  function toUsers(ids, type, ctx, opts) {
    opts = opts || {}; var p = Params.get(); var n = 0;
    if (ALWAYS.indexOf(type) < 0 && p['notif_' + type] === '0') return 0;
    var users = Users.list().reduce(function (m, u) { m[u.id] = u; return m; }, {});
    var rows = Store.readTable('Notifs'); var have = {}; if (opts.cle) rows.forEach(function (r) { if (r.cle) have[r.cle + '|' + r.user_id] = 1; });
    var seen = {};
    (ids || []).forEach(function (id) {
      var u = users[id]; if (!u || u.actif !== '1' || seen[id]) return; seen[id] = 1;
      if (ALWAYS.indexOf(type) < 0 && String(u.notif_off || '').split(',').indexOf(type) >= 0) return;
      if (opts.cle && have[opts.cle + '|' + id]) return;
      var msg = render(type, Users.lang(u), ctx);
      rows.push({ id: newId_('T'), user_id: id, type: type, titre: msg.t, corps: msg.b, date: Dates.now(), lu: '0', cle: opts.cle || '' }); n += 1;
      if (p.email_notifs === '1' && u.email && !opts.sans_email && Users.canal(u, 'email') && mailAllowed()) {
        try { MailApp.sendEmail({ to: u.email, subject: (p.nom || 'Siraj') + ' — ' + msg.t, body: msg.b + '\n\n— ' + (p.nom || 'Siraj') + '\n' + Tenants.lien(Store.tenantCode()) }); } catch (e) { Logger.log('E-mail non envoyé : ' + e.message); }
      }
      if (!opts.sans_sms) Sms.notify(u, type, msg); // SMS : type coché par le directeur ET canal choisi par la personne
    });
    if (n) { if (rows.length > 4000) rows = rows.slice(rows.length - 3000); Store.writeTable('Notifs', rows); }
    return n;
  }
  function groupAudience(groupeId, includeProf) {
    var g = Groups.get(groupeId); if (!g) return [];
    var ids = []; var eleves = Students.list().reduce(function (m, e) { m[e.id] = e; return m; }, {});
    Store.readTable('Inscriptions').forEach(function (i) { if (i.groupe_id === groupeId && i.statut === 'active' && eleves[i.eleve_id] && eleves[i.eleve_id].parent_id) ids.push(eleves[i.eleve_id].parent_id); });
    if (includeProf && g.prof_id) ids.push(g.prof_id);
    return ids;
  }
  function toGroup(groupeId, type, ctx, opts) { opts = opts || {}; return toUsers(groupAudience(groupeId, opts.include_prof), type, ctx, opts); }
  function staffWith(droit) { return Users.list().filter(function (u) { return u.actif === '1' && Users.has(u, droit); }).map(function (u) { return u.id; }); }
  function toStaff(droit, type, ctx, opts) { return toUsers(staffWith(droit), type, ctx, opts); }

  // Cible d'une annonce : { tous, roles:[], niveaux:[], groupes:[], users:[] } -> identifiants d'utilisateurs.
  function audience(cible) {
    cible = cible || {}; var ids = {}; var users = Users.list().filter(function (u) { return u.actif === '1'; });
    var eleves = Students.list(); var ins = Store.readTable('Inscriptions').filter(function (i) { return i.statut === 'active'; });
    var groups = Groups.list();
    if (cible.tous) users.forEach(function (u) { ids[u.id] = 1; });
    (cible.roles || []).forEach(function (r) { users.forEach(function (u) { if (u.role === r) ids[u.id] = 1; }); });
    (cible.users || []).forEach(function (id) { ids[id] = 1; });
    (cible.niveaux || []).forEach(function (nid) {
      eleves.forEach(function (e) { if (e.niveau_id === nid && e.parent_id) ids[e.parent_id] = 1; });
      groups.forEach(function (g) { if (g.niveau_id === nid && g.prof_id) ids[g.prof_id] = 1; });
    });
    (cible.groupes || []).forEach(function (gid) {
      var g = groups.filter(function (x) { return x.id === gid; })[0]; if (g && g.prof_id) ids[g.prof_id] = 1;
      ins.forEach(function (i) { if (i.groupe_id === gid) { var e = eleves.filter(function (x) { return x.id === i.eleve_id; })[0]; if (e && e.parent_id) ids[e.parent_id] = 1; } });
    });
    return Object.keys(ids);
  }
  function inbox(user, limit) {
    var rows = Store.readTable('Notifs').filter(function (r) { return r.user_id === user.id; }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
    return { non_lues: rows.filter(function (r) { return r.lu !== '1'; }).length, liste: rows.slice(0, limit || 60) };
  }
  function unread(user) { return Store.readTable('Notifs').filter(function (r) { return r.user_id === user.id && r.lu !== '1'; }).length; }
  function markRead(user, id) {
    var rows = Store.readTable('Notifs'); var ch = false;
    rows.forEach(function (r) { if (r.user_id === user.id && r.lu !== '1' && (!id || r.id === id)) { r.lu = '1'; ch = true; } });
    if (ch) Store.writeTable('Notifs', rows); return true;
  }

  // ----- Planificateur (toutes les 15 minutes, école par école) -----
  function seancesFor(date) { return Seances.list().filter(function (s) { return s.date === date && s.statut !== 'annulee'; }); }
  function tick() {
    var now = Dates.now(); var today = now.slice(0, 10); var hm = now.slice(11); var p = Params.get(); var out = { rappels: 0, relances: 0, generees: 0 };
    var cache = CacheService.getScriptCache(); var ck = 'DAY_' + Store.tenantCode() + '_' + today;
    if (!cache.get(ck)) { // une fois par jour : séances, échéances, licence
      out.generees = Seances.generateAll(); Billing.sync({});
      cache.put(ck, '1', 21600);
    }
    var rk = 'REL_' + Store.tenantCode() + '_' + today;
    if (hm >= '08:00' && !cache.get(rk)) {
      out.relances = Billing.relances(); cache.put(rk, '1', 21600);
      var lic = Tenants.licenceAlerte();
      if (lic) toUsers(Users.list().filter(function (u) { return u.role === 'admin' && u.actif === '1'; }).map(function (u) { return u.id; }), 'licence', { j: lic.jours }, { cle: 'lic_' + today });
    }
    var bk = 'BIL_' + Store.tenantCode() + '_' + today;
    if (hm >= '19:00' && !cache.get(bk)) { // bilan de caisse du jour pour la direction (même absente), si la journée a eu de l'activité
      cache.put(bk, '1', 21600); var adm = Users.list().filter(function (u) { return u.role === 'admin' && u.actif === '1'; })[0];
      if (adm) { var j = Accounting.journal(adm, today); if (j.nb_encaisse || j.sorties || j.annules) out.bilan = toStaff('compta', 'bilan_jour', { d: today, e: j.encaisse, n: j.nb_encaisse, s: j.sorties, r: j.solde, qui: j.par_encaisseur.map(function (p) { return p.nom + ' ' + M(p.total); }).join(', ') }, { cle: 'bilan_' + today }); }
    }
    var groupsById = Groups.list().reduce(function (m, g) { m[g.id] = g; return m; }, {});
    var salles = Store.readTable('Salles').reduce(function (m, s) { m[s.id] = s.nom; return m; }, {});
    if (p.rappel_veille === '1' && hm >= '18:00') {
      seancesFor(Dates.addDays(today, 1)).forEach(function (s) { var g = groupsById[s.groupe_id]; if (g) out.rappels += toUsers(groupAudience(s.groupe_id, true), 'rappel_veille', { g: g.nom, h: s.debut, s: salles[s.salle_id] || '' }, { cle: 'veille_' + s.id }); });
    }
    if (p.rappel_1h === '1') {
      var nm = Dates.minutes(hm);
      seancesFor(today).forEach(function (s) { var d = Dates.minutes(s.debut) - nm; if (d > 20 && d <= 75) { var g = groupsById[s.groupe_id]; if (g) out.rappels += toUsers(groupAudience(s.groupe_id, true), 'rappel_1h', { g: g.nom, h: s.debut, s: salles[s.salle_id] || '' }, { cle: 'h1_' + s.id }); } });
    }
    return out;
  }
  return { toUsers: toUsers, toGroup: toGroup, toStaff: toStaff, audience: audience, inbox: inbox, unread: unread, markRead: markRead, tick: tick, render: render, groupAudience: groupAudience };
})();

// Déclencheur horaire : parcourt toutes les écoles actives.
function tickAll() {
  Store.setTenant('', '');
  Tenants.list().forEach(function (c) {
    try { Tenants.use(c.code); Notify.tick(); } catch (e) { Logger.log('tick ' + c.code + ' : ' + e.message); }
  });
  Store.setTenant('', '');
}
