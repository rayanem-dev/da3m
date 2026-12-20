<?php
// Routes de sauvegarde de la console JawlaDev (contrat v3) : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/sauvegardes-console.php
// Brique lib/sauvegardes : liste, sauvegarde idempotente (un fichier par espace), lien à usage unique, restauration d'UN espace, refus croisés (autre école, éditeur, schéma, fichier altéré), rotation.
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
$rep = sys_get_temp_dir() . '/siraj_sc_' . bin2hex(random_bytes(4)); mkdir($rep . '/fichiers/ZED', 0775, true);
$base = (array)require (getenv('SIRAJ_CONFIG') ?: '/tmp/siraj_test_config.php'); $base['data_dir'] = $rep; $base['mail_capture'] = true;
$cfgF = sys_get_temp_dir() . '/siraj_cfg_sc_' . bin2hex(random_bytes(4)) . '.php'; file_put_contents($cfgF, '<?php return ' . var_export($base, true) . ';'); putenv('SIRAJ_CONFIG=' . $cfgF);
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE))) . "\n"; if (!$c) $ko++; }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = Rpc::call(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false])['data']['token'];
foreach ([['ZED', 'École Zed', 'dir@zed.dz', 'secret2'], ['ESS', 'École Essai', 'dir@ess.dz', 'secret3']] as [$c, $nom, $em, $pw]) { $r = Rpc::call($tk, 'ecoleCreate', [['code' => $c, 'nom' => $nom, 'admin_email' => $em, 'admin_password' => $pw, 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]); if (empty($r['ok'])) throw new RuntimeException(json_encode($r)); }
$dz = Rpc::call(null, 'login', ['dir@zed.dz', 'secret2', 'ZED', false])['data']['token']; Rpc::call($dz, 'cguAccept', []);
$de = Rpc::call(null, 'login', ['dir@ess.dz', 'secret3', 'ESS', false])['data']['token']; Rpc::call($de, 'cguAccept', []);
$el = function ($tok, $prenom) { $r = Rpc::call($tok, 'eleveSave', [['prenom' => $prenom, 'nom' => 'Test', 'parent_nom' => 'Parent', 'parent_email' => strtolower($prenom) . '@x.dz', 'niveau' => '3AM']]); if (empty($r['ok'])) throw new RuntimeException(json_encode($r)); };
$nbEleves = fn(string $e) => (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_' . $e . '_eleves`')->fetchColumn();
$el($dz, 'Alice'); $el($de, 'Esther'); file_put_contents($rep . '/fichiers/ZED/cours', 'zed');
$cle = bin2hex(random_bytes(24)); $cfg = $cfgF;
$env = ['SIRAJ_CONFIG' => $cfg, 'SIRAJ_TODAY' => '2026-10-15', 'PATH' => getenv('PATH'), 'JAWLA_ADMIN_KEY' => $cle];
$srv = proc_open(['php', '-S', '127.0.0.1:8096', '-t', __DIR__ . '/../public', __DIR__ . '/router.php'], [['pipe', 'r'], ['file', '/tmp/jd-8096.log', 'w'], ['file', '/tmp/jd-8096.log', 'a']], $pipes, null, $env);
for ($i = 0; $i < 40; $i++) { $s = @fsockopen('127.0.0.1', 8096); if ($s) { fclose($s); break; } usleep(100000); }
function appel(string $methode, string $chemin, string $cle, $corps = '', ?string $idem = 'auto', array $o = []): array {
    $body = is_string($corps) ? $corps : json_encode($corps, JSON_UNESCAPED_UNICODE); $t = time(); $nonce = bin2hex(random_bytes(12));
    $sig = hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $nonce . "\n" . hash('sha256', $body), $cle);
    $h = ["X-JD-Time: $t", "X-JD-Nonce: $nonce", "X-JD-Sig: " . ($o['sig'] ?? $sig), 'X-Forwarded-Proto: https', 'Content-Type: application/json'];
    if ($methode === 'POST') { if ($idem === 'auto') $idem = bin2hex(random_bytes(12)); if ($idem !== null) $h[] = "X-JD-Idem: $idem"; }
    Store::pdo()->exec("DELETE FROM siraj_cache WHERE k LIKE 'JDR\\_%'");
    $c = curl_init("http://127.0.0.1:8096$chemin"); curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $body, CURLOPT_TIMEOUT => 60]);
    $r = (string)curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
    return ['code' => $code, 'body' => $r, 'j' => json_decode($r, true), 'idem' => $idem];
}
function brut(string $chemin): array {
    Store::pdo()->exec("DELETE FROM siraj_cache WHERE k LIKE 'JDR\\_%'"); $c = curl_init("http://127.0.0.1:8096$chemin"); $hd = [];
    curl_setopt_array($c, [CURLOPT_HTTPHEADER => ['X-Forwarded-Proto: https'], CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$hd) { $p = explode(':', $l, 2); if (count($p) === 2) $hd[strtolower(trim($p[0]))] = trim($p[1]); return strlen($l); }]);
    $r = (string)curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return ['code' => $code, 'body' => $r, 'h' => $hd];
}$S = '/jawla-admin/v1/sauvegarde'; $L = '/jawla-admin/v1/sauvegardes'; $RS = '/jawla-admin/v1/restauration';
$dir = $rep . '/sauvegardes';
$hashEcole = fn(string $e) => md5(json_encode([$pdo->query('SELECT * FROM `siraj_c_' . $e . '_eleves` ORDER BY 1')->fetchAll(), file_exists($GLOBALS['rep'] . '/fichiers/' . strtoupper($e) . '/cours') ? file_get_contents($GLOBALS['rep'] . '/fichiers/' . strtoupper($e) . '/cours') : '']));
$annuaire = fn() => md5(json_encode($pdo->query('SELECT * FROM `siraj_clients` ORDER BY 1')->fetchAll()));
$entree = function (string $id) use ($L, $cle) { foreach (appel('GET', $L, $cle, '', null)['j']['sauvegardes'] ?? [] as $x) if ($x['id'] === $id) return $x; return []; };

// ---- authentification et liste vide
$r = appel('GET', $L, $cle, '', null, ['sig' => str_repeat('0', 64)]); ok('liste : signature fausse = 401', $r['code'] === 401, $r);
$r = appel('GET', $L, $cle, '', null);
ok('liste : 200, vide au départ, derniere_ok null, prochaine = minuit d\'Alger', $r['code'] === 200 && ($r['j']['sauvegardes'] ?? null) === [] && array_key_exists('derniere_ok', $r['j']) && $r['j']['derniere_ok'] === null && preg_match('/T00:00:00\+01:00$/', (string)($r['j']['prochaine'] ?? '')) === 1, $r);

// ---- « tous » : un fichier par espace (éditeur + chaque école), idempotent
$id1 = bin2hex(random_bytes(12)); $r = appel('POST', $S, $cle, ['espace' => 'tous'], $id1); $tous = $r['j']['sauvegardes'] ?? []; $esp1 = array_column($tous, 'espace'); sort($esp1);
ok('sauvegarde « tous » : un fichier auto par espace (ADMIN, ESS, ZED), jamais DEMO', $r['code'] === 200 && $esp1 === ['ADMIN', 'ESS', 'ZED'] && ($r['j']['echecs'] ?? null) === [] && !array_filter($tous, fn($x) => $x['type'] !== 'auto' || $x['statut'] !== 'ok' || $x['version_app'] !== (string)CFG()['VERSION'] || preg_match('/^[a-f0-9]{64}$/', (string)$x['sha256']) !== 1), $r);
$por = []; foreach ($tous as $x) $por[$x['espace']] = $x['portee'];
ok('portées : ADMIN = editeur, les écoles = espace', ($por['ADMIN'] ?? '') === 'editeur' && ($por['ZED'] ?? '') === 'espace' && ($por['ESS'] ?? '') === 'espace', $por);
$idsT = array_column($tous, 'id', 'espace'); $nb = count(glob($dir . '/*/*.sbk'));
$r2 = appel('POST', $S, $cle, ['espace' => 'tous'], $id1); ok('sauvegarde : rejeu du même X-JD-Idem = même réponse, aucun fichier de plus', $r2['body'] === $r['body'] && count(glob($dir . '/*/*.sbk')) === $nb, $r2);
$r3 = appel('POST', $S, $cle, ['espace' => 'tous'], null); ok('sauvegarde : sans X-JD-Idem = 400', $r3['code'] === 400, $r3);
$fz = $dir . '/ZED/' . $idsT['ZED'] . '.sbk'; $raw = (string)file_get_contents($fz);
ok('fichier stocké : chiffré SBK1 hors du web, aucune donnée en clair, métadonnées sans donnée métier', substr($raw, 0, 4) === 'SBK1' && !str_contains($raw, 'Alice') && !str_contains((string)file_get_contents($dir . '/ZED/' . $idsT['ZED'] . '.json'), 'Alice') && is_file($dir . '/.htaccess'));
// ---- un seul espace
$r = appel('POST', $S, $cle, ['espace' => 'zed', 'type' => 'manuelle']); $sz = $r['j']['sauvegardes'][0] ?? [];
ok('sauvegarde d\'un espace : manuelle, portée espace, espace ZED', $r['code'] === 200 && ($sz['type'] ?? '') === 'manuelle' && ($sz['portee'] ?? '') === 'espace' && ($sz['espace'] ?? '') === 'ZED' && preg_match('/^S\d{14}[a-f0-9]{8}$/', (string)($sz['id'] ?? '')) === 1, $r);
$r = appel('POST', $S, $cle, ['espace' => 'ESS', 'type' => 'manuelle']); $se = $r['j']['sauvegardes'][0] ?? []; ok('sauvegarde de ESS', $r['code'] === 200 && ($se['espace'] ?? '') === 'ESS', $r);
$r = appel('POST', $S, $cle, ['espace' => 'NOPE']); ok('sauvegarde : espace inconnu = 404', $r['code'] === 404 && ($r['j']['err'] ?? '') === 'espace', $r);
$r = appel('POST', $S, $cle, ['espace' => 'DEMO']); ok('sauvegarde : l\'espace de démonstration = 404', $r['code'] === 404, $r);
$r = appel('POST', $S, $cle, ['espace' => '']); ok('sauvegarde : espace vide = 400', $r['code'] === 400, $r);
$r = appel('POST', $S, $cle, ['espace' => 'ZED', 'type' => 'quotidien']); ok('sauvegarde : type inconnu = 400', $r['code'] === 400, $r);
$r = appel('GET', $L, $cle, '', null); $ids = array_column($r['j']['sauvegardes'] ?? [], 'id'); $dts = array_column($tous, 'date'); sort($dts);
ok('liste : tous les fichiers, derniere_ok = la plus ancienne dernière nuit, aucun chemin ni contenu', $r['code'] === 200 && count($ids) === 5 && ($r['j']['derniere_ok'] ?? '') === $dts[0] && !str_contains($r['body'], $rep) && !str_contains($r['body'], 'Alice'), $r['j'] ?? $r);

// ---- téléchargement : lien à usage unique, jamais public
$nuit = $idsT['ZED']; $r = appel('GET', $L . '/' . $nuit . '/fichier', $cle, '', null); $url = (string)($r['j']['url'] ?? ''); $eN = $entree($nuit);
ok('lien : 200, /telechargement/<jeton 32 hex>, expire_le dans quelques minutes, taille et SHA-256 du fichier', $r['code'] === 200 && preg_match('~^https?://.*/jawla-admin/v1/telechargement/[a-f0-9]{32}$~', $url) === 1 && strtotime($r['j']['expire_le']) - time() <= 300 && strtotime($r['j']['expire_le']) - time() > 200 && ($r['j']['sha256'] ?? '') === hash('sha256', $raw) && (int)$r['j']['taille'] === strlen($raw), $r);
$chemin = (string)parse_url($url, PHP_URL_PATH); $d = brut($chemin);
ok('lien : le fichier chiffré est servi, empreinte annoncée = empreinte reçue', $d['code'] === 200 && $d['body'] === $raw && ($d['h']['x-content-sha256'] ?? '') === hash('sha256', $d['body']), $d['h']);
$d2 = brut($chemin); ok('lien : usage unique (second appel refusé)', $d2['code'] === 404, $d2['code']);
$r = appel('GET', $L . '/' . $nuit . '/fichier', $cle, '', null); $chemin = (string)parse_url((string)$r['j']['url'], PHP_URL_PATH);
foreach (glob($dir . '/_liens/*') as $lf) { $j = json_decode((string)file_get_contents($lf), true); $j['exp'] = time() - 1; file_put_contents($lf, json_encode($j)); }
ok('lien : expiré = refusé', brut($chemin)['code'] === 404);
ok('lien : jeton inventé = 404, sans signature la liste est refusée', brut('/jawla-admin/v1/telechargement/' . str_repeat('a', 32))['code'] === 404 && brut($L)['code'] === 401);
$r = appel('GET', $L . '/S19990101000000aaaaaaaa/fichier', $cle, '', null); ok('lien : fichier inconnu = 404', $r['code'] === 404, $r);
$r = appel('GET', $L . '/..%2F..%2Fetc%2Fpasswd/fichier', $cle, '', null); ok('lien : nom piégé refusé (aucun lien délivré)', ($r['j']['ok'] ?? false) !== true && !str_contains($r['body'], 'telechargement/'), $r['code']);

// ---- restauration normale : un espace, nom retapé, sauvegarde « avant » faite
$el($dz, 'Bob'); file_put_contents($rep . '/fichiers/ZED/cours', 'abîmé'); $esAvant = $hashEcole('ess'); $annAvant = $annuaire();
ok('ZED abîmée (2 élèves, fichier changé)', $nbEleves('zed') === 2);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ZED', 'confirme' => 'mauvais nom']); ok('restauration : nom non retapé = 400 confirmation, rien ne change', $r['code'] === 400 && ($r['j']['err'] ?? '') === 'confirmation' && $nbEleves('zed') === 2, $r);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'tous', 'confirme' => 'tous']); ok('restauration : jamais « tous » en un clic = 400', $r['code'] === 400, $r);
$r = appel('POST', $RS, $cle, ['id' => 'S19990101000000aaaaaaaa', 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('restauration : fichier inconnu = 404 introuvable', $r['code'] === 404 && ($r['j']['err'] ?? '') === 'introuvable', $r);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'NOPE', 'confirme' => 'x']); ok('restauration : espace inconnu refusé (400, comme la brique)', in_array($r['code'], [400, 404, 409], true), $r);
$idR = bin2hex(random_bytes(12)); $r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ZED', 'confirme' => ' école zed '], $idR); $rs = $r['j']['restauration'] ?? [];
ok('restauration : 200, ZED revient à 1 élève et au fichier d\'origine', $r['code'] === 200 && ($rs['espace'] ?? '') === 'ZED' && $nbEleves('zed') === 1 && file_get_contents($rep . '/fichiers/ZED/cours') === 'zed', $r);
$avId = (string)($rs['avant'] ?? ''); $nbJson = count(glob($dir . '/ZED/*.json'));
ok('restauration : sauvegarde « avant_restauration » faite (même espace), l\'autre école et l\'annuaire intacts', preg_match('/^S\d{14}[a-f0-9]{8}$/', $avId) === 1 && is_file($dir . '/ZED/' . $avId . '.sbk') && $hashEcole('ess') === $esAvant && $annuaire() === $annAvant);
$r2 = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ZED', 'confirme' => ' école zed '], $idR); ok('restauration : rejeu du même idem = même réponse, pas de seconde restauration', $r2['body'] === $r['body'] && count(glob($dir . '/ZED/*.json')) === $nbJson);
$av = $entree($avId); ok('liste : la copie « avant » est de type avant_restauration, portée espace', ($av['type'] ?? '') === 'avant_restauration' && ($av['portee'] ?? '') === 'espace' && array_key_exists('garde', $av), $av);

// ---- restaurations croisées : toutes refusées
$el($dz, 'Carl'); $zedAvant = $hashEcole('zed'); $essAvant = $hashEcole('ess'); $annAvant = $annuaire();
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ESS', 'confirme' => 'École Essai']); ok('croisé : fichier de ZED vers ESS = 409 espace, rien ne bouge', $r['code'] === 409 && ($r['j']['err'] ?? '') === 'espace' && $hashEcole('ess') === $essAvant && $hashEcole('zed') === $zedAvant, $r);
$r = appel('POST', $RS, $cle, ['id' => $se['id'], 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('croisé : fichier de ESS vers ZED = 409 espace', $r['code'] === 409 && ($r['j']['err'] ?? '') === 'espace' && $hashEcole('zed') === $zedAvant, $r);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ADMIN', 'confirme' => 'éditeur']); ok('croisé : fichier d\'une entreprise vers l\'éditeur = 409 espace (annuaire, licences intacts)', $r['code'] === 409 && $annuaire() === $annAvant, $r);
$r = appel('POST', $RS, $cle, ['id' => $idsT['ADMIN'], 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('croisé : fichier de l\'éditeur vers une entreprise = 409 espace', $r['code'] === 409 && $hashEcole('zed') === $zedAvant, $r);
// fichier d'une autre application, schéma plus récent, fichier altéré (fabriqués avec les méthodes privées du cœur)
$ch = new ReflectionMethod('Sauvegardes', 'chiffrer'); $dch = new ReflectionMethod('Sauvegardes', 'dechiffrer'); $ch->setAccessible(true); $dch->setAccessible(true);
$clone = function (string $idSrc, callable $f) use ($dir, $ch, $dch): string {
    $p = $dir . '/ZED/' . $idSrc . '.sbk'; $x = json_decode($dch->invoke(null, (string)file_get_contents($p)), true); $x = $f($x);
    static $k = 0; $id = 'S2026010100000' . ($k++) . 'abcdef01'; $id = substr($id, 0, 15) . substr(md5((string)$k), 0, 8); $id = 'S' . gmdate('YmdHis', 1767225600 + $k) . substr(md5((string)$k), 0, 8);
    $blob = $ch->invoke(null, json_encode($x)); file_put_contents($dir . '/ZED/' . $id . '.sbk', $blob);
    $m = json_decode((string)file_get_contents($dir . '/ZED/' . $idSrc . '.json'), true); $m['id'] = $id; $m['sha256_fichier'] = hash('sha256', $blob); $m['taille'] = strlen($blob); $m['type'] = 'manuelle'; file_put_contents($dir . '/ZED/' . $id . '.json', json_encode($m)); return $id; };
$autreApp = $clone($sz['id'], function ($x) { $x['manifest']['application'] = 'sijil'; return $x; });
$futur = $clone($sz['id'], function ($x) { $x['manifest']['version_schema'] = 99; return $x; });
$r = appel('POST', $RS, $cle, ['id' => $autreApp, 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('croisé : fichier d\'une autre application = 409 espace', $r['code'] === 409 && $hashEcole('zed') === $zedAvant, $r);
$r = appel('POST', $RS, $cle, ['id' => $futur, 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('schéma plus récent que l\'application = 422 schema', $r['code'] === 422 && ($r['j']['err'] ?? '') === 'schema' && $hashEcole('zed') === $zedAvant, $r);
$alt = (string)file_get_contents($dir . '/ZED/' . $sz['id'] . '.sbk'); $alt[200] = $alt[200] === 'a' ? 'b' : 'a'; $fa = $clone($sz['id'], fn($x) => $x); file_put_contents($dir . '/ZED/' . $fa . '.sbk', $alt);
$r = appel('POST', $RS, $cle, ['id' => $fa, 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('fichier altéré : restauration refusée (409 alteree), rien ne change', $r['code'] === 409 && ($r['j']['err'] ?? '') === 'alteree' && $hashEcole('zed') === $zedAvant, $r);
$r = appel('GET', $L . '/' . $fa . '/fichier', $cle, '', null); $d3 = $r['code'] === 200 ? brut((string)parse_url((string)$r['j']['url'], PHP_URL_PATH)) : ['code' => 0]; ok('fichier altéré : jamais servi', $d3['code'] !== 200, $r['code']);
// ---- rotation par espace : 7 quotidiennes, jamais le fichier d'un autre espace
foreach (['ZED' => $idsT['ZED'], 'ESS' => $idsT['ESS']] as $cc => $src) for ($k = 1; $k <= 12; $k++) { $ts = time() - 86400 * $k; $id = 'S' . gmdate('YmdHis', $ts) . substr(md5($cc . $k), 0, 8);
    copy($dir . "/$cc/$src.sbk", $dir . "/$cc/$id.sbk"); $m = json_decode((string)file_get_contents($dir . "/$cc/$src.json"), true); $m['id'] = $id; $m['date'] = gmdate('Y-m-d\TH:i:s\Z', $ts); file_put_contents($dir . "/$cc/$id.json", json_encode($m)); }
$r = appel('POST', $S, $cle, ['espace' => 'tous', 'type' => 'auto']); $liste = appel('GET', $L, $cle, '', null)['j']['sauvegardes'];
$q = []; foreach ($liste as $x) if ($x['garde'] === 'quotidienne') $q[$x['espace']] = ($q[$x['espace']] ?? 0) + 1;
ok('rotation par espace : exactement 7 quotidiennes pour ZED et ESS', ($q['ZED'] ?? 0) === 7 && ($q['ESS'] ?? 0) === 7 && ($q['ADMIN'] ?? 0) <= 7, $q);
ok('rotation : les manuelles et « avant restauration » ne sont pas touchées', $entree($sz['id']) !== [] && $entree($avId) !== []);
$log = (string)@file_get_contents($rep . '/jawla-admin.log'); $jl = (string)@file_get_contents($dir . '/journal.log');
ok('journaux : actions tracées, jamais la clé ni le jeton', preg_match('/ok 200 idem=' . $idR . ' action=restauration espace=ZED fichier=' . preg_quote($sz['id'], '/') . '/', $log) === 1 && !str_contains($log, $cle) && !preg_match('/telechargement\/[a-f0-9]{32}/', $log) && str_contains($jl, '"action":"restauration"') && !str_contains($jl, $cle));
proc_terminate($srv); proc_close($srv); @unlink($cfgF);
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
