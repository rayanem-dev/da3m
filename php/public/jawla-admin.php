<?php
// API d'administration en lecture seule pour la console JawlaDev (voir src/JawlaAdmin.php). Atteinte par /jawla-admin/v1/ping et /jawla-admin/v1/clients.
declare(strict_types=1);
header('Cache-Control: no-store'); header('Content-Type: application/json; charset=utf-8');
try { require __DIR__ . '/_boot.php'; JawlaAdmin::traiter(); }
catch (Throwable $e) { http_response_code(503); echo '{"ok":false}'; } // aucun détail
