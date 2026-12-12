<?php
// Routes de sauvegarde de la console JawlaDev (contrat v3) : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/sauvegardes-console.php
// Liste, sauvegarde idempotente, lien à usage unique, restauration d'UN espace, refus croisés (autre école, éditeur, schéma, application, fichier altéré).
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
}
$S = '/jawla-admin/v1/sauvegarde'; $L = '/jawla-admin/v1/sauvegardes'; $RS = '/jawla-admin/v1/restauration';
$dir = $rep . '/sauvegardes';
$hashEcole = fn(string $e) => md5(json_encode([$pdo->query('SELECT * FROM `siraj_c_' . $e . '_eleves` ORDER BY 1')->fetchAll(), file_exists($GLOBALS['rep'] . '/fichiers/' . strtoupper($e) . '/cours') ? file_get_contents($GLOBALS['rep'] . '/fichiers/' . strtoupper($e) . '/cours') : '']));
$annuaire = fn() => md5(json_encode($pdo->query('SELECT * FROM `siraj_clients` ORDER BY 1')->fetchAll()));

// ---- authentification et liste vide
$r = appel('GET', $L, $cle, '', null, ['sig' => str_repeat('0', 64)]); ok('liste : signature fausse = 401', $r['code'] === 401, $r);
$r = appel('GET', $L, $cle, '', null);
ok('liste : 200, vide au départ, avec rotation et chiffrement annoncés', $r['code'] === 200 && ($r['j']['sauvegardes'] ?? null) === [] && array_key_exists('derniere_ok', $r['j']) && $r['j']['derniere_ok'] === null && ($r['j']['rotation']['quotidiennes'] ?? 0) === 7 && ($r['j']['rotation']['mensuelles_jours'] ?? 0) === 366 && ($r['j']['rotation']['avant_restauration_jours'] ?? 0) === 30, $r);

// ---- sauvegarde de la nuit (espace « tous », portée application) : idempotente
$id1 = bin2hex(random_bytes(12)); $r = appel('POST', $S, $cle, ['espace' => 'tous'], $id1); $tousL = $r['j']['sauvegardes'] ?? []; $s1 = $tousL[0] ?? []; $esp1 = array_column($tousL, 'espace');
ok('sauvegarde « tous » : un fichier PAR école (auto, portée espace, SHA-256, version, statut ok), jamais la démonstration', $r['code'] === 200 && count($tousL) >= 2 && !in_array('DEMO', $esp1, true) && !array_filter($tousL, fn($x) => $x['type'] !== 'auto' || $x['portee'] !== 'espace' || preg_match('/^[a-f0-9]{64}$/', (string)$x['sha256']) !== 1 || $x['statut'] !== 'ok' || $x['version_app'] !== (string)CFG()['VERSION']) && ($r['j']['echecs'] ?? null) === [], $r);
$nuit = (string)($s1['id'] ?? ''); $nb = count(glob($dir . '/siraj-*.zip'));
$r2 = appel('POST', $S, $cle, ['espace' => 'tous'], $id1); ok('sauvegarde : rejeu du même X-JD-Idem = même réponse, aucun fichier de plus', $r2['body'] === $r['body'] && count(glob($dir . '/siraj-*.zip')) === $nb, $r2);
$r3 = appel('POST', $S, $cle, ['espace' => 'tous'], null); ok('sauvegarde : sans X-JD-Idem = 400', $r3['code'] === 400, $r3);
ok('fichier stocké chiffré (hors dossier web), aucune donnée en clair', substr((string)file_get_contents($dir . '/' . $nuit), 0, 4) === 'SJB1' && !str_contains((string)file_get_contents($dir . '/' . $nuit), 'Alice') && str_contains(realpath($dir), 'siraj_sc_'));
// ---- sauvegarde d'un seul espace
$r = appel('POST', $S, $cle, ['espace' => 'ZED', 'type' => 'manuelle']); $sz = $r['j']['sauvegarde'] ?? [];
ok('sauvegarde d\'un espace : manuelle, portée espace, espace ZED', $r['code'] === 200 && ($sz['type'] ?? '') === 'manuelle' && ($sz['portee'] ?? '') === 'espace' && ($sz['espace'] ?? '') === 'ZED' && preg_match('/^siraj-zed-/', (string)($sz['id'] ?? '')) === 1, $r);
$r = appel('POST', $S, $cle, ['espace' => 'ESS', 'type' => 'manuelle']); $se = $r['j']['sauvegarde'] ?? []; ok('sauvegarde de ESS', $r['code'] === 200 && ($se['espace'] ?? '') === 'ESS', $r);
$r = appel('POST', $S, $cle, ['espace' => 'NOPE']); ok('sauvegarde : espace inconnu = 404', $r['code'] === 404 && ($r['j']['err'] ?? '') === 'espace', $r);
$r = appel('POST', $S, $cle, ['espace' => 'DEMO']); ok('sauvegarde : l\'espace de démonstration = 404', $r['code'] === 404, $r);
$r = appel('POST', $S, $cle, ['espace' => '']); ok('sauvegarde : espace vide = 400', $r['code'] === 400, $r);
$r = appel('POST', $S, $cle, ['espace' => 'ZED', 'type' => 'quotidien']); ok('sauvegarde : type inconnu = 400', $r['code'] === 400, $r);
$r = appel('GET', $L, $cle, '', null); $ids = array_column($r['j']['sauvegardes'] ?? [], 'id');
$dts = array_column($tousL, 'date'); sort($dts);
ok('liste : tous les fichiers, derniere_ok = la plus ancienne dernière nuit des écoles, prochaine = minuit d\'Alger, aucun chemin ni contenu', $r['code'] === 200 && count($ids) === count($tousL) + 2 && ($r['j']['derniere_ok'] ?? '') === $dts[0] && preg_match('/T00:00:00\+01:00$/', (string)($r['j']['prochaine'] ?? '')) === 1 && strtotime($r['j']['prochaine']) > time() && strtotime($r['j']['prochaine']) - time() <= 86400 && !str_contains($r['body'], $rep), $r['j'] ?? $r);

// ---- téléchargement : lien à usage unique, jamais public
$r = appel('GET', $L . '/' . $nuit . '/fichier', $cle, '', null); $url = (string)($r['j']['url'] ?? '');
ok('lien : 200, adresse /telechargement/<jeton>, expire_le dans quelques minutes, SHA-256', $r['code'] === 200 && preg_match('~^https://.*/jawla-admin/v1/telechargement/[a-f0-9]{32}$~', $url) === 1 && strtotime($r['j']['expire_le']) - time() <= 300 && strtotime($r['j']['expire_le']) - time() > 200 && ($r['j']['sha256'] ?? '') === ($s1['sha256'] ?? '?'), $r);
$chemin = (string)parse_url($url, PHP_URL_PATH); $d = brut($chemin);
ok('lien : le fichier est un zip lisible, l\'empreinte annoncée correspond', $d['code'] === 200 && substr($d['body'], 0, 2) === 'PK' && ($d['h']['x-jd-sha256'] ?? '') === hash('sha256', $d['body']) && ($d['h']['x-jd-sha256'] ?? '') === ($r['j']['sha256'] ?? '?') && ($d['h']['content-type'] ?? '') === 'application/zip', $d['h']);
$d2 = brut($chemin); ok('lien : usage unique (second appel refusé)', $d2['code'] === 404, $d2['code']);
$r = appel('GET', $L . '/' . $nuit . '/fichier', $cle, '', null); $chemin = (string)parse_url((string)$r['j']['url'], PHP_URL_PATH);
$pdo->exec("UPDATE siraj_cache SET expire = " . (time() - 1) . " WHERE k LIKE 'JDL\\_%'"); ok('lien : expiré = refusé', brut($chemin)['code'] === 404);
ok('lien : jeton inventé = 404, sans signature la liste est refusée', brut('/jawla-admin/v1/telechargement/' . str_repeat('a', 32))['code'] === 404 && brut($L)['code'] === 401);
$r = appel('GET', $L . '/siraj-19990101-000000-auto.zip/fichier', $cle, '', null); ok('lien : fichier inconnu = 404', $r['code'] === 404, $r);
$r = appel('GET', $L . '/..%2F..%2Fetc%2Fpasswd/fichier', $cle, '', null); ok('lien : nom piégé refusé (aucun lien délivré)', ($r['j']['ok'] ?? false) !== true && !str_contains($r['body'], 'fichier/'), $r['code']);

// ---- restauration normale : un espace, nom retapé, sauvegarde « avant » faite
$el($dz, 'Bob'); file_put_contents($rep . '/fichiers/ZED/cours', 'abîmé'); $esAvant = $hashEcole('ess'); $annAvant = $annuaire();
ok('ZED abîmée (2 élèves, fichier changé)', $nbEleves('zed') === 2);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ZED', 'confirme' => 'mauvais nom']); ok('restauration : nom non retapé = 400, rien ne change', $r['code'] === 400 && ($r['j']['err'] ?? '') === 'confirmation' && $nbEleves('zed') === 2, $r);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'tous', 'confirme' => 'tous']); ok('restauration : jamais « tous » en un clic = 400', $r['code'] === 400, $r);
$r = appel('POST', $RS, $cle, ['id' => 'siraj-19990101-000000-auto.zip', 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('restauration : fichier inconnu = 404', $r['code'] === 404 && ($r['j']['err'] ?? '') === 'introuvable', $r);
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'NOPE', 'confirme' => 'x']); ok('restauration : espace inconnu = 404', $r['code'] === 404, $r);
$idR = bin2hex(random_bytes(12)); $r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ZED', 'confirme' => ' école zed '], $idR); $rs = $r['j']['restauration'] ?? [];
ok('restauration : 200, ZED revient à 1 élève et au fichier d\'origine', $r['code'] === 200 && ($rs['espace'] ?? '') === 'ZED' && $nbEleves('zed') === 1 && file_get_contents($rep . '/fichiers/ZED/cours') === 'zed', $r);
ok('restauration : sauvegarde « avant restauration » faite (même espace), l\'autre école et l\'annuaire intacts', preg_match('/^siraj-zed-.*-avant-restauration\.zip$/', (string)($rs['avant'] ?? '')) === 1 && is_file($dir . '/' . $rs['avant']) && $hashEcole('ess') === $esAvant && $annuaire() === $annAvant);
$r2 = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ZED', 'confirme' => ' école zed '], $idR); ok('restauration : rejeu du même idem = même réponse, pas de seconde restauration', $r2['body'] === $r['body'] && count(glob($dir . '/siraj-zed-*-avant-restauration.zip')) === 1);
$liste = appel('GET', $L, $cle, '', null)['j']['sauvegardes']; $av = array_values(array_filter($liste, fn($x) => $x['id'] === ($rs['avant'] ?? '')))[0] ?? [];
ok('liste : la copie « avant » est de type avant_restauration, portée espace', ($av['type'] ?? '') === 'avant_restauration' && ($av['portee'] ?? '') === 'espace' && array_key_exists('garde', $av) && $av['garde'] === null, $av);

// ---- restaurations croisées : toutes refusées
$el($dz, 'Carl'); $zedAvant = $hashEcole('zed'); $essAvant = $hashEcole('ess'); $annAvant = $annuaire();
$r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => 'ESS', 'confirme' => 'École Essai']);
ok('croisé : fichier de l\'école ZED vers l\'école ESS = 409 espace, rien ne bouge', $r['code'] === 409 && ($r['j']['err'] ?? '') === 'espace' && $hashEcole('ess') === $essAvant && $hashEcole('zed') === $zedAvant, $r);
$r = appel('POST', $RS, $cle, ['id' => $se['id'], 'espace' => 'ZED', 'confirme' => 'École Zed']);
ok('croisé : fichier de l\'école ESS vers l\'école ZED = 409 espace', $r['code'] === 409 && ($r['j']['err'] ?? '') === 'espace' && $hashEcole('zed') === $zedAvant, $r);
foreach (['ADMIN', 'EDITEUR', 'editeur', 'siraj', '*'] as $cible) { $r = appel('POST', $RS, $cle, ['id' => $sz['id'], 'espace' => $cible, 'confirme' => $cible]); if (!in_array($r['code'], [400, 404, 409], true)) break; }
ok('croisé : aucun fichier d\'entreprise ne peut viser l\'espace éditeur (annuaire, licences, comptes suprêmes)', in_array($r['code'], [400, 404, 409], true) && $annuaire() === $annAvant, $r);
// une nuit (toutes écoles) restaurée dans UN espace : seules les tables de cet espace sont touchées, jamais l'annuaire
$gl = Backup::creer('auto');   // ancienne nuit « toutes écoles » (portée application) : refusée pour la console, jamais entreprise ↔ application
$r = appel('POST', $RS, $cle, ['id' => $gl, 'espace' => 'ESS', 'confirme' => 'École Essai']);
ok('nuit globale (portée application) vers un seul espace : 409 espace, rien ne bouge', $r['code'] === 409 && ($r['j']['err'] ?? '') === 'espace' && $hashEcole('zed') === $zedAvant && $annuaire() === $annAvant, $r);
// fichier d'une autre application, schéma plus récent, fichier altéré
$tmp = $rep . '/tmp.zip'; file_put_contents($tmp, Backup::lire($dir . '/' . $sz['id']));
$mk = function (string $nom, callable $f) use ($tmp, $dir): string { $c = $dir . '/' . $nom; copy($tmp, $c); $z = new ZipArchive(); $z->open($c); $m = json_decode((string)$z->getFromName('manifest.json'), true); $m = $f($m); $z->addFromString('manifest.json', json_encode($m)); $z->close(); return $nom; };
$autreApp = $mk('siraj-zed-20260101-000001-import.zip', function ($m) { $m['app'] = 'sijil'; return $m; });
$futur = $mk('siraj-zed-20260101-000002-import.zip', function ($m) { $m['schema'] = 99; return $m; });
$r = appel('POST', $RS, $cle, ['id' => $autreApp, 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('croisé : fichier d\'une autre application = 409', $r['code'] === 409 && $hashEcole('zed') === $zedAvant, $r);
$r = appel('POST', $RS, $cle, ['id' => $futur, 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('schéma plus récent que l\'application = 422 schema', $r['code'] === 422 && ($r['j']['err'] ?? '') === 'schema' && $hashEcole('zed') === $zedAvant, $r);
$alt = (string)file_get_contents($dir . '/' . $sz['id']); $alt[200] = $alt[200] === 'a' ? 'b' : 'a'; $fa = 'siraj-zed-20260101-000003-import.zip'; file_put_contents($dir . '/' . $fa, $alt);
$r = appel('POST', $RS, $cle, ['id' => $fa, 'espace' => 'ZED', 'confirme' => 'École Zed']); ok('fichier altéré : restauration refusée, rien ne change', $r['code'] === 409 && $hashEcole('zed') === $zedAvant, $r);
$r = appel('GET', $L . '/' . $fa . '/fichier', $cle, '', null); ok('fichier altéré : aucun lien de téléchargement', $r['code'] === 404 || $r['code'] === 200 && brut((string)parse_url((string)($r['j']['url'] ?? ''), PHP_URL_PATH))['code'] !== 200, $r['code']);
// ---- rotation appliquée à la création (7 quotidiennes) et journal
for ($k = 1; $k <= 12; $k++) { $f = $dir . '/siraj-' . gmdate('Ymd', time() - 86400 * $k) . '-230000-auto.zip'; copy($dir . '/' . $nuit, $f); touch($f, time() - 86400 * $k); }
$r = appel('POST', $S, $cle, ['espace' => 'tous', 'type' => 'auto']); $liste = appel('GET', $L, $cle, '', null)['j']['sauvegardes'];
$q = []; foreach ($liste as $x) if ($x['garde'] === 'quotidienne') $q[$x['espace']] = ($q[$x['espace']] ?? 0) + 1;
ok('rotation par espace : au plus 7 quotidiennes après une nouvelle nuit (anciennes nuits globales comprises)', $q && max($q) <= 7 && ($q['tous'] ?? 0) >= 5, $q);
$log = (string)@file_get_contents($rep . '/jawla-admin.log');
ok('journal : date, route, espace, fichier, résultat ; jamais la clé ni le jeton', preg_match('/ok 200 idem=' . $idR . ' action=restauration espace=ZED fichier=' . preg_quote($sz['id'], '/') . '/', $log) === 1 && !str_contains($log, $cle) && !preg_match('/fichier\/[a-f0-9]{48}/', $log), substr($log, -400));
proc_terminate($srv); proc_close($srv); @unlink($cfgF);
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
