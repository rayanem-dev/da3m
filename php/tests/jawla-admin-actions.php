<?php
// Actions v2 de l'API d'administration (POST /evaluation, POST /licence) : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/jawla-admin-actions.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
// configuration d'essai identique à celle de l'environnement, avec capture des e-mails (pour lire le message d'invitation)
$base = (array)require (getenv('SIRAJ_CONFIG') ?: '/tmp/siraj_test_config.php'); $base['mail_capture'] = true; $cfgMail = sys_get_temp_dir() . '/siraj_cfg_mail_' . bin2hex(random_bytes(4)) . '.php'; file_put_contents($cfgMail, '<?php return ' . var_export($base, true) . ';'); putenv('SIRAJ_CONFIG=' . $cfgMail);
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE))) . "\n"; if (!$c) $ko++; }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = Rpc::call(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false])['data']['token'];
$mk = function (array $o) use ($tk) { $r = Rpc::call($tk, 'ecoleCreate', [$o]); if (empty($r['ok'])) throw new RuntimeException(json_encode($r)); return $r; };
$mk(['code' => 'ZED', 'nom' => 'École Zed', 'admin_email' => 'dir@zed.dz', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30', 'contact' => 'contact@zed.dz']);
$mk(['code' => 'ESS', 'nom' => 'École Essai', 'admin_email' => 'dir@ess.dz', 'statut' => 'essai', 'plan' => 'mensuel', 'fin_licence' => '2026-10-20']);
$mk(['code' => 'AUT', 'nom' => 'École Autre', 'admin_email' => 'dir@aut.dz', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2027-01-01']);
$cle = bin2hex(random_bytes(24)); $cfg = getenv('SIRAJ_CONFIG');
$env = ['SIRAJ_CONFIG' => $cfg, 'SIRAJ_TODAY' => '2026-10-15', 'PATH' => getenv('PATH'), 'JAWLA_ADMIN_KEY' => $cle];
$srv = proc_open(['php', '-S', '127.0.0.1:8095', '-t', __DIR__ . '/../public', __DIR__ . '/router.php'], [['pipe', 'r'], ['file', '/tmp/jd-8095.log', 'w'], ['file', '/tmp/jd-8095.log', 'a']], $pipes, null, $env);
for ($i = 0; $i < 40; $i++) { $s = @fsockopen('127.0.0.1', 8095); if ($s) { fclose($s); break; } usleep(100000); }
function post(string $chemin, string $cle, $corps, ?string $idem = 'auto', array $o = []): array {
    $body = is_string($corps) ? $corps : json_encode($corps, JSON_UNESCAPED_UNICODE); $t = $o['time'] ?? time(); $nonce = bin2hex(random_bytes(12)); $m = $o['method'] ?? 'POST';
    $sig = $o['sig'] ?? hash_hmac('sha256', $m . "\n" . $chemin . "\n" . $t . "\n" . $nonce . "\n" . hash('sha256', $body), $cle);
    $h = ["X-JD-Time: $t", "X-JD-Nonce: $nonce", "X-JD-Sig: $sig", 'X-Forwarded-Proto: https', 'Content-Type: application/json'];
    if ($idem === 'auto') $idem = bin2hex(random_bytes(12)); if ($idem !== null) $h[] = "X-JD-Idem: $idem";
    Store::pdo()->exec("DELETE FROM siraj_cache WHERE k LIKE 'JDR\\_%'"); // limite d'appels : propre à l'autre test
    $c = curl_init("http://127.0.0.1:8095$chemin"); curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $body, CURLOPT_TIMEOUT => 30]);
    $r = (string)curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
    return ['code' => $code, 'body' => $r, 'j' => json_decode($r, true), 'idem' => $idem];
}
$E = '/jawla-admin/v1/evaluation'; $L = '/jawla-admin/v1/licence';
$cli = function (string $id) { Store::reset(); foreach (Tenants::list() as $c) if ($c['code'] === $id) return $c; return null; };
$etat = function () use ($pdo) { $h = ''; foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) { if ($t === 'siraj_cache') continue; $h .= $t . ':' . md5(json_encode($pdo->query('SELECT * FROM `' . $t . '`')->fetchAll())); } return md5($h); };

// ---- licence : prolonger
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'prolonger', 'jours' => 30]);
ok('prolonger : 200, fin = max(fin, aujourd\'hui) + 30', $r['code'] === 200 && ($r['j']['ok'] ?? 0) === true && $r['j']['client']['licence']['fin'] === '2026-11-19' && $cli('ESS')['fin_licence'] === '2026-11-19', $r);
ok('prolonger : réponse = format /clients', array_keys($r['j']['client']) === ['id', 'nom', 'contact_email', 'licence', 'utilisateurs', 'limite_utilisateurs', 'modules', 'cree', 'derniere_connexion'], array_keys($r['j']['client']));
$mk(['code' => 'EXP', 'nom' => 'École Expirée', 'admin_email' => 'dir@exp.dz', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2026-09-01']);
$r = post($L, $cle, ['id' => 'EXP', 'action' => 'prolonger', 'jours' => 10]);
ok('prolonger une licence expirée : repart d\'aujourd\'hui, statut actif', $r['j']['client']['licence']['fin'] === '2026-10-25' && $r['j']['client']['licence']['statut'] === 'actif', $r);
// ---- fin
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'fin', 'date' => '2028-01-31']); ok('fin : date fixée', $r['code'] === 200 && $cli('ZED')['fin_licence'] === '2028-01-31', $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'fin', 'date' => '2028-02-30']); ok('fin : date impossible = 422', $r['code'] === 422 && $r['j'] === ['ok' => false, 'err' => 'valeurs'], $r);
// ---- suspendre / réactiver
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'suspendre']);
ok('suspendre : statut suspendu, type essai conservé', $r['code'] === 200 && $r['j']['client']['licence']['statut'] === 'suspendu' && $r['j']['client']['licence']['type'] === 'essai' && $cli('ESS')['statut'] === 'suspendu', $r);
$x = Rpc::call(null, 'login', ['dir@ess.dz', 'x', 'ESS', false]); ok('école suspendue : connexion bloquée par l\'application', empty($x['ok']) && (($x['code'] ?? '') === 'SUSPENDU' || stripos(json_encode($x), 'suspendu') !== false), $x);
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'suspendre']); ok('suspendre deux fois : 409', $r['code'] === 409, $r);
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'reactiver']); ok('réactiver : retrouve le statut essai', $r['code'] === 200 && $r['j']['client']['licence']['statut'] === 'essai' && $cli('ESS')['statut'] === 'essai', $r);
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'reactiver']); ok('réactiver un client non suspendu : 409', $r['code'] === 409, $r);
$post = post($L, $cle, ['id' => 'AUT', 'action' => 'suspendre']); $r = post($L, $cle, ['id' => 'AUT', 'action' => 'reactiver']); ok('réactiver un client payant : actif', $r['j']['client']['licence']['statut'] === 'actif' && $cli('AUT')['statut'] === 'actif', $r);
// ---- convertir
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'convertir', 'type' => 'annuel', 'fin' => '2027-10-31']); ok('convertir un client déjà payant : 409', $r['code'] === 409 && $r['j']['err'] === 'deja_payant', $r);
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'convertir', 'type' => 'trimestriel', 'fin' => '2027-10-31']); ok('convertir : type refusé = 422', $r['code'] === 422, $r);
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'convertir', 'type' => 'annuel', 'fin' => '2026-01-01']); ok('convertir : fin passée = 422', $r['code'] === 422, $r);
$r = post($L, $cle, ['id' => 'ESS', 'action' => 'convertir', 'type' => 'mensuel', 'fin' => '2026-11-30', 'limite_utilisateurs' => 40]);
ok('convertir : licence mensuelle active', $r['code'] === 200 && $r['j']['client']['licence']['type'] === 'mensuel' && $r['j']['client']['licence']['statut'] === 'actif' && $r['j']['client']['licence']['fin'] === '2026-11-30' && $cli('ESS')['plan'] === 'mensuel', $r);
// ---- erreurs
$r = post($L, $cle, ['id' => 'NOPE', 'action' => 'prolonger', 'jours' => 5]); ok('client inconnu : 404', $r['code'] === 404 && $r['j'] === ['ok' => false, 'err' => 'client'], $r);
$r = post($L, $cle, ['id' => 'DEMO', 'action' => 'suspendre']); ok('démonstration : 404 (jamais touchée)', $r['code'] === 404, $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'supprimer']); ok('action inconnue (aucune suppression) : 422', $r['code'] === 422 && $cli('ZED') !== null, $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 'x']); ok('jours invalide : 422', $r['code'] === 422, $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 0]); ok('jours = 0 : 422', $r['code'] === 422, $r);
$r = post($L, $cle, '{pas du json'); ok('corps invalide : 400', $r['code'] === 400 && $r['j'] === ['ok' => false, 'err' => 'corps'], $r);
$r = post($L, $cle, '[1,2]'); ok('corps liste : 400', $r['code'] === 400, $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'suspendre'], null); ok('sans X-JD-Idem : 400', $r['code'] === 400 && $r['j']['err'] === 'idem', $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'suspendre'], 'XYZ'); ok('X-JD-Idem invalide : 400', $r['code'] === 400, $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'suspendre'], 'auto', ['sig' => str_repeat('b', 64)]); ok('signature fausse : 401, rien fait', $r['code'] === 401 && $cli('ZED')['statut'] === 'actif', $r);
$r = post($L, $cle, ['id' => 'ZED', 'action' => 'suspendre'], 'auto', ['time' => time() - 300]); ok('heure périmée : 401', $r['code'] === 401, $r);
$r = post($E, $cle, ['nom' => 'X', 'contact_email' => 'pas-un-mail', 'jours' => 14]); ok('évaluation : e-mail invalide = 422', $r['code'] === 422, $r);
$r = post($E, $cle, ['nom' => 'Ecole X', 'contact_email' => 'a@b.dz', 'jours' => 61]); ok('évaluation : 61 jours = 422', $r['code'] === 422, $r);
$r = post($E, $cle, ['nom' => 'Ecole X', 'contact_email' => 'a@b.dz', 'jours' => 0]); ok('évaluation : 0 jour = 422', $r['code'] === 422, $r);
$r = post($E, $cle, '{"nom":'); ok('évaluation : corps invalide = 400', $r['code'] === 400, $r);
$r = post($E, $cle, ['x' => 1], 'auto', ['method' => 'GET']); ok('GET sur /evaluation : 404', $r['code'] === 404 || $r['code'] === 405, $r['code']);

// ---- idempotence
$id1 = bin2hex(random_bytes(16)); $avant = $cli('ZED')['fin_licence'];
$a = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 7], $id1); $b = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 7], $id1);
ok('idempotence : même idem = même réponse, une seule prolongation', $a['code'] === 200 && $b['code'] === 200 && $a['body'] === $b['body'] && $cli('ZED')['fin_licence'] === Dates::addDays($avant, 7), [$a['body'], $b['body'], $cli('ZED')['fin_licence']]);
$c2 = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 7]); ok('idem différent : nouvelle prolongation', $c2['j']['client']['licence']['fin'] === Dates::addDays($avant, 14), $c2['body']);
// un échec n'est pas mémorisé : même idem, corps corrigé
$id2 = bin2hex(random_bytes(16)); $a = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 0], $id2); $b = post($L, $cle, ['id' => 'ZED', 'action' => 'prolonger', 'jours' => 1], $id2);
ok('un refus n\'est pas mémorisé (réessai corrigé accepté)', $a['code'] === 422 && $b['code'] === 200, [$a['code'], $b['code']]);

// ---- évaluation
Mail::$sent = [];
$idE = bin2hex(random_bytes(16)); Store::reset(); $nb = count(Tenants::list());
$a = post($E, $cle, ['nom' => 'Académie Étoile', 'contact_email' => 'Direction@Etoile.DZ', 'jours' => 14], $idE); $b = post($E, $cle, ['nom' => 'Académie Étoile', 'contact_email' => 'Direction@Etoile.DZ', 'jours' => 14], $idE);
$cl = $a['j']['client'] ?? [];
ok('évaluation : 200, licence essai, fin = aujourd\'hui + 14', $a['code'] === 200 && ($cl['licence']['type'] ?? '') === 'essai' && ($cl['licence']['statut'] ?? '') === 'essai' && ($cl['licence']['fin'] ?? '') === '2026-10-29' && ($cl['nom'] ?? '') === 'Académie Étoile' && ($cl['contact_email'] ?? '') === 'direction@etoile.dz' && ($cl['utilisateurs'] ?? 0) === 1, $a);
ok('évaluation : rejeu du même idem = même réponse, une seule école', $a['body'] === $b['body'] && (Store::reset() || 1) && count(Tenants::list()) === $nb + 1, [$nb]);
ok('évaluation : aucun mot de passe dans la réponse', !preg_match('/password|passe|hash|salt|secret|token|&k=/i', $a['body']), $a['body']);
$ec = $cli($cl['id'] ?? '');
ok('évaluation : école créée dans l\'annuaire (essai, 14 jours)', $ec && $ec['statut'] === 'essai' && $ec['fin_licence'] === '2026-10-29' && $ec['contact'] === 'direction@etoile.dz', $ec);
// e-mail d'invitation : serveur HTTP dans un autre processus ; on rejoue l'action en direct pour lire le message capturé
$r2 = JawlaAdmin_evaluationDirecte();
function JawlaAdmin_evaluationDirecte(): array { Mail::$sent = []; $c = JawlaAdmin::evaluation(['nom' => 'Collège Aube', 'contact_email' => 'dir@aube.dz', 'jours' => 10]); return ['c' => $c, 'mail' => Mail::$sent]; }
$m = $r2['mail'][0] ?? []; $c = $r2['c'];
ok('invitation : un e-mail part vers le contact', count($r2['mail']) === 1 && ($m['to'] ?? '') === 'dir@aube.dz', $r2['mail']);
preg_match('~(https?://\S*\?c=(\w+)&reset=([^&\s]+)&k=([a-f0-9]{20}))~', (string)($m['body'] ?? ''), $mm);
ok('invitation : lien pour choisir le mot de passe, aucun mot de passe écrit', !empty($mm) && !preg_match('/provisoire|temporary|mot de passe\s*:/iu', (string)$m['body']), $m['body'] ?? '');
// le lien fonctionne : choisir un mot de passe puis se connecter
$res = Rpc::call(null, 'passwordReset', [rawurldecode($mm[3] ?? ''), $mm[4] ?? '', 'NouveauMdp1', $mm[2] ?? '']);
ok('lien : le directeur choisit son mot de passe', !empty($res['ok']), $res);
$lg = Rpc::call(null, 'login', ['dir@aube.dz', 'NouveauMdp1', $c['id'], false]); ok('lien : connexion avec le mot de passe choisi', !empty($lg['ok']) && $lg['data']['user']['role'] === 'admin', $lg);
$res = Rpc::call(null, 'passwordReset', [rawurldecode($mm[3] ?? ''), $mm[4] ?? '', 'AutreMdp12', $mm[2] ?? '']); ok('lien : plus valable après usage', empty($res['ok']), $res);
$lg = Rpc::call(null, 'login', ['dir@aube.dz', 'x', $c['id'], false]); ok('mot de passe provisoire inconnu de tous', empty($lg['ok']), $lg);
// page d'accueil : le lien ouvre la fenêtre de choix du mot de passe
error_reporting(E_ALL & ~E_WARNING); $_GET = ['c' => $c['id'], 'reset' => 'dir@aube.dz', 'k' => $mm[4] ?? '']; ob_start(); $_SERVER['HTTPS'] = 'on'; try { include __DIR__ . '/../public/index.php'; } catch (Throwable $e) {} $pg = (string)ob_get_clean();
ok('page : window.__RESET injecté (e-mail + secret), sans balise exécutable', str_contains($pg, 'window.__RESET = {"email":"dir@aube.dz","secret":"' . ($mm[4] ?? '?') . '"}'), substr($pg, 0, 100));
$_GET = ['c' => $c['id'], 'reset' => '<script>', 'k' => 'zz']; ob_start(); try { include __DIR__ . '/../public/index.php'; } catch (Throwable $e) {} $pg = (string)ob_get_clean(); ok('page : lien falsifié ignoré', !str_contains($pg, 'window.__RESET = {'), '');
// ---- journal
$log = (string)@file_get_contents('/tmp/siraj_data/jawla-admin.log');
ok('journal : date, action, client, idem', preg_match('/^\d{4}-\d{2}-\d{2}T[\d:]+Z\tok 200 idem=' . $id1 . ' action=licence client=ZED/m', $log) === 1 && preg_match('/idem=' . $idE . ' action=evaluation client=\w+/', $log) === 1 && preg_match('/rejeu 200 idem=' . $id1 . '/', $log) === 1, substr($log, -400));
ok('journal : jamais la clé ni le secret d\'invitation', !str_contains($log, $cle) && !str_contains($log, $mm[4] ?? '?'), '');
proc_terminate($srv); proc_close($srv); @unlink($cfgMail);
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
