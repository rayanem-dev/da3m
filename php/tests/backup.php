<?php
// Sauvegardes : création, import, restauration validée, tâche quotidienne : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/backup.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE))) . "\n"; if (!$c) $ko++; }
function refus(callable $f): ?string { try { $f(); return null; } catch (SirajError $e) { return $e->getMessage(); } }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$pdo->exec('DROP TABLE IF EXISTS `autre_appli`'); $pdo->exec('CREATE TABLE `autre_appli` (id INT PRIMARY KEY, v VARCHAR(60))'); $pdo->exec("INSERT INTO `autre_appli` VALUES (1,'intact')");
$rep = sys_get_temp_dir() . '/siraj_bk_' . bin2hex(random_bytes(4)); mkdir($rep . '/fichiers/ZED', 0775, true);
$GLOBALS['SIRAJ_CONFIG']['data_dir'] = $rep;
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = Rpc::call(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false])['data']['token'];
$r = Rpc::call($tk, 'ecoleCreate', [['code' => 'ZED', 'nom' => 'École Zed', 'admin_email' => 'dir@zed.dz', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]); ok('école créée', !empty($r['ok']), $r);
file_put_contents($rep . '/fichiers/ZED/abc123', 'contenu du cours'); $cle = 'x';
// création
$c = Rpc::call($tk, 'backupCreate', []); ok('sauvegarde manuelle créée', !empty($c['ok']) && preg_match('/^siraj-\d{8}-\d{6}-manuel\.zip$/', $c['data']['nom'] ?? '') === 1, $c);
$nom = $c['data']['nom'] ?? ''; $z = new ZipArchive(); $z->open($rep . '/sauvegardes/' . $nom);
$noms = []; for ($i = 0; $i < $z->numFiles; $i++) $noms[] = $z->getNameIndex($i);
ok('contenu : base + manifeste + fichiers', in_array('database.sql', $noms, true) && in_array('manifest.json', $noms, true) && in_array('fichiers/ZED/abc123', $noms, true), $noms);
$sql = (string)$z->getFromName('database.sql'); $z->close();
ok('tables Siraj seulement (jamais « autre_appli », jamais le cache)', str_contains($sql, '`siraj_clients`') && str_contains($sql, '`siraj_c_zed_users`') && !str_contains($sql, 'autre_appli') && !str_contains($sql, '`siraj_cache`'));
ok('dossier des sauvegardes protégé du web', is_file($rep . '/sauvegardes/.htaccess'));
ok('liste', count(Rpc::call($tk, 'backupState', [])['data']['liste']) === 1);
// restauration : on abîme, puis on restaure
Rpc::call($tk, 'ecoleUpdate', ['ZED', ['nom' => 'NOM ABIMÉ']]); unlink($rep . '/fichiers/ZED/abc123'); $pdo->exec('DROP TABLE `siraj_c_zed_eleves`'); $pdo->exec("UPDATE `autre_appli` SET v='modifié par une autre appli'");
ok('sans confirmation : refusé', (Rpc::call($tk, 'backupRestore', [$nom, 'oui'])['ok'] ?? true) === false);
ok('nom piégé refusé (traversée de dossier)', (Rpc::call($tk, 'backupRestore', ['../../etc/passwd', 'RESTAURER'])['ok'] ?? true) === false && (Rpc::call($tk, 'backupDownload', ['../x.zip'])['ok'] ?? true) === false);
$r = Rpc::call($tk, 'backupRestore', [$nom, 'RESTAURER']); ok('restauration réussie', !empty($r['ok']), $r);
Store::reset(); $e = Tenants::find('ZED');
ok('base restaurée (nom, table supprimée recréée)', $e && $e['nom'] === 'École Zed' && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_zed_eleves`')->fetchColumn() >= 0);
ok('fichier restauré', is_file($rep . '/fichiers/ZED/abc123') && file_get_contents($rep . '/fichiers/ZED/abc123') === 'contenu du cours');
ok('table d\'une autre application jamais touchée', $pdo->query('SELECT v FROM autre_appli')->fetchColumn() === 'modifié par une autre appli');
ok('sauvegarde « avant-restauration » faite d\'abord', count(array_filter(Backup::liste(), fn($b) => $b['type'] === 'avant-restauration')) === 1);
ok('la session de l\'éditeur survit (cache non restauré)', !empty(Rpc::call($tk, 'backupState', [])['ok']));
// téléchargement + import
$d = Rpc::call($tk, 'backupDownload', [$nom]); ok('téléchargement : zip en base64', !empty($d['ok']) && substr(base64_decode($d['data']['base64']), 0, 2) === 'PK');
$i = Rpc::call($tk, 'backupImport', [$d['data']['base64']]); ok('import d\'une sauvegarde valide', !empty($i['ok']) && str_contains($i['data']['nom'], '-import.zip'), $i);
$faux = new ZipArchive(); $f = $rep . '/faux.zip'; $faux->open($f, ZipArchive::CREATE); $faux->addFromString('database.sql', 'DROP DATABASE x;'); $faux->addFromString('manifest.json', '{"app":"autre"}'); $faux->close();
ok('import d\'un zip étranger refusé', (Rpc::call($tk, 'backupImport', [base64_encode((string)file_get_contents($f))])['ok'] ?? true) === false);
ok('import de n\'importe quoi refusé', (Rpc::call($tk, 'backupImport', [base64_encode('pas un zip')])['ok'] ?? true) === false);
// validateur SQL : instructions hostiles
$base = "SET NAMES utf8mb4;\nDROP TABLE IF EXISTS `siraj_x`;\nCREATE TABLE `siraj_x` (`a` int) ENGINE=InnoDB;\nINSERT INTO `siraj_x` VALUES (1,'a\\'b','c''d',NULL,-2.5),(2,'é\\n',NULL,3,4);\n";
ok('validateur : sauvegarde normale acceptée', count(Backup::instructions($base)) === 4);
$hostiles = ["DROP DATABASE siraj_test;", "DROP TABLE IF EXISTS `autre_appli`;", "DROP TABLE IF EXISTS `siraj_cache`;", "INSERT INTO `siraj_x` VALUES (1); DROP TABLE `siraj_clients`;", "INSERT INTO `siraj_x` VALUES (1),(SLEEP(9));",
  "INSERT INTO `siraj_x` VALUES ('a'); DELETE FROM `siraj_users`;", "CREATE TABLE `siraj_x` (`a` int); DROP TABLE `siraj_users`;", "CREATE TABLE `autre_appli` (`a` int);", "GRANT ALL ON *.* TO 'x'@'%';", "UPDATE `siraj_users` SET role='owner';", "INSERT INTO `siraj_cache` VALUES ('a','b',1);", "SELECT LOAD_FILE('/etc/passwd');", "INSERT INTO `siraj_x` VALUES (1,2"];
$bad = []; foreach ($hostiles as $h) if (refus(fn() => Backup::instructions($base . $h . "\n")) === null) $bad[] = $h;
ok('validateur : toutes les instructions hostiles refusées', !$bad, $bad);
// valeurs : guillemet échappé en fin de chaîne
ok('validateur de valeurs : chaînes à apostrophes et antislashs', Backup::valeursValides("(1,'a\\\\'),(2,'b')") && !Backup::valeursValides("(1,'a\\'),(2,'b')"));
// sauvegarde d'UNE école : son nom dans le fichier et dans le manifeste, ses tables et ses fichiers seulement
foreach (Backup::liste() as $bk) @unlink($rep . '/sauvegardes/' . $bk['nom']);
$c = Rpc::call($tk, 'backupCreate', ['ZED']); $nomE = $c['data']['nom'] ?? '';
ok('sauvegarde d\'une école : nom de l\'école dans le fichier', preg_match('/^siraj-zed-\d{8}-\d{6}-manuel\.zip$/', $nomE) === 1, $c);
$z = new ZipArchive(); $z->open($rep . '/sauvegardes/' . $nomE); $mf = json_decode((string)$z->getFromName('manifest.json'), true); $sqlE = (string)$z->getFromName('database.sql');
$nomsE = []; for ($i = 0; $i < $z->numFiles; $i++) $nomsE[] = $z->getNameIndex($i); $z->close();
ok('manifeste : portée et nom de l\'école', ($mf['scope'] ?? '') === 'ecole' && ($mf['ecole']['code'] ?? '') === 'ZED' && ($mf['ecole']['nom'] ?? '') === 'École Zed', $mf);
ok('contenu : tables de l\'école seulement (ni annuaire ni autres écoles)', str_contains($sqlE, '`siraj_c_zed_users`') && !str_contains($sqlE, '`siraj_clients`') && !str_contains($sqlE, '`siraj_props`') && !str_contains($sqlE, 'autre_appli'));
ok('fichiers de l\'école', in_array('fichiers/ZED/abc123', $nomsE, true));
$ls = Rpc::call($tk, 'backupState', [])['data']; $e0 = array_values(array_filter($ls['liste'], fn($x) => $x['nom'] === $nomE))[0] ?? [];
ok('liste éditeur : école et nom lisibles', ($e0['ecole'] ?? '') === 'ZED' && ($e0['ecole_nom'] ?? '') === 'École Zed' && count($ls['ecoles']) === 1 && $ls['jours'] === 30, $ls);
ok('école inconnue refusée', (Rpc::call($tk, 'backupCreate', ['NOPE'])['ok'] ?? true) === false);
// restauration d'une seule école : abîmer l'école ET l'annuaire, seule l'école revient
Rpc::call($tk, 'ecoleUpdate', ['ZED', ['nom' => 'NOM ABIMÉ']]); file_put_contents($rep . '/fichiers/ZED/abc123', 'abîmé'); $pdo->exec('DROP TABLE `siraj_c_zed_eleves`');
$r = Rpc::call($tk, 'backupRestore', [$nomE, 'RESTAURER']); ok('restauration d\'une école réussie', !empty($r['ok']), $r);
Store::reset(); ok('annuaire jamais touché par la restauration d\'une école', Tenants::find('ZED')['nom'] === 'NOM ABIMÉ');
ok('fichier de l\'école restauré', file_get_contents($rep . '/fichiers/ZED/abc123') === 'contenu du cours');
ok('sauvegarde avant restauration faite pour cette école', count(array_filter(Backup::liste('ZED'), fn($x) => $x['type'] === 'avant-restauration')) === 1);
Rpc::call($tk, 'ecoleUpdate', ['ZED', ['nom' => 'École Zed']]);
// un fichier d'école piégé (tables d'une autre école) est refusé avant toute écriture
$pj = $rep . '/sauvegardes/siraj-zed-20200101-000000-import.zip'; copy($rep . '/sauvegardes/' . $nomE, $pj);
$z = new ZipArchive(); $z->open($pj); $z->addFromString('database.sql', "SET NAMES utf8mb4;\nDROP TABLE IF EXISTS `siraj_clients`;\n"); $z->close();
$avant = (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn();
ok('sauvegarde d\'école visant l\'annuaire : refusée', (Rpc::call($tk, 'backupRestore', ['siraj-zed-20200101-000000-import.zip', 'RESTAURER'])['ok'] ?? true) === false && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn() === $avant);
@unlink($pj);
// réglage de la durée de conservation
ok('durée réglable (7 jours)', (Rpc::call($tk, 'backupSettings', [7])['data']['jours'] ?? 0) === 7 && Backup::jours() === 7);
ok('durée hors limites refusée', (Rpc::call($tk, 'backupSettings', [2])['ok'] ?? true) === false && (Rpc::call($tk, 'backupSettings', [9999])['ok'] ?? true) === false && Backup::jours() === 7);
Backup::reglerJours(30);
// direction : onglet de son école (liste, création, téléchargement, suppression des siennes ; jamais celles d'une autre école)
Rpc::call($tk, 'ecoleCreate', [['code' => 'YOD', 'nom' => 'École Yod', 'admin_email' => 'dir@yod.dz', 'admin_password' => 'secret2', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]);
$zd = Rpc::call(null, 'login', ['dir@zed.dz', 'secret2', 'ZED', false]);
$r = Rpc::call($tk, 'ecoleCreate', [['code' => 'ZEE', 'nom' => 'École Zee', 'admin_email' => 'dir@zee.dz', 'admin_password' => 'secret3', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]);
$dz = Rpc::call(null, 'login', ['dir@zee.dz', 'secret3', 'ZEE', false])['data']['token'] ?? null; $dy = Rpc::call(null, 'login', ['dir@yod.dz', 'secret2', 'YOD', false])['data']['token'] ?? null;
foreach ([$dz, $dy] as $t) if ($t) Rpc::call($t, 'cguAccept', []);
ok('directions connectées', $dz && $dy);
$etZ = Rpc::call($dz, 'schoolBackupState', []); ok('la direction voit l\'état de sa sauvegarde', !empty($etZ['ok']) && $etZ['data']['liste'] === [] && $etZ['data']['jours'] === 30 && $etZ['data']['max_manuelles'] === 20 && !isset($etZ['data']['ecoles']), $etZ);
$cz = Rpc::call($dz, 'schoolBackupCreate', []); ok('la direction crée une sauvegarde de son école', !empty($cz['ok']) && preg_match('/^siraj-zee-/', $cz['data']['nom'] ?? '') === 1 && count($cz['data']['liste']) === 1, $cz);
$cy = Rpc::call($dy, 'schoolBackupCreate', []); $nomY = $cy['data']['nom'] ?? '';
$dl = Rpc::call($dz, 'schoolBackupDownload', [$cz['data']['nom']]); ok('la direction télécharge la sienne', !empty($dl['ok']) && strlen($dl['data']['base64'] ?? '') > 100);
ok('mais jamais celle d\'une autre école', (Rpc::call($dz, 'schoolBackupDownload', [$nomY])['ok'] ?? true) === false && (Rpc::call($dz, 'schoolBackupDownload', [$nomE])['ok'] ?? true) === false && (Rpc::call($dz, 'schoolBackupDownload', ['siraj-' . '20260101-000000-manuel.zip'])['ok'] ?? true) === false);
ok('ni la supprimer', (Rpc::call($dz, 'schoolBackupDelete', [$nomY])['ok'] ?? true) === false && is_file($rep . '/sauvegardes/' . $nomY));
ok('ni la voir dans sa liste', array_filter(Rpc::call($dz, 'schoolBackupState', [])['data']['liste'], fn($x) => $x['ecole'] !== 'ZEE') === []);
ok('la direction ne restaure ni ne règle ni ne touche aux sauvegardes générales', (Rpc::call($dz, 'backupRestore', [$cz['data']['nom'], 'RESTAURER'])['ok'] ?? true) === false && (Rpc::call($dz, 'backupState', [])['ok'] ?? true) === false && (Rpc::call($dz, 'backupSettings', [5])['ok'] ?? true) === false && (Rpc::call($dz, 'backupCreate', ['ZEE'])['ok'] ?? true) === false);
$tp = Rpc::call($dz, 'userCreate', [['role' => 'prof', 'nom' => 'P', 'email' => 'p@zee.dz', 'mode_paie' => 'seance', 'taux' => 1]]); $pt = Rpc::call(null, 'login', ['p@zee.dz', $tp['data']['password'] ?? 'x', 'ZEE', false])['data']['token'] ?? null;
ok('un professeur n\'a aucun accès aux sauvegardes', !$pt || (Rpc::call($pt, 'schoolBackupState', [])['ok'] ?? true) === false);
$sup = Rpc::call($dz, 'schoolBackupDelete', [$cz['data']['nom']]); ok('la direction supprime une sauvegarde manuelle de son école', !empty($sup['ok']) && $sup['data']['liste'] === []);
// limite de sauvegardes manuelles pour la direction
for ($k = 0; $k < 20; $k++) Rpc::call($dz, 'schoolBackupCreate', []);   // 20 d'un coup dans la même seconde : noms numérotés par la boucle de création
ok('limite de 20 sauvegardes manuelles par école', count(Backup::liste('ZEE')) === 20 && (Rpc::call($dz, 'schoolBackupCreate', [])['ok'] ?? true) === false);
// automatique : l'ensemble + une par école, une par jour, conservation par durée
foreach (Backup::liste() as $bk) @unlink($rep . '/sauvegardes/' . $bk['nom']);
$a = Backup::automatique(); $codes = array_map(fn($x) => preg_match('/^siraj-([a-z]+)-/', $x, $m) ? $m[1] : '', $a); sort($codes);
ok('automatique : une pour l\'ensemble et une par école (nom dans le fichier)', count($a) === 4 && $codes === ['', 'yod', 'zed', 'zee'] && !array_filter($a, fn($x) => !str_contains($x, '-auto.zip')), $a);
ok('pas de seconde sauvegarde dans la journée', Backup::automatique() === []);
$modele = $a[0]; $gl = array_values(array_filter($a, fn($x) => preg_match('/^siraj-\d{8}-/', $x)))[0];
for ($k = 0; $k < 40; $k++) { $f = $rep . '/sauvegardes/siraj-2026' . sprintf('%02d%02d', 1 + intdiv($k, 28), 1 + $k % 28) . '-100000-auto.zip'; copy($rep . '/sauvegardes/' . $gl, $f); touch($f, time() - 86400 * (2 + $k)); }
Backup::purger(); $reste = array_filter(Backup::liste(), fn($x) => $x['type'] === 'auto' && $x['ecole'] === '');
ok('purge : 30 jours gardés, le reste supprimé', max(array_map(fn($x) => (time() - strtotime($x['date'])) / 86400, $reste)) <= 30.5 && count($reste) >= 28 && count($reste) <= 32, count($reste));
Backup::reglerJours(5); Backup::purger(); $reste = array_filter(Backup::liste(), fn($x) => $x['type'] === 'auto' && $x['ecole'] === '');
ok('durée réglée à 5 jours : on en garde 5 (et toujours au moins 3)', count($reste) >= 3 && count($reste) <= 6, count($reste));
$zed = Backup::liste('ZED')[0]['nom']; $glM = $rep . '/sauvegardes/siraj-20250101-100000-manuel.zip'; copy($rep . '/sauvegardes/' . $gl, $glM); touch($glM, time() - 86400 * 400);
for ($k = 0; $k < 5; $k++) { foreach (['manuel', 'avant-restauration', 'import'] as $ty) { $f = $rep . '/sauvegardes/siraj-zed-2025010' . ($k + 1) . '-1000' . sprintf('%02d', $k) . '-' . $ty . '.zip'; copy($rep . '/sauvegardes/' . $zed, $f); touch($f, time() - 86400 * (100 + $k)); } }
Backup::reglerJours(30); Backup::purger(); $zl = Backup::liste('ZED');
$vieux = array_filter($zl, fn($x) => $x['type'] !== 'import' && time() - strtotime($x['date']) > 31 * 86400);
ok('école : manuelles et « avant restauration » anciennes effacées après la durée réglée (3 plus récentes gardées, importées jamais)', count($vieux) <= 2 && count(array_filter($zl, fn($x) => $x['type'] === 'import')) === 5 && count($zl) === 8, array_map(fn($x) => $x['type'], $zl));
ok('ensemble : une manuelle de l\'éditeur n\'est jamais effacée seule', is_file($glM));
@unlink($glM);
ok('les sauvegardes des écoles ne sont pas mélangées à la purge', count(Backup::liste('YOD')) === 1 && count(array_filter(Backup::liste('ZED'), fn($x) => $x['ecole'] !== 'ZED')) === 0);
foreach (Backup::liste() as $bk) @unlink($rep . '/sauvegardes/' . $bk['nom']); $pdo->exec('DROP TABLE `autre_appli`');
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
