<?php
// Page de l'application (interface générée depuis la version Apps Script : voir README).
declare(strict_types=1);
$f = __DIR__ . '/app.html';
if (!is_file($f)) { http_response_code(500); echo 'app.html manquant : lancez « node appscript/dev/gen-php.js ».'; exit; }
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000');
header('Referrer-Policy: same-origin');
// Code école du lien d'invitation (?c=CODE) : transmis à la page, qui le propose à la connexion
$code = preg_replace('/[^A-Z0-9_-]/', '', strtoupper((string)($_GET['c'] ?? '')));
$demo = (string)($_GET['demo'] ?? ''); $demo = $demo === '' ? '' : (in_array($demo, ['directeur', 'secretaire', 'prof', 'parent'], true) ? $demo : 'directeur'); // ?demo=… : ouvre directement la démonstration
$rEmail = strtolower(trim((string)($_GET['reset'] ?? ''))); $rKey = (string)($_GET['k'] ?? ''); // lien d'invitation : ?c=CODE&reset=e-mail&k=secret ouvre le choix du mot de passe
$reset = ($code !== '' && preg_match('/^[a-f0-9]{20}$/', $rKey) && filter_var($rEmail, FILTER_VALIDATE_EMAIL)) ? ' window.__RESET = ' . json_encode(['email' => $rEmail, 'secret' => $rKey], JSON_HEX_TAG | JSON_HEX_AMP) . ';' : '';
$html = str_replace('window.__CODE = "";', 'window.__CODE = ' . json_encode($code) . ';' . ($demo !== '' ? ' window.__DEMO = ' . json_encode($demo) . ';' : '') . $reset, (string)file_get_contents($f));
$pwa = '<link rel="manifest" href="manifest.json"><link rel="stylesheet" href="themedynamique.css"><style>@media (max-width:899px){body.in .naim-racine{bottom:calc(var(--tb,56px) + 12px)}body.in .bdp-prefs{bottom:calc(var(--tb,56px) + 14px)}}</style><meta name="theme-color" content="#0E1B40">'
     . '<link rel="icon" type="image/png" sizes="32x32" href="favicon-32.png"><link rel="icon" type="image/png" sizes="192x192" href="icon-192.png">'
     . '<link rel="apple-touch-icon" href="apple-touch-icon.png"><meta name="mobile-web-app-capable" content="yes">'
     . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Siraj">';
$i = strpos($html, '</head>'); if ($i !== false) $html = substr_replace($html, $pwa, $i, 0); // première occurrence seulement
$i = strrpos($html, '</body>'); if ($i !== false) $html = substr_replace($html, '<style>:root{--bi-main:var(--p,#16598D);--bi-accent2:var(--p2,#2FB5B4)}</style><script src="boutoninstaller.js"></script><script src="themedynamique.js"></script><script src="naim.js"></script><script>(function(){function l(){var v=document.documentElement.lang;try{v=localStorage.getItem("d3-lang")||v}catch(e){}return["fr","ar","en"].indexOf(v)<0?"fr":v}BoutonInstaller.monter({evite:[".topbar .iconbtn","#side .brand","#shell .topbar .logo",".tabbar a",".bdp-prefs",".install .btn",".naim-bouton"],icone:"icon-192.png",nom:"Siraj",langue:l(),serviceWorker:"sw.js"});if(window.Naim)Naim.monter({app:"siraj"});new MutationObserver(function(){BoutonInstaller.maj({langue:l()})}).observe(document.documentElement,{attributes:true,attributeFilter:["lang"]});var M="",T=0;function tb(){var t=document.querySelector(".tabbar");document.documentElement.style.setProperty("--tb",(t&&t.offsetHeight?t.offsetHeight:56)+"px")}function th(){T=0;tb();var m=document.querySelector(".topbar")?"travail":"accueil";if(m===M||!window.ThemeDynamique)return;M=m;ThemeDynamique.monter({langue:l(),mode:m,entete:m==="travail"?".topbar":"",theme:{a:"var(--p2,#1F3470)",b:"var(--a,#E8B84A)",c:"var(--p,#0E1B40)"}})}function q(){if(!T)T=requestAnimationFrame(th)}addEventListener("resize",q);new MutationObserver(q).observe(document.body,{childList:true,subtree:true});th();new MutationObserver(function(){if(window.ThemeDynamique)ThemeDynamique.maj({langue:l()})}).observe(document.documentElement,{attributes:true,attributeFilter:["lang"]})})()</script>', $i, 0); // la dernière : le texte du script contient d'autres </body>
echo $html;
