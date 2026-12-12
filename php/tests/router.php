<?php
// Routeur du serveur PHP intégré (tests) : imite les règles de .htaccess pour l'API d'administration.
$p = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/jawla-admin/v1/(ping|clients|evaluation|licence|sauvegardes?|restauration)(/[A-Za-z0-9.-]+/fichier)?/?$~', $p) || preg_match('~^/jawla-admin/v1/(telechargement|fichier)/[a-f0-9]{32,48}/?$~', $p)) { require __DIR__ . '/../public/jawla-admin.php'; return true; }
return false;
