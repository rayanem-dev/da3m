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
// automatique : une par jour
foreach (Backup::liste() as $b) @unlink($rep . '/sauvegardes/' . $b['nom']);
$a = Backup::automatique(); ok('sauvegarde automatique créée', is_string($a) && str_contains($a, '-auto.zip'), $a); ok('pas de seconde sauvegarde dans la journée', Backup::automatique() === null);
for ($k = 0; $k < 18; $k++) { $f = $rep . '/sauvegardes/siraj-2026010' . ($k % 9 + 1) . '-1000' . sprintf('%02d', $k) . '-auto.zip'; copy($rep . '/sauvegardes/' . $a, $f); touch($f, time() - 86400 * (30 + $k)); }
Backup::purger(); ok('purge : 14 automatiques gardées', count(array_filter(Backup::liste(), fn($b) => $b['type'] === 'auto')) === 14);
// droits : seul l'éditeur
$dir = Rpc::call(null, 'login', ['dir@zed.dz', 'x', 'ZED', false]); ok('direction sans compte valide', empty($dir['ok']));
foreach (Backup::liste() as $b) @unlink($rep . '/sauvegardes/' . $b['nom']); $pdo->exec('DROP TABLE `autre_appli`');
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
