<?php
// Routeur du serveur PHP intégré (tests) : imite les règles de .htaccess pour l'API d'administration.
$p = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/jawla-admin/v1/(ping|clients|evaluation|licence|sauvegardes?|restauration)(/S[0-9]{14}[a-f0-9]{8}/fichier)?/?$~', $p) || preg_match('~^/jawla-admin/v1/telechargement/[a-f0-9]{32}/?$~', $p)) { require __DIR__ . '/../public/jawla-admin.php'; return true; }
return false;
