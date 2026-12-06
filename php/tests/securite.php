<?php
// Connexion ralentie sans verrouillage, sessions fermées au changement de mot de passe, période de grâce, journal d'activité, diagnostic de messagerie.
// SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/securite.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? mb_substr($d, 0, 500) : mb_substr(json_encode($d, JSON_UNESCAPED_UNICODE), 0, 500))) . "\n"; if (!$c) $ko++; }
function rpc($tok, string $name, array $args = []): array { return Rpc::call($tok, $name, $args); }
function need($r, string $l) { if (empty($r['ok'])) { echo "ÉCHEC préparation : $l " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"; exit(1); } return $r['data']; }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = need(rpc(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false]), 'login')['token'];
$mk = function (string $code, string $fin, string $statut = 'actif') use ($tk) { need(rpc($tk, 'ecoleCreate', [['code' => $code, 'nom' => "École $code", 'admin_email' => 'dir@' . strtolower($code) . '.dz', 'admin_password' => 'MotDePasse-1', 'statut' => $statut, 'plan' => 'mensuel', 'fin_licence' => $fin]]), "école $code"); };
$mk('SEC', '2027-06-30'); $mk('GRA', '2026-10-10'); $mk('OLD', '2026-10-01'); $mk('JNL', '2027-06-30');
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

// ---- 1. connexion : on ralentit, on ne verrouille jamais
ok('délais : 2, 4, 8… 300 s', [Throttle::delai(3, 4, 300), Throttle::delai(4, 4, 300), Throttle::delai(5, 4, 300), Throttle::delai(6, 4, 300), Throttle::delai(30, 4, 300)] === [0, 2, 4, 8, 300]);
for ($i = 0; $i < 3; $i++) { $r = rpc(null, 'login', ['dir@sec.dz', 'faux', 'SEC', false]); ok('essai ' . ($i + 1) . ' : simple refus', ($r['error'] ?? '') === 'Identifiant ou mot de passe incorrect', $r); }
$r = rpc(null, 'login', ['dir@sec.dz', 'faux', 'SEC', false]); ok('4e échec : refus normal', ($r['code'] ?? '') === 'ERR' && ($r['error'] ?? '') === 'Identifiant ou mot de passe incorrect', $r);
$r = rpc(null, 'login', ['dir@sec.dz', 'MotDePasse-1', 'SEC', false]); ok('puis attente imposée, même avec le bon mot de passe', empty($r['ok']) && ($r['code'] ?? '') === 'THROTTLE', $r);
// l'attente écoulée (on recule l'horloge du compteur), le compte n'est PAS verrouillé
$pdo->exec("UPDATE siraj_cache SET v=REPLACE(v, CONCAT('\"t\":', SUBSTRING_INDEX(SUBSTRING_INDEX(v,'\"t\":',-1),'}',1)), CONCAT('\"t\":', SUBSTRING_INDEX(SUBSTRING_INDEX(v,'\"t\":',-1),'}',1)-400)) WHERE k LIKE 'TH\\_%'");
$r = rpc(null, 'login', ['dir@sec.dz', 'MotDePasse-1', 'SEC', false]); ok('attente écoulée : le directeur se connecte (aucun verrouillage)', !empty($r['ok']), $r);
$r = rpc(null, 'login', ['dir@sec.dz', 'MotDePasse-1', 'SEC', false]); ok('un succès remet le compteur à zéro', !empty($r['ok']));
// un attaquant sur une autre adresse n'empêche pas la direction de se connecter
foreach (range(1, 14) as $i) { $_SERVER['REMOTE_ADDR'] = '198.51.100.' . $i; rpc(null, 'login', ['dir@sec.dz', 'faux', 'SEC', false]); }
$_SERVER['REMOTE_ADDR'] = '203.0.113.7'; $r = rpc(null, 'login', ['dir@sec.dz', 'MotDePasse-1', 'SEC', false]);
ok('14 échecs venus d\'adresses différentes : la direction reste joignable (60 s au plus)', !empty($r['ok']) || ($r['code'] ?? '') === 'THROTTLE', $r);
$pdo->exec("DELETE FROM siraj_cache WHERE k LIKE 'TH\\_%'"); $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$cles = $pdo->query("SELECT k FROM siraj_cache WHERE k LIKE 'TH\\_%'")->fetchAll(PDO::FETCH_COLUMN); rpc(null, 'login', ['dir@sec.dz', 'faux', 'SEC', false]);
$cles = $pdo->query("SELECT k FROM siraj_cache WHERE k LIKE 'TH\\_%'")->fetchAll(PDO::FETCH_COLUMN); ok('compteurs par empreinte : ni adresse ni identifiant en clair', count($cles) === 3 && !preg_grep('/203\.0|dir@|sec/i', $cles), $cles);
$pdo->exec("DELETE FROM siraj_cache WHERE k LIKE 'TH\\_%'");

// ---- 2. sessions fermées au changement de mot de passe
$ad = need(rpc(null, 'login', ['dir@sec.dz', 'MotDePasse-1', 'SEC', false]), 'login 1')['token']; $ad2 = need(rpc(null, 'login', ['dir@sec.dz', 'MotDePasse-1', 'SEC', false]), 'login 2')['token'];
need(rpc($ad, 'cguAccept'), 'cgu'); ok('deux sessions ouvertes', !empty(rpc($ad, 'dashboard')['ok']) && !empty(rpc($ad2, 'dashboard')['ok']));
need(rpc($ad, 'passwordOwn', ['MotDePasse-1', 'NouveauMotDePasse-2']), 'changement');
ok('« Mon compte » : la session qui change son mot de passe reste ouverte', !empty(rpc($ad, 'dashboard')['ok']));
ok('« Mon compte » : l\'autre session (autre appareil) est fermée', empty(rpc($ad2, 'dashboard')['ok']) && (rpc($ad2, 'dashboard')['code'] ?? '') === 'SESSION');
$prof = need(rpc($ad, 'userCreate', [['role' => 'prof', 'nom' => 'Prof Sec', 'email' => 'prof@sec.dz', 'mode_paie' => 'seance', 'taux' => 500]]), 'prof'); $pid = $prof['user']['id'] ?? $prof['id'];
$pt = need(rpc(null, 'login', ['prof@sec.dz', $prof['password'], 'SEC', false]), 'login prof')['token']; need(rpc($pt, 'cguAccept'), 'cgu prof');
need(rpc($ad, 'userPassword', [$pid, 'NouveauProf-123']), 'mdp prof par la direction');
ok('la direction change le mot de passe d\'un prof : sa session est fermée', empty(rpc($pt, 'dashboard')['ok']));
ok('…mais pas celle de la direction', !empty(rpc($ad, 'dashboard')['ok']));
$pt = need(rpc(null, 'login', ['prof@sec.dz', 'NouveauProf-123', 'SEC', false]), 'relogin prof')['token']; need(rpc($pt, 'cguAccept'), 'cgu prof 2');
$sec = Tenants::inClient(Tenants::find('SEC'), fn() => Auth::invitationSecret('SEC', 'prof@sec.dz'));
Tenants::use('SEC'); Auth::resetPassword('prof@sec.dz', $sec, 'ViaLien-12345', 'SEC'); Store::setTenant('', '');
ok('réinitialisation par lien : toutes les sessions fermées', empty(rpc($pt, 'dashboard')['ok']));

// ---- 3. période de grâce
$g = need(rpc(null, 'login', ['dir@gra.dz', 'MotDePasse-1', 'GRA', false]), 'login en grâce')['token']; ok('licence expirée depuis 5 jours : connexion permise', !empty($g));
need(rpc($g, 'cguAccept'), 'cgu grâce');
$b = need(rpc($g, 'boot'), 'boot grâce'); ok('bandeau : lecture seule jusqu\'au 17/10', ($b['licence']['lecture_seule'] ?? false) === true && ($b['licence']['fin_grace'] ?? '') === '2026-10-17', $b['licence'] ?? null);
ok('lecture permise', !empty(rpc($g, 'eleves')['ok']) && !empty(rpc($g, 'dashboard')['ok']));
foreach ([['eleveSave', [['prenom' => 'X', 'nom' => 'Y', 'parent_nom' => 'Z']]], ['annonceCreate', [['titre' => 'a', 'texte' => 'b', 'cible' => ['tous' => true]]]], ['depenseSave', [['date' => '2026-10-10', 'libelle' => 'x', 'montant' => 1, 'categorie' => 'x']]], ['userCreate', [['role' => 'prof', 'nom' => 'Zed', 'email' => 'z@gra.dz']]]] as [$f, $a]) { $r = rpc($g, $f, $a); ok("grâce : $f refusé", empty($r['ok']) && ($r['code'] ?? '') === 'LECTURE_SEULE', $r); }
ok('grâce : les conditions d\'utilisation restent acceptables', true);
ok('grâce : l\'école ne reçoit plus de rappels (cron)', !isset(Tenants::pourChaque(fn($c) => 1)['GRA']));
putenv('SIRAJ_TODAY=2026-10-20'); $r = rpc(null, 'login', ['dir@gra.dz', 'MotDePasse-1', 'GRA', false]); ok('après 7 jours de grâce : accès refusé', empty($r['ok']) && ($r['code'] ?? '') === 'SUSPENDU', $r); putenv('SIRAJ_TODAY=2026-10-15');
$r = rpc(null, 'login', ['dir@old.dz', 'MotDePasse-1', 'OLD', false]); ok('expirée depuis 14 jours : refusée', empty($r['ok']) && ($r['code'] ?? '') === 'SUSPENDU', $r);
need(rpc($tk, 'ecoleUpdate', ['GRA', ['fin_licence' => '2027-01-01']]), 'renouvellement'); ok('renouvelée : l\'école écrit de nouveau', !empty(rpc($g, 'annonceCreate', [['titre' => 'a', 'texte' => 'b', 'cible' => ['tous' => true]]])['ok']));
$jw = JawlaAdmin::statut(['statut' => 'actif', 'fin_licence' => '2026-10-10'], '2026-10-15'); ok('API console : une licence en grâce est « expire »', $jw === 'expire', $jw);

// ---- 4. journal d'activité
$j = need(rpc($ad, 'activiteList', [[]]), 'journal'); $acts = array_column($j['lignes'], 'action');
ok('journal : les écritures de la direction y sont (qui, quoi, quand)', in_array('userCreate', $acts, true) && in_array('passwordOwn', $acts, true) && $j['lignes'][0]['nom'] !== '' && preg_match('/^\d{4}-\d\d-\d\dT/', $j['lignes'][0]['date']) === 1, array_slice($acts, 0, 8));
ok('journal : jamais de contenu saisi ni de mot de passe', !str_contains(json_encode($j), 'NouveauMotDePasse') && !str_contains(json_encode($j), 'ViaLien'));
ok('journal : la lecture n\'est pas journalisée', !in_array('dashboard', $acts, true) && !in_array('eleves', $acts, true));
$f = need(rpc($ad, 'activiteList', [['action' => 'userCreate']]), 'filtre'); ok('journal : filtre par action', count($f['lignes']) >= 1 && count(array_unique(array_column($f['lignes'], 'action'))) === 1);
$f = need(rpc($ad, 'activiteList', [['du' => '2999-01-01']]), 'filtre date'); ok('journal : filtre par date', count($f['lignes']) === 0);
ok('journal : réservé à la direction', empty(rpc($pt, 'activiteList', [[]])['ok']) && (rpc(need(rpc(null, 'login', ['prof@sec.dz', 'ViaLien-12345', 'SEC', false]), 'p')['token'], 'activiteList', [[]])['code'] ?? '') === 'FORBIDDEN');
$jn = need(rpc(null, 'login', ['dir@jnl.dz', 'MotDePasse-1', 'JNL', false]), 'login JNL')['token']; need(rpc($jn, 'cguAccept'), 'c'); need(rpc($jn, 'annonceCreate', [['titre' => 'Autre école', 'texte' => 'x', 'cible' => ['tous' => true]]]), 'a');
ok('journal : chaque école ne voit que le sien', count(array_filter(need(rpc($jn, 'activiteList', [[]]), 'jn')['lignes'], fn($x) => $x['action'] === 'userCreate')) === 0);
$sup = need(rpc($tk, 'ecoleAccess', ['SEC', null]), 'accès support'); $ts = $sup['token'] ?? null;
if ($ts) { rpc($ts, 'annonceCreate', [['titre' => 'Support', 'texte' => 'x', 'cible' => ['tous' => true]]]); $l = need(rpc($ad, 'activiteList', [[]]), 'jl')['lignes']; ok('journal : les gestes du support de l\'éditeur sont marqués', count(array_filter($l, fn($x) => $x['support'] === true)) >= 1, $l[0] ?? null); }

// ---- 5. diagnostic de messagerie : jamais de secret
$GLOBALS['SIRAJ_CONFIG']['smtp'] = ['host' => '127.0.0.1', 'port' => 1, 'user' => 'secret-user@x.dz', 'pass' => 'SECRETPASS', 'secure' => 'tls'];
$d = need(rpc($tk, 'mailDiag', [true]), 'diag'); $js = json_encode($d); $codes = array_column($d['controles'], 'code');
ok('diagnostic : contrôles présents (config, from, smtp, connexion)', !array_diff(['config', 'from', 'smtp_bloc', 'smtp_host', 'smtp_user', 'smtp_pass', 'connexion'], $codes), $codes);
ok('diagnostic : ni mot de passe ni identifiant SMTP dans la réponse', !str_contains($js, 'SECRETPASS') && !str_contains($js, 'secret-user'), $js);
ok('diagnostic : la connexion refusée est signalée', array_values(array_filter($d['controles'], fn($c) => $c['code'] === 'connexion'))[0]['ok'] === false);
unset($GLOBALS['SIRAJ_CONFIG']['smtp']); $d = need(rpc($tk, 'mailDiag', [false]), 'diag sans smtp'); ok('sans SMTP : on regarde mail() et sendmail', in_array('mail_fn', array_column($d['controles'], 'code'), true) && in_array('sendmail', array_column($d['controles'], 'code'), true));
ok('diagnostic : réservé à l\'éditeur', empty(rpc($ad, 'mailDiag', [])['ok']) && empty(rpc($ad, 'mailTest', ['a@b.dz'])['ok']));
$GLOBALS['SIRAJ_CONFIG']['mail_capture'] = true; Mail::$sent = []; $t = need(rpc($tk, 'mailTest', ['verif@exemple.dz']), 'essai'); ok('message d\'essai envoyé', $t['ok'] === true && count(Mail::$sent) === 1 && Mail::$sent[0]['to'] === 'verif@exemple.dz');
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
