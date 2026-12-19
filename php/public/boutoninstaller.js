/* boutoninstaller — « Installer l'application » (PWA). Autonome (style inclus), sans dépendance. Usage : voir README.md.
 * RÈGLE COMMUNE : toute application non installée affiche TOUJOURS le bouton / la bande ; installée (display-mode: standalone), il disparaît.
 *   - Chrome / Edge / Android : bouton natif (beforeinstallprompt)
 *   - iPhone / iPad (Safari)  : consigne « Partager → Sur l'écran d'accueil »
 *   - Autres (Firefox, Safari ordinateur, critères PWA non remplis, invitation déjà refusée) : repli « Menu du navigateur → Installer l'application »
 * Une seule présentation : la PASTILLE « Installer » (bouton arrondi, icône de l'application à la place de la flèche ↓, repli ↓ si `icone` absente ou illisible).
 * Un clic : Chrome / Edge / Android = installation directe ; iPhone / iPad et autres navigateurs = infobulle avec la consigne. Pas de croix.
 *   BoutonInstaller.monter({ cible: '#barre', icone: 'icon-192.png', langue: 'fr', serviceWorker: 'sw.js' })   // sans cible : pastille flottante en haut
 *   BoutonInstaller.maj({ langue: 'ar' })      // quand la langue change
 * (`mode: 'bandeau'` / `'pastille'` / `'bouton'` sont acceptés : même rendu.)
 */
(function (root, factory) { if (typeof module === 'object' && module.exports) module.exports = factory(); else root.BoutonInstaller = factory(); })(typeof self !== 'undefined' ? self : this, function () {
  'use strict';
  var TEXTES = {
    fr: { installer: 'Installer', titre: function (n) { return 'Installer ' + n; }, sous: 'Accès direct depuis votre écran d’accueil, en plein écran.', fermer: 'Fermer',
      ios: 'Pour installer : touchez Partager, puis « Sur l\'écran d\'accueil ».', menu: 'Pour installer : menu du navigateur, puis « Installer l\'application ».',
      iosHtml: 'Touchez <b>Partager</b> <span aria-hidden="true">⬆️</span> puis <b>« Sur l’écran d’accueil »</b>.', menuHtml: 'Menu du navigateur <span aria-hidden="true">⋮</span> → <b>« Installer l’application »</b>.' },
    en: { installer: 'Install', titre: function (n) { return 'Install ' + n; }, sous: 'One tap from your home screen, full screen.', fermer: 'Close',
      ios: 'To install: tap Share, then "Add to Home Screen".', menu: 'To install: browser menu, then "Install app".',
      iosHtml: 'Tap <b>Share</b> <span aria-hidden="true">⬆️</span> then <b>“Add to Home Screen”</b>.', menuHtml: 'Browser menu <span aria-hidden="true">⋮</span> → <b>“Install app”</b>.' },
    ar: { installer: 'تثبيت', titre: function (n) { return 'تثبيت ' + n; }, sous: 'وصول مباشر من شاشتك الرئيسية، بملء الشاشة.', fermer: 'إغلاق',
      ios: 'للتثبيت: اضغط على مشاركة ثم «إضافة إلى الشاشة الرئيسية».', menu: 'للتثبيت: قائمة المتصفح ثم «تثبيت التطبيق».',
      iosHtml: 'اضغط على <b>مشاركة</b> <span aria-hidden="true">⬆️</span> ثم <b>«إضافة إلى الشاشة الرئيسية»</b>.', menuHtml: 'قائمة المتصفح <span aria-hidden="true">⋮</span> ← <b>«تثبيت التطبيق»</b>.' }
  };
  var CSS = '.bi-pill{display:inline-flex;align-items:center;gap:8px;max-width:100%;padding:7px 14px 7px 8px;border:1px solid rgba(255,255,255,.18);border-radius:999px;background:var(--bi-main,#16598D);color:#fff;font:600 .88rem/1.2 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;cursor:pointer;box-shadow:0 1px 6px rgba(0,0,0,.2)}' +
    '.bi-pill[hidden]{display:none}.bi-pill:hover{background:var(--bi-accent2,#2FB5B4);border-color:#fff}.bi-pill:focus-visible{outline:2px solid var(--bi-accent2,#2FB5B4);outline-offset:2px}' +
    '.bi-ico{width:22px;height:22px;border-radius:50%;background:#fff;object-fit:cover;flex:none}.bi-arrow{display:inline-grid;place-items:center;width:22px;height:22px;border-radius:50%;background:rgba(255,255,255,.2);flex:none;font-size:.95rem;line-height:1}' +
    ':root[data-theme="dark"] .bi-pill{background:var(--bi-main,#1F6FB0);border-color:rgba(255,255,255,.28)}' +
    '.bi-tip{position:fixed;z-index:60;max-width:min(300px,calc(100vw - 24px));padding:12px 14px;border-radius:12px;background:#fff;color:#1B1D23;border:1px solid #DADFE8;box-shadow:0 6px 24px rgba(0,0,0,.25);font:.9rem/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' +
    '.bi-tip[hidden]{display:none}.bi-tip svg{vertical-align:middle;width:1.2em;height:1.2em;margin:0 2px}:root[data-theme="dark"] .bi-tip{background:#232733;color:#E8EAF0;border-color:#3A4052}';
  var etat = { langue: 'fr', t: null, btn: null, tip: null, differe: null, ios: false, installee: false, opts: {}, rendre: null };

  function texte(cle, arg) {
    var perso = etat.opts.libelles && etat.opts.libelles[etat.langue] && etat.opts.libelles[etat.langue][cle];
    var base = (TEXTES[etat.langue] || TEXTES.fr)[cle]; if (base === undefined) base = TEXTES.fr[cle];
    var s = perso || (typeof base === 'function' ? base(arg) : base);
    return etat.t ? etat.t(s) : s;
  }
  function style() { if (document.getElementById('bi-style')) return; var s = document.createElement('style'); s.id = 'bi-style'; s.textContent = CSS; document.head.appendChild(s); }
  function el(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; }
  function detecter(sim) {
    var ua = navigator.userAgent;
    etat.installee = sim ? sim === 'installee' : ((window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true);
    etat.ios = sim ? sim === 'iphone' : (/iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1));
  }
  function consigne() { return etat.ios ? 'ios' : 'menu'; }
  function installerOuConsigne(sim) {
    if (etat.differe) { var d = etat.differe; d.prompt(); Promise.resolve(d.userChoice).then(function () { etat.differe = null; if (!sim && etat.cacher) etat.cacher(); else if (etat.rendre) etat.rendre(); }); }
  }

  var PARTAGER = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3M8 7l4-4 4 4"/><path d="M5 11v9h14v-9"/></svg>';
  // Pastille « Installer » (tous les modes : bouton, bandeau, pastille) : icône de l'application (opts.icone, repli ↓), un seul clic.
  function monterPastille(opts, sim) {
    var nom = opts.nom || document.title || 'l’application';
    var cible = typeof opts.cible === 'string' ? document.querySelector(opts.cible) : opts.cible;
    var btn = el('button', 'bi-pill'); btn.type = 'button'; btn.hidden = true;
    var ico = el('span', 'bi-ico-zone'); ico.style.display = 'inline-flex'; var lib = el('span'); btn.appendChild(ico); btn.appendChild(lib);
    function fleche() { ico.textContent = ''; ico.appendChild(el('span', 'bi-arrow', '↓')); ico.firstChild.setAttribute('aria-hidden', 'true'); }
    if (opts.icone) { var im = el('img', 'bi-ico'); im.alt = ''; im.onerror = fleche; im.src = opts.icone; ico.appendChild(im); } else fleche();
    if (cible) cible.appendChild(btn); else { btn.style.cssText = 'position:fixed;top:12px;inset-inline-end:12px;z-index:50'; document.body.appendChild(btn); }
    var tip = el('div', 'bi-tip'); tip.setAttribute('role', 'dialog'); tip.hidden = true; document.body.appendChild(tip);
    etat.btn = btn; etat.tip = tip; etat.mode = opts.mode || 'bouton';
    function fermer() { tip.hidden = true; btn.setAttribute('aria-expanded', 'false'); }
    function placer() {
      var r = btn.getBoundingClientRect(); tip.hidden = false; var w = tip.offsetWidth; var rtl = etat.langue === 'ar';
      var gauche = rtl ? r.right - w : r.left; gauche = Math.max(12, Math.min(gauche, document.documentElement.clientWidth - w - 12));
      tip.style.top = Math.min(r.bottom + 8, window.innerHeight - tip.offsetHeight - 8) + 'px'; tip.style.left = gauche + 'px';
    }
    etat.cacher = function () { btn.hidden = true; fermer(); };
    etat.rendre = function () {
      lib.textContent = texte('installer'); btn.setAttribute('aria-label', texte('titre', nom)); tip.dir = btn.dir = etat.langue === 'ar' ? 'rtl' : '';
      var k = consigne() + 'Html'; tip.innerHTML = (opts.libelles && opts.libelles[etat.langue] && opts.libelles[etat.langue][k]) || texte(k);
      if (etat.ios) tip.innerHTML = tip.innerHTML.replace('<span aria-hidden="true">⬆️</span>', PARTAGER);
      btn.title = etat.differe ? texte('sous') : '';
      btn.hidden = etat.installee && !opts.forcer; if (btn.hidden) fermer();
    };
    btn.setAttribute('aria-haspopup', 'dialog'); btn.setAttribute('aria-expanded', 'false');
    btn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      if (etat.differe) { installerOuConsigne(sim); return; }
      if (tip.hidden) { placer(); btn.setAttribute('aria-expanded', 'true'); } else fermer();
    });
    document.addEventListener('click', function (ev) { if (!tip.hidden && !tip.contains(ev.target)) fermer(); });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') fermer(); });
    window.addEventListener('resize', function () { if (!tip.hidden) placer(); });
    return btn;
  }

  // opts.simuler (démo / tests) : 'chrome' | 'iphone' | 'firefox' | 'installee'
  function monter(opts) {
    opts = opts || {}; etat.opts = opts; etat.langue = opts.langue || (document.documentElement.lang || 'fr').slice(0, 2).toLowerCase(); if (!TEXTES[etat.langue]) etat.langue = 'fr'; etat.t = opts.t || null; style();
    var sim = opts.simuler || '';
    detecter(sim);
    var el1 = monterPastille(opts, sim);
    etat.rendre();
    // Chrome / Edge / Android : le bouton natif remplace le repli dès que le navigateur l'annonce.
    function natif(e) { etat.differe = e; etat.rendre(); }
    if (sim === 'chrome') natif({ prompt: function () {}, userChoice: Promise.resolve({}) });
    else if (!sim) window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); natif(e); });
    window.addEventListener('appinstalled', function () { etat.installee = true; etat.differe = null; etat.rendre(); if (opts.surInstallation) opts.surInstallation(); });
    if (!sim && opts.serviceWorker && 'serviceWorker' in navigator && location.protocol.indexOf('http') === 0) navigator.serviceWorker.register(opts.serviceWorker).catch(function () {});
    return el1;
  }
  function maj(opts) {
    opts = opts || {};
    if (opts.langue && TEXTES[opts.langue]) etat.langue = opts.langue;
    if (opts.t) etat.t = opts.t;
    if (etat.rendre) etat.rendre();
  }
  return { monter: monter, maj: maj, installee: function () { return etat.installee; } };
});
