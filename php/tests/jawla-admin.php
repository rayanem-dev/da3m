<?php
// Test de l'API d'administration (lecture seule, signée) : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/jawla-admin.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE))) . "\n"; if (!$c) $ko++; }
// base propre
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = Rpc::call(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false])['data']['token'];
$mk = function (array $o) use ($tk) { $r = Rpc::call($tk, 'ecoleCreate', [$o]); if (empty($r['ok'])) throw new RuntimeException(json_encode($r)); return $r; };
$mk(['code' => 'ZED', 'nom' => 'École Zed', 'admin_email' => 'dir@zed.dz', 'admin_nom' => 'Directeur', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30', 'contact' => 'contact@zed.dz']);
$mk(['code' => 'OLD', 'nom' => 'École Old', 'admin_email' => 'dir@old.dz', 'admin_nom' => 'Directeur', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2026-09-01', 'contact' => 'Mme Old 0555']);
$mk(['code' => 'ESS', 'nom' => 'École Essai', 'admin_email' => 'dir@ess.dz', 'admin_nom' => 'Directeur', 'statut' => 'essai', 'plan' => 'mensuel']);
$mk(['code' => 'SUS', 'nom' => 'École Sus', 'admin_email' => 'dir@sus.dz', 'admin_nom' => 'Directeur', 'statut' => 'actif', 'plan' => 'unique', 'fin_licence' => '']);
Rpc::call($tk, 'ecoleUpdate', ['SUS', ['statut' => 'suspendu']]);
// connexion d'un directeur (date de dernière connexion)
$pw = Rpc::call($tk, 'ecoleCreate', [['code' => 'LOG', 'nom' => 'École Log', 'admin_email' => 'dir@log.dz', 'admin_nom' => 'Directeur', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2027-01-01', 'admin_password' => 'motdepasse1']]);
Rpc::call(null, 'login', ['dir@log.dz', 'motdepasse1', 'LOG', false]);
$avant = [];
foreach (['clients', 'users', 'params'] as $t) $avant[$t] = (int)$pdo->query('SELECT COUNT(*) FROM `siraj_' . $t . '`')->fetchColumn();
$empreinte = function () use ($pdo) { $h = ''; foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) { if ($t === 'siraj_cache') continue; $h .= $t . ':' . md5(json_encode($pdo->query('SELECT * FROM `' . $t . '`')->fetchAll())); } return md5($h); };
$base = $empreinte();

// serveurs intégrés : avec clé, sans clé
$cle = bin2hex(random_bytes(24)); $cfg = getenv('SIRAJ_CONFIG') ?: '/tmp/siraj_test_config.php';
$serv = function (int $port, ?string $k) use ($cfg) {
    $env = ['SIRAJ_CONFIG' => $cfg, 'SIRAJ_TODAY' => '2026-10-15', 'PATH' => getenv('PATH')] + ($k ? ['JAWLA_ADMIN_KEY' => $k] : []);
    $p = proc_open(['php', '-S', "127.0.0.1:$port", '-t', __DIR__ . '/../public', __DIR__ . '/router.php'], [['pipe', 'r'], ['file', '/tmp/jd-' . $port . '.log', 'w'], ['file', '/tmp/jd-' . $port . '.log', 'a']], $pipes, null, $env);
    for ($i = 0; $i < 40; $i++) { $s = @fsockopen('127.0.0.1', $port); if ($s) { fclose($s); break; } usleep(100000); } return $p;
};
$s1 = $serv(8097, $cle); $s2 = $serv(8096, null);
function appel(int $port, string $chemin, ?string $cle, array $o = []): array {
    $t = $o['time'] ?? time(); $nonce = $o['nonce'] ?? bin2hex(random_bytes(12)); $m = $o['method'] ?? 'GET'; $corps = $o['body'] ?? '';
    $sig = $o['sig'] ?? ($cle ? hash_hmac('sha256', $m . "\n" . $chemin . "\n" . $t . "\n" . $nonce . "\n" . hash('sha256', $corps), $cle) : 'x');
    $h = ["X-JD-Time: $t", "X-JD-Nonce: $nonce", "X-JD-Sig: $sig"]; if (!isset($o['http'])) $h[] = 'X-Forwarded-Proto: https';
    $c = curl_init("http://127.0.0.1:$port$chemin"); curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_POSTFIELDS => $corps, CURLOPT_TIMEOUT => 20]);
    $r = (string)curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); $hs = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE); curl_close($c);
    return ['code' => $code, 'headers' => strtolower(substr($r, 0, $hs)), 'body' => substr($r, $hs), 'nonce' => $nonce, 'time' => $t];
}
$C = '/jawla-admin/v1/clients'; $P = '/jawla-admin/v1/ping';
// 1. signature correcte
$r = appel(8097, $P, $cle); $j = json_decode($r['body'], true);
ok('ping 200', $r['code'] === 200 && ($j['api'] ?? 0) === 1 && ($j['app'] ?? '') === 'siraj' && ($j['version'] ?? '') === CFG()['VERSION'], $r);
ok('ping : no-store, pas de CORS', str_contains($r['headers'], 'cache-control: no-store') && !str_contains($r['headers'], 'access-control'), $r['headers']);
$r = appel(8097, $C, $cle); $j = json_decode($r['body'], true);
ok('clients 200', $r['code'] === 200 && is_array($j['clients'] ?? null), $r);
$par = []; foreach (($j['clients'] ?? []) as $c) $par[$c['id']] = $c;
ok('5 clients (démo exclue)', count($par) === 5 && isset($par['ZED'], $par['OLD'], $par['ESS'], $par['SUS'], $par['LOG']), array_keys($par));
ok('statut actif / annuel / fin', ($par['ZED']['licence'] ?? []) === ['type' => 'annuel', 'debut' => null, 'fin' => '2027-06-30', 'statut' => 'actif'], $par['ZED'] ?? null);
ok('statut expiré réel', ($par['OLD']['licence']['statut'] ?? '') === 'expire' && ($par['OLD']['licence']['type'] ?? '') === 'mensuel', $par['OLD'] ?? null);
ok('statut essai', ($par['ESS']['licence']['statut'] ?? '') === 'essai' && ($par['ESS']['licence']['type'] ?? '') === 'essai', $par['ESS'] ?? null);
ok('statut suspendu', ($par['SUS']['licence']['statut'] ?? '') === 'suspendu' && ($par['SUS']['licence']['type'] ?? '') === 'autre', $par['SUS'] ?? null);
ok('contact : e-mail seulement', ($par['ZED']['contact_email'] ?? '') === 'contact@zed.dz' && array_key_exists('contact_email', $par['OLD'] ?? []) && $par['OLD']['contact_email'] === null, [$par['ZED']['contact_email'] ?? '', $par['OLD']['contact_email'] ?? '']);
ok('utilisateurs comptés', ($par['ZED']['utilisateurs'] ?? 0) === 1, $par['ZED'] ?? null);
ok('dernière connexion renseignée / null', preg_match('/^\d{4}-\d{2}-\d{2}T/', (string)($par['LOG']['derniere_connexion'] ?? '')) === 1 && array_key_exists('derniere_connexion', $par['ZED'] ?? []) && $par['ZED']['derniere_connexion'] === null, [$par['LOG']['derniere_connexion'] ?? '', $par['ZED']['derniere_connexion'] ?? '']);
ok('champs inexistants = null', array_key_exists('limite_utilisateurs', $par['ZED']) && $par['ZED']['limite_utilisateurs'] === null && array_key_exists('modules', $par['ZED']) && $par['ZED']['modules'] === null);
// 3. aucun champ hors contrat
$top = array_keys($j); sort($top); ok('racine : champs du contrat', $top === ['api', 'app', 'clients', 'generated', 'version'], $top);
$cl = array_keys($par['ZED']); sort($cl); ok('client : champs du contrat', $cl === ['contact_email', 'cree', 'derniere_connexion', 'id', 'licence', 'limite_utilisateurs', 'modules', 'nom', 'utilisateurs'], $cl);
$li = array_keys($par['ZED']['licence']); sort($li); ok('licence : champs du contrat', $li === ['debut', 'fin', 'statut', 'type'], $li);
ok('aucun secret dans la réponse', !preg_match('/password|hash|salt|token|secret|dir@|karim|@zed\.dz.*dir@/i', preg_replace('/contact@zed\.dz/', '', $r['body'])), $r['body']);
// 2. refus : tous 401 identiques, sans détail
$refus = ['signature fausse' => appel(8097, $C, $cle, ['sig' => str_repeat('a', 64)]), 'heure périmée' => appel(8097, $C, $cle, ['time' => time() - 130]), 'heure future' => appel(8097, $C, $cle, ['time' => time() + 130]),
    'mauvaise clé' => appel(8097, $C, bin2hex(random_bytes(24))), 'chemin différent' => appel(8097, $C, $cle, ['sig' => hash_hmac('sha256', "GET\n$P\n" . time() . "\nabcdefabcdefabcd\n" . hash('sha256', ''), $cle), 'nonce' => 'abcdefabcdefabcd']),
    'nonce invalide' => appel(8097, $C, $cle, ['nonce' => 'ZZ']), 'corps altéré' => appel(8097, $C, $cle, ['body' => 'x', 'sig' => hash_hmac('sha256', "GET\n$C\n" . time() . "\nabcdefabcdefabcd\n" . hash('sha256', ''), $cle), 'nonce' => 'abcdefabcdefabcd'])];
foreach ($refus as $l => $x) ok("401 : $l", $x['code'] === 401 && trim($x['body']) === '{"ok":false}', $x);
// rejeu du nonce
$a = appel(8097, $C, $cle); $b = appel(8097, $C, $cle, ['nonce' => $a['nonce'], 'time' => $a['time']]);
ok('nonce rejoué refusé', $a['code'] === 200 && $b['code'] === 401, [$a['code'], $b['code']]);
// HTTP en clair : refusé, jamais redirigé
$x = appel(8097, $C, $cle, ['http' => 1]); ok('HTTP en clair : 403 sans redirection', $x['code'] === 403 && !str_contains($x['headers'], 'location:'), $x);
// méthode
$x = appel(8097, $C, $cle, ['method' => 'POST', 'body' => '{}']); ok('POST signé sur /clients : 404 (lecture seule)', $x['code'] === 404, $x['code']);
$x = appel(8097, $C, $cle, ['method' => 'PUT', 'body' => '{}']); ok('PUT signé : 405', $x['code'] === 405, $x['code']);
// clé absente
$x = appel(8096, $C, $cle); ok('clé absente : 503 sans détail', $x['code'] === 503 && trim($x['body']) === '{"ok":false}', $x);
// aucune écriture (hors cache)
ok('aucune écriture dans la base', $empreinte() === $base);
// limite 30 / minute
$codes = []; for ($i = 0; $i < 32; $i++) $codes[] = appel(8097, $P, $cle)['code'];
ok('limite : 429 au-delà de 30 appels par minute', in_array(429, $codes, true) && $codes[0] === 200, $codes);
// journal
$log = (string)@file_get_contents('/tmp/siraj_data/jawla-admin.log');
ok('journal : date et résultat, jamais la clé', $log !== '' && !str_contains($log, $cle) && preg_match('/^\d{4}-\d{2}-\d{2}T[\d:]+Z\t/m', $log) === 1, substr($log, 0, 200));
foreach ([$s1, $s2] as $p) { proc_terminate($p); proc_close($p); }
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
