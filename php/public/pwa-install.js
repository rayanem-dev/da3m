/* Siraj (PHP) : service worker + bandeau « Installer Siraj ». Règle JawlaDev : application non installée = bandeau TOUJOURS visible
   (jamais de report) ; installée (display-mode standalone / navigator.standalone) = aucun bandeau.
   Chrome / Edge / Android : bouton Installer ; iPhone / iPad (Safari) : consigne Partager ; autre navigateur : consigne
   « Menu du navigateur → Installer l'application ». Nécessite HTTPS. Chargé par index.php : app.html (généré) n'est pas modifié. */
(function () {
  'use strict';
  var deferred = null;
  function installee() { return (window.matchMedia && (matchMedia('(display-mode: standalone)').matches || matchMedia('(display-mode: fullscreen)').matches || matchMedia('(display-mode: minimal-ui)').matches)) || window.navigator.standalone === true; }
  var ua = navigator.userAgent;
  var iOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var safari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);

  // 1. Service worker (exigé par Chrome / Edge pour proposer l'installation)
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () { /* HTTPS requis */ }); });
  }
  if (installee()) return; // déjà installée : pas de bandeau

  var TX = {
    fr: { titre: 'Installer Siraj', sous: "Accès direct depuis votre écran d'accueil, en plein écran.", bouton: 'Installer', ios: 'Touchez <b>Partager</b> <span aria-hidden="true">⬆️</span> puis <b>« Sur l\'écran d\'accueil »</b>.', menu: 'Menu du navigateur <span aria-hidden="true">⋮</span> → <b>Installer l\'application</b>.', label: "Installer l'application" },
    ar: { titre: 'تثبيت سراج', sous: 'وصول مباشر من شاشتكم الرئيسية وبملء الشاشة.', bouton: 'تثبيت', ios: 'اضغطوا على <b>مشاركة</b> <span aria-hidden="true">⬆️</span> ثم <b>«إضافة إلى الشاشة الرئيسية»</b>.', menu: 'قائمة المتصفح <span aria-hidden="true">⋮</span> ← <b>تثبيت التطبيق</b>.', label: 'تثبيت التطبيق' },
    en: { titre: 'Install Siraj', sous: 'One tap from your home screen, full screen.', bouton: 'Install', ios: 'Tap <b>Share</b> <span aria-hidden="true">⬆️</span> then <b>“Add to Home Screen”</b>.', menu: 'Browser menu <span aria-hidden="true">⋮</span> → <b>Install app</b>.', label: 'Install the app' }
  };
  function langue() { var l = ''; try { l = localStorage.getItem('d3-lang') || ''; } catch (e) { /* ignore */ } if (!TX[l]) l = document.documentElement.lang; return TX[l] ? l : 'fr'; }

  var css = document.createElement('style');
  css.textContent =
    '#install-banner{position:fixed;left:0;right:0;bottom:0;z-index:99998;display:flex;align-items:center;gap:12px;margin:8px;padding:10px 12px;border-radius:14px;color:#fff;background:linear-gradient(135deg,#16598D,#2FB5B4);box-shadow:0 2px 10px rgba(0,0,0,.25);font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' +
    '#install-banner .install-icon{width:40px;height:40px;border-radius:10px;background:#fff;flex:none}' +
    '#install-banner .install-text{display:grid;gap:1px;flex:1;min-width:0}' +
    '#install-banner strong{font-size:1rem}' +
    '#install-banner .install-sub,#install-banner .install-aide{font-size:.85rem;opacity:.95}' +
    '#install-btn{flex:none;padding:9px 16px;border:0;border-radius:10px;background:#fff;color:#16598D;font:inherit;font-weight:700;cursor:pointer}' +
    '#install-btn:hover{background:#f1fafa}#install-btn[hidden]{display:none}' +
    'body.install-on{padding-bottom:76px}' +
    '@media (max-width:899px){#install-banner{bottom:calc(62px + env(safe-area-inset-bottom,0px))}body.install-on{padding-bottom:140px}}';   // au-dessus de la barre d\'onglets du mobile
  document.head.appendChild(css);

  var banner = document.createElement('div');
  banner.id = 'install-banner';
  banner.setAttribute('role', 'region');
  banner.innerHTML = '<img class="install-icon" src="icon-192.png" alt=""><div class="install-text"><strong></strong><span class="install-aide"></span></div><button id="install-btn" type="button" hidden></button>';
  document.body.appendChild(banner); document.body.classList.add('install-on');
  var btn = document.getElementById('install-btn'), titre = banner.querySelector('strong'), aide = banner.querySelector('.install-aide');
  function peindre() {
    var l = langue(), x = TX[l]; banner.dir = l === 'ar' ? 'rtl' : 'ltr'; banner.setAttribute('aria-label', x.label); titre.textContent = x.titre; btn.textContent = x.bouton;
    if (deferred) { btn.hidden = false; aide.textContent = x.sous; }
    else { btn.hidden = true; aide.innerHTML = iOS ? (safari ? x.ios : x.menu) : x.menu; }   // iPhone hors Safari : le menu du navigateur propose aussi « Sur l'écran d'accueil »
  }
  function cacher() { banner.style.display = 'none'; document.body.classList.remove('install-on'); }
  peindre();
  new MutationObserver(peindre).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] });

  // Chrome / Edge / Android : événement d'installation natif → bouton
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; peindre(); });
  btn.addEventListener('click', function () {
    if (!deferred) return;
    deferred.prompt();
    Promise.resolve(deferred.userChoice).then(function () { deferred = null; peindre(); });   // refus : le bandeau reste (non installée = visible)
  });
  window.addEventListener('appinstalled', function () { deferred = null; cacher(); });
  if (window.matchMedia) { var mq = matchMedia('(display-mode: standalone)'); (mq.addEventListener ? mq.addEventListener.bind(mq, 'change') : mq.addListener.bind(mq))(function () { if (installee()) cacher(); }); }
})();
