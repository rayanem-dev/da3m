<?php
// Sauvegardes (brique lib/sauvegardes + moteur Siraj) : contenu d'un espace, restauration validée, direction, éditeur, isolation entre écoles.
// SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/backup.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE))) . "\n"; if (!$c) $ko++; }
function refus(callable $f): ?string { try { $f(); return null; } catch (Throwable $e) { return $e->getMessage(); } }
function sans(array $r): bool { return ($r['ok'] ?? true) === false; }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$pdo->exec('DROP TABLE IF EXISTS `autre_appli`'); $pdo->exec('CREATE TABLE `autre_appli` (id INT PRIMARY KEY, v VARCHAR(60))'); $pdo->exec("INSERT INTO `autre_appli` VALUES (1,'intact')");
$rep = sys_get_temp_dir() . '/siraj_bk_' . bin2hex(random_bytes(4)); mkdir($rep . '/fichiers/ZED', 0775, true);
$GLOBALS['SIRAJ_CONFIG']['data_dir'] = $rep;
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = Rpc::call(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false])['data']['token'];
foreach ([['ZED', 'École Zed', 'dir@zed.dz', 'secret2'], ['YOD', 'École Yod', 'dir@yod.dz', 'secret3']] as [$c, $nom, $em, $pw]) { $r = Rpc::call($tk, 'ecoleCreate', [['code' => $c, 'nom' => $nom, 'admin_email' => $em, 'admin_password' => $pw, 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]); ok("école $c créée", !empty($r['ok']), $r); }
$dz = Rpc::call(null, 'login', ['dir@zed.dz', 'secret2', 'ZED', false])['data']['token']; $dy = Rpc::call(null, 'login', ['dir@yod.dz', 'secret3', 'YOD', false])['data']['token'];
foreach ([$dz, $dy] as $t) Rpc::call($t, 'cguAccept', []);
@mkdir($rep . '/fichiers/YOD', 0775, true); file_put_contents($rep . '/fichiers/ZED/abc123', 'contenu zed'); file_put_contents($rep . '/fichiers/YOD/abc123', 'contenu yod');
$ele = fn($t, $p) => Rpc::call($t, 'eleveSave', [['prenom' => $p, 'nom' => 'Test', 'parent_nom' => 'Parent', 'parent_email' => strtolower($p) . '@x.dz', 'niveau' => '3AM']]);
ok('élèves créés', !empty($ele($dz, 'Alice')['ok']) && !empty($ele($dy, 'Yacine')['ok']));
$nbE = fn(string $e) => (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_' . $e . '_eleves`')->fetchColumn();
$dir = $rep . '/sauvegardes';
$contenu = function (string $id): array { $m = Sauvegardes::trouver($id); $ch = new ReflectionMethod('Sauvegardes', 'dechiffrer'); $ch->setAccessible(true); $p = json_decode($ch->invoke(null, (string)file_get_contents(Sauvegardes_dir($m))), true); return [$p['manifest'], json_decode($p['contenu'], true)]; };
function Sauvegardes_dir(array $m): string { return rtrim((string)conf('data_dir'), '/') . '/sauvegardes/' . $m['espace'] . '/' . $m['id'] . '.sbk'; }
$zipDe = function (array $c): ZipArchive { $f = tempnam(sys_get_temp_dir(), 'zb'); file_put_contents($f, base64_decode($c['zip'])); $z = new ZipArchive(); $z->open($f); return $z; };

// ===== éditeur : création, contenu de chaque espace =====
$r = Rpc::call($tk, 'backupCreate', []); $st = $r['data'] ?? [];
$esp = array_unique(array_column($st['liste'] ?? [], 'ecole')); sort($esp);
ok('éditeur : « tous » = un fichier manuel par espace (ADMIN, YOD, ZED)', !empty($r['ok']) && $esp === ['ADMIN', 'YOD', 'ZED'] && count($st['liste']) === 3, $r);
$parEsp = []; foreach ($st['liste'] as $b) $parEsp[$b['ecole']] = $b['nom'];
[$mfZ, $cZ] = $contenu($parEsp['ZED']); $zz = $zipDe($cZ); $sqlZ = (string)$zz->getFromName('database.sql'); $nomsZ = []; for ($i = 0; $i < $zz->numFiles; $i++) $nomsZ[] = $zz->getNameIndex($i); $zz->close();
ok('manifeste : application, espace, portée, version, schéma, date, SHA-256', ($mfZ['application'] ?? '') === 'siraj' && ($mfZ['espace'] ?? '') === 'ZED' && ($mfZ['portee'] ?? '') === 'espace' && ($mfZ['version_app'] ?? '') === CFG()['VERSION'] && (int)($mfZ['version_schema'] ?? 0) >= 1 && !empty($mfZ['date']) && preg_match('/^[a-f0-9]{64}$/', (string)($mfZ['sha256'] ?? '')) === 1, $mfZ);
ok('contenu de ZED : ses tables et ses fichiers seulement (ni annuaire, ni YOD, ni cache, ni autre application)', str_contains($sqlZ, '`siraj_c_zed_users`') && !str_contains($sqlZ, '`siraj_clients`') && !str_contains($sqlZ, '`siraj_c_yod_') && !str_contains($sqlZ, '`siraj_cache`') && !str_contains($sqlZ, 'autre_appli') && in_array('fichiers/ZED/abc123', $nomsZ, true) && !array_filter($nomsZ, fn($x) => str_contains($x, 'YOD')), $nomsZ);
[$mfA, $cA] = $contenu($parEsp['ADMIN']); $za = $zipDe($cA); $sqlA = (string)$za->getFromName('database.sql'); $za->close();
ok('espace éditeur : portée editeur, tables communes seulement (props), jamais l\'annuaire ni une école', ($mfA['portee'] ?? '') === 'editeur' && str_contains($sqlA, '`siraj_props`') && !str_contains($sqlA, '`siraj_clients`') && !str_contains($sqlA, '`siraj_c_'));
ok('dossier des sauvegardes protégé du web, fichiers chiffrés SBK1', is_file($dir . '/.htaccess') && substr((string)file_get_contents($dir . '/ZED/' . $parEsp['ZED'] . '.sbk'), 0, 4) === 'SBK1');
ok('école inconnue refusée', sans(Rpc::call($tk, 'backupCreate', ['NOPE'])));

// ===== éditeur : restauration d'UNE école =====
Rpc::call($tk, 'ecoleUpdate', ['ZED', ['nom' => 'NOM ABIMÉ']]); unlink($rep . '/fichiers/ZED/abc123'); $pdo->exec('DROP TABLE `siraj_c_zed_eleves`'); $pdo->exec("UPDATE `autre_appli` SET v='modifié par une autre appli'");
$nomZ = $parEsp['ZED'];
ok('sans confirmation : refusé', sans(Rpc::call($tk, 'backupRestore', [$nomZ, 'oui'])));
ok('nom piégé refusé (traversée de dossier)', sans(Rpc::call($tk, 'backupRestore', ['../../etc/passwd', 'x'])) && sans(Rpc::call($tk, 'backupDownload', ['../x'])));
$r = Rpc::call($tk, 'backupRestore', [$nomZ, 'zed']); ok('restauration réussie (code de l\'école retapé : le nom de l\'annuaire a été abîmé)', !empty($r['ok']) && preg_match('/^S\d{14}[a-f0-9]{8}$/', (string)($r['data']['avant'] ?? '')) === 1, $r);
Store::reset(); ok('table supprimée recréée, fichier restauré', $nbE('zed') === 1 && file_get_contents($rep . '/fichiers/ZED/abc123') === 'contenu zed');
ok('annuaire jamais touché par la restauration d\'une école', Tenants::find('ZED')['nom'] === 'NOM ABIMÉ');
ok('table d\'une autre application jamais touchée', $pdo->query('SELECT v FROM autre_appli')->fetchColumn() === 'modifié par une autre appli');
ok('YOD n\'a pas bougé', $nbE('yod') === 1 && file_get_contents($rep . '/fichiers/YOD/abc123') === 'contenu yod');
ok('sauvegarde « avant_restauration » faite d\'abord', count(array_filter(Sauvegardes::lister('ZED'), fn($x) => $x['type'] === 'avant_restauration')) === 1);
ok('la session de l\'éditeur survit', !empty(Rpc::call($tk, 'backupState', [])['ok']));
Rpc::call($tk, 'ecoleUpdate', ['ZED', ['nom' => 'École Zed']]);
$d = Rpc::call($tk, 'backupDownload', [$nomZ]); ok('téléchargement : fichier .sbk chiffré en base64', !empty($d['ok']) && str_ends_with($d['data']['nom'], '.sbk') && substr(base64_decode($d['data']['base64']), 0, 4) === 'SBK1', $d);
// restauration de l'espace éditeur
Props::set('temoin', 'avant'); $dejaA = array_column(Sauvegardes::lister('ADMIN'), 'id'); Rpc::call($tk, 'backupCreate', ['ADMIN']); $idA = array_values(array_diff(array_column(Sauvegardes::lister('ADMIN'), 'id'), $dejaA))[0] ?? ''; Props::set('temoin', 'apres');
$r = Rpc::call($tk, 'backupRestore', [$idA, 'éditeur']); Store::reset(); ok('restauration de l\'espace éditeur : réglages revenus, annuaire des clients intact', !empty($r['ok']) && Props::get('temoin') === 'avant' && Tenants::find('ZED') !== null, [$r, Props::get('temoin'), $pdo->query("SELECT k,v FROM siraj_props WHERE k='temoin'")->fetchAll()]);
// croisements refusés
ok('éditeur : fichier de ZED vers YOD refusé', sans(Rpc::call($tk, 'backupRestore', [$nomZ, 'École Yod'])));
$x = refus(fn() => Sauvegardes::restaurer($nomZ, 'YOD', 'École Yod')); ok('cœur : fichier de ZED vers YOD refusé, rien ne bouge', $x !== null && $nbE('yod') === 1, $x);
$x = refus(fn() => Sauvegardes::restaurer($nomZ, 'ADMIN', 'éditeur')); ok('cœur : fichier d\'entreprise vers l\'éditeur refusé', $x !== null);
$x = refus(fn() => Sauvegardes::restaurer($idA, 'ZED', 'École Zed')); ok('cœur : fichier de l\'éditeur vers une entreprise refusé', $x !== null);

// ===== moteur : contenu piégé refusé avant toute écriture =====
$base = "SET NAMES utf8mb4;\nDROP TABLE IF EXISTS `siraj_x`;\nCREATE TABLE `siraj_x` (`a` int) ENGINE=InnoDB;\nINSERT INTO `siraj_x` VALUES (1,'a\\'b','c''d',NULL,-2.5),(2,'é\\n',NULL,3,4);\n";
ok('validateur : sauvegarde normale acceptée', count(Backup::instructions($base, ['siraj_x'])) === 4);
$hostiles = ["DROP DATABASE siraj_test;", "DROP TABLE IF EXISTS `autre_appli`;", "DROP TABLE IF EXISTS `siraj_cache`;", "INSERT INTO `siraj_x` VALUES (1); DROP TABLE `siraj_clients`;", "INSERT INTO `siraj_x` VALUES (1),(SLEEP(9));",
  "INSERT INTO `siraj_x` VALUES ('a'); DELETE FROM `siraj_users`;", "CREATE TABLE `siraj_x` (`a` int); DROP TABLE `siraj_users`;", "CREATE TABLE `autre_appli` (`a` int);", "GRANT ALL ON *.* TO 'x'@'%';", "UPDATE `siraj_users` SET role='owner';", "INSERT INTO `siraj_clients` VALUES (1);", "DROP TABLE IF EXISTS `siraj_c_yod_users`;"];
$bad = []; foreach ($hostiles as $h) if (refus(fn() => Backup::instructions($base . $h . "\n", ['siraj_x'])) === null) $bad[] = $h;
ok('validateur : toutes les instructions hostiles refusées', !$bad, $bad);
ok('validateur de valeurs : chaînes à apostrophes et antislashs', Backup::valeursValides("(1,'a\\\\'),(2,'b')") && !Backup::valeursValides("(1,'a\\'),(2,'b')"));
$espZ = Sauvegardes::espaces()['ZED']; $piege = Backup::exporter($espZ); $zp = $zipDe($piege); $zf = tempnam(sys_get_temp_dir(), 'zp'); $zp->close();
$z2 = new ZipArchive(); $z2->open($zf, ZipArchive::OVERWRITE); $z2->addFromString('database.sql', "SET NAMES utf8mb4;\nDROP TABLE IF EXISTS `siraj_clients`;\n"); $z2->close();
$avantC = (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn();
$x = refus(fn() => Backup::importer($espZ, ['format' => 'siraj-zip', 'zip' => base64_encode((string)file_get_contents($zf)), 'tables' => 1]));
ok('contenu visant l\'annuaire : refusé, annuaire intact', $x !== null && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn() === $avantC, $x);
ok('contenu inattendu refusé', refus(fn() => Backup::importer($espZ, ['format' => 'autre'])) !== null && refus(fn() => Backup::importer($espZ, ['format' => 'siraj-zip', 'zip' => base64_encode('pas un zip')])) !== null);

// ===== direction : SON école seulement =====
$vide = Rpc::call($dy, 'schoolBackupState', [])['data']; ok('direction YOD : ne voit que ses fichiers (aucun de ZED, ni de l\'éditeur)', !array_filter($vide['liste'], fn($b) => $b['ecole'] !== 'YOD') && count($vide['liste']) === 1 && $vide['ecole_nom'] === 'École Yod' && !isset($vide['ecoles']), $vide);
$mn = Rpc::call($dz, 'schoolBackupCreate', []); ok('la direction peut faire une sauvegarde manuelle de SON école', !empty($mn['ok']) && count(array_filter($mn['data']['liste'], fn($b) => $b['type'] === 'manuelle')) === 2, $mn);
$idZ = array_values(array_filter($mn['data']['liste'], fn($b) => $b['type'] === 'manuelle'))[0]['nom']; $idY = $vide['liste'][0]['nom'];
$dl = Rpc::call($dz, 'schoolBackupDownload', [$idZ]); ok('téléchargement de SON fichier', !empty($dl['ok']) && substr(base64_decode($dl['data']['base64']), 0, 4) === 'SBK1', $dl);
ok('ZED ne peut ni télécharger, ni restaurer, ni supprimer le fichier de YOD', sans(Rpc::call($dz, 'schoolBackupDownload', [$idY])) && sans(Rpc::call($dz, 'schoolBackupRestore', [$idY, 'École Yod'])) && sans(Rpc::call($dz, 'schoolBackupRestore', [$idY, 'École Zed'])) && sans(Rpc::call($dz, 'schoolBackupDelete', [$idY])) && is_file($dir . '/YOD/' . $idY . '.sbk'));
ok('le professeur et la direction n\'accèdent pas aux fonctions de l\'éditeur', sans(Rpc::call($dz, 'backupState', [])) && sans(Rpc::call($dz, 'backupRestore', [$idZ, 'École Zed'])) && sans(Rpc::call($dz, 'backupCreate', [])));
$bb = Rpc::call($dz, 'eleveSave', [['prenom' => 'Bob', 'nom' => 'Test', 'parent_nom' => 'Parent', 'parent_email' => 'bob@x.dz', 'niveau' => '3AM']]); if (empty($bb['ok'])) echo 'BOB ' . json_encode($bb) . "\n"; file_put_contents($rep . '/fichiers/ZED/abc123', 'abîmé');
$rr0 = Rpc::call($dz, 'schoolBackupRestore', [$idZ, 'RESTAURER']); ok('direction : nom non retapé refusé', sans($rr0) && $nbE('zed') === 2, [$rr0, $nbE('zed')]);
$r = Rpc::call($dz, 'schoolBackupRestore', [$idZ, ' école ZED ']); ok('direction : restauration en retapant le nom (casse et accents ignorés)', !empty($r['ok']) && $nbE('zed') === 1 && file_get_contents($rep . '/fichiers/ZED/abc123') === 'contenu zed', $r);
ok('direction : YOD intact', $nbE('yod') === 1 && file_get_contents($rep . '/fichiers/YOD/abc123') === 'contenu yod');
$del = Rpc::call($dz, 'schoolBackupDelete', [$idZ]); ok('direction : suppression de SON fichier', !empty($del['ok']) && !is_file($dir . '/ZED/' . $idZ . '.sbk'), $del);
ok('plus d\'import libre ni d\'effacement complet côté direction', sans(Rpc::call($dz, 'schoolBackupImport', ['x'])) && sans(Rpc::call($dz, 'schoolBackupWipe', ['EFFACER'])));
// licence expirée (lecture seule) : on voit et on télécharge, mais on ne crée ni ne restaure
Rpc::call($tk, 'ecoleUpdate', ['YOD', ['fin_licence' => '2026-10-10']]); Store::reset();
$dy3 = Rpc::call(null, 'login', ['dir@yod.dz', 'secret3', 'YOD', false])['data']['token'] ?? null;
ok('licence expirée (grâce) : liste et téléchargement permis', $dy3 && !empty(Rpc::call($dy3, 'schoolBackupState', [])['ok']) && !empty(Rpc::call($dy3, 'schoolBackupDownload', [$idY])['ok']));
ok('licence expirée (grâce) : création et restauration refusées', $dy3 && (Rpc::call($dy3, 'schoolBackupRestore', [$idY, 'École Yod'])['code'] ?? '') === 'LECTURE_SEULE' && (Rpc::call($dy3, 'schoolBackupCreate', [])['code'] ?? '') === 'LECTURE_SEULE');
Rpc::call($tk, 'ecoleUpdate', ['YOD', ['fin_licence' => '2027-06-30']]);
// démonstration : exclue des sauvegardes, gestes bloqués
ok('la démonstration n\'est jamais un espace sauvegardable', !isset(Sauvegardes::espaces()[Demo::CODE]) && in_array('schoolBackupCreate', Demo::BLOQUEES, true) && in_array('schoolBackupRestore', Demo::BLOQUEES, true) && in_array('schoolBackupDelete', Demo::BLOQUEES, true));
ok('espace : clés et codes toujours en chaîne', !array_filter(array_keys(Sauvegardes::espaces()), fn($k) => !is_string($k)));
// clé de chiffrement : jamais dans le dépôt, fichier 0600 dans le dossier de sauvegarde
ok('clé de chiffrement générée hors dépôt, droits 0600', is_file($dir . '/.cle') && (fileperms($dir . '/.cle') & 0777) === 0600);
// pas de tâche planifiée locale
ok('plus de sauvegarde programmée dans l\'application (la console programme)', !str_contains((string)file_get_contents(__DIR__ . '/../cron.php'), 'Backup::') && !method_exists('Backup', 'automatique'));
$pdo->exec('DROP TABLE `autre_appli`');
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
