/* Siraj (PHP) : service worker + bande « Installer Siraj » (même comportement que la page d'accueil de la version Google).
   Chrome / Edge / Android : bouton Installer ; iPhone / iPad : consigne Safari. La bande ne revient qu'après 7 jours si on la ferme.
   Nécessite HTTPS pour l'installation. Le fichier est chargé par index.php : app.html (généré) n'est pas modifié. */
(function () {
  'use strict';
  var KEY = 'pwa-install-dismissed';
  var SNOOZE_MS = 7 * 24 * 3600 * 1000;
  var deferred = null;
  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* ignore */ } }
  function snoozed() { var t = Number(get(KEY)); return t && Date.now() - t < SNOOZE_MS; }

  var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
  var ua = navigator.userAgent;
  var iOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var safari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);

  // 1. Service worker (exigé par Chrome / Edge pour proposer l'installation)
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () { /* HTTPS requis */ }); });
  }
  if (standalone) return; // déjà installée : pas de bande

  var css = document.createElement('style');
  css.textContent =
    '#install-banner{display:none;position:fixed;top:0;left:0;right:0;z-index:99999;align-items:center;gap:12px;margin:8px;padding:10px 12px;border-radius:14px;color:#fff;background:linear-gradient(135deg,#16598D,#2FB5B4);box-shadow:0 2px 10px rgba(0,0,0,.18);font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' +
    '#install-banner .install-icon{width:40px;height:40px;border-radius:10px;background:#fff;flex:none}' +
    '#install-banner .install-text{display:grid;gap:1px;flex:1;min-width:0}' +
    '#install-banner strong{font-size:1rem}' +
    '#install-banner .install-sub,#install-banner .install-ios{font-size:.85rem;opacity:.95}' +
    '#install-banner .install-ios[hidden]{display:none}' +
    '#install-btn{flex:none;padding:9px 16px;border:0;border-radius:10px;background:#fff;color:#16598D;font:inherit;font-weight:700;cursor:pointer}' +
    '#install-btn:hover{background:#f1fafa}#install-btn[hidden]{display:none}' +
    '#install-banner .install-close{flex:none;width:32px;height:32px;border:0;border-radius:50%;background:transparent;color:#fff;font-size:1.4rem;line-height:1;opacity:.75;cursor:pointer}' +
    '#install-banner .install-close:hover{opacity:1;background:rgba(255,255,255,.18)}' +
    '@media (max-width:640px){#install-banner .install-sub{display:none}}';
  document.head.appendChild(css);

  var banner = document.createElement('div');
  banner.id = 'install-banner';
  banner.setAttribute('role', 'region');
  banner.setAttribute('aria-label', "Installer l'application");
  banner.innerHTML =
    '<img class="install-icon" src="icon-192.png" alt="">' +
    '<div class="install-text"><strong>Installer Siraj</strong>' +
    '<span class="install-sub">Accès direct depuis votre écran d\'accueil, en plein écran.</span>' +
    '<span class="install-ios" hidden>Touchez <b>Partager</b> <span aria-hidden="true">⬆️</span> puis <b>« Sur l\'écran d\'accueil »</b>.</span></div>' +
    '<button id="install-btn" type="button">Installer</button>' +
    '<button id="install-close" class="install-close" type="button" aria-label="Fermer">&times;</button>';
  document.body.appendChild(banner);
  var btn = document.getElementById('install-btn');
  var iosHint = banner.querySelector('.install-ios');
  function show() { if (!snoozed()) banner.style.display = 'flex'; }
  function hide() { banner.style.display = 'none'; }

  // 2. Chrome / Edge / Android : événement d'installation natif
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    btn.hidden = false; iosHint.hidden = true;
    show();
  });
  btn.addEventListener('click', function () {
    if (!deferred) return;
    deferred.prompt();
    Promise.resolve(deferred.userChoice).then(function () { deferred = null; hide(); });
  });
  window.addEventListener('appinstalled', function () { deferred = null; hide(); });

  // 3. iPhone / iPad : pas de bouton natif → consigne (Safari uniquement)
  if (iOS) {
    btn.hidden = true;
    if (safari) { iosHint.hidden = false; banner.querySelector('.install-sub').style.display = 'none'; show(); }
  }

  // 4. Fermer la bande
  document.getElementById('install-close').addEventListener('click', function () { set(KEY, String(Date.now())); hide(); });
})();
