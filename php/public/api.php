<?php
declare(strict_types=1);
require __DIR__ . '/_boot.php';
header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
$json = function (array $o, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR); exit; };
$m = $_SERVER['REQUEST_METHOD'] ?? '';
if ($m === 'GET') { // adresses publiques (équivalent de doGet d'Apps Script)
    try {
        Store::setTenant('', '');
        if (isset($_GET['ical'])) { try { header('Content-Type: text/calendar; charset=utf-8'); echo Ical::feed($_GET['ical']); } catch (Throwable $e) { header('Content-Type: text/plain; charset=utf-8'); echo 'Lien invalide'; } exit; }
        if (isset($_GET['resolve'])) { try { $json(['ok' => true] + Tenants::resolve((string)$_GET['resolve'])); } catch (SirajError $e) { $json(['ok' => false, 'error' => $e->getMessage()]); } }
        if (isset($_GET['ecoles']) || isset($_GET['entreprises'])) $json(['ok' => true, 'ecoles' => Tenants::vitrine()]);
        if (isset($_GET['prospect'])) {
            try { $d = json_decode((string)base64_decode(strtr((string)$_GET['prospect'], '-_', '+/')), true); $json(Prospects::soumettre(is_array($d) ? $d : [])); }
            catch (SirajError $e) { $json(['ok' => false, 'error' => $e->getMessage()]); }
        }
        if (isset($_GET['ping'])) $json(['ok' => true, 'version' => CFG()['VERSION']]);
    } catch (Throwable $e) { error_log($e->getMessage()); $json(['ok' => false, 'error' => 'Service indisponible'], 500); }
    $json(['ok' => false, 'error' => 'Requête invalide'], 400);
}
if ($m !== 'POST') $json(['ok' => false, 'error' => 'Méthode non autorisée'], 405);
$raw = file_get_contents('php://input');
if (strlen((string)$raw) > 20 * 1024 * 1024) $json(['ok' => false, 'error' => 'Requête trop volumineuse'], 413);
$in = json_decode((string)$raw, true);
if (!is_array($in) || !isset($in['name'])) $json(['ok' => false, 'error' => 'Requête invalide']);
if (random_int(1, 100) === 1) { try { Cache::purge(); } catch (Throwable $e) { /* sans importance */ } }
try { $res = Rpc::call($in['token'] ?? null, (string)$in['name'], $in['args'] ?? []); }
catch (Throwable $e) { error_log($e->getMessage()); $res = ['ok' => false, 'error' => 'Service indisponible (base de données ?)', 'code' => 'ERR']; }
$json($res);
