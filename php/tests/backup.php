<?php
// Sauvegardes : création, import, restauration validée, tâche quotidienne : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/backup.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function zipClair(string $p): string { $t = tempnam(sys_get_temp_dir(), 'zc'); file_put_contents($t, Backup::lire($p)); return $t; }   // les fichiers stockés sont chiffrés
/** Remplace database.sql d'un zip EN CLAIR (et l'empreinte du manifeste, pour tester la liste blanche et non l'empreinte). */
function piegeSql(string $zipClair, string $sql, bool $empreinte = true): void { $z = new ZipArchive(); $z->open($zipClair); $z->addFromString('database.sql', $sql); if ($empreinte) { $m = json_decode((string)$z->getFromName('manifest.json'), true); $m['sha256'] = hash('sha256', $sql); $z->addFromString('manifest.json', json_encode($m)); } $z->close(); }
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE))) . "\n"; if (!$c) $ko++; }
function msg2(array $r): string { return ($r['ok'] ?? false) ? '' : (string)($r['error'] ?? ''); }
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
$nom = $c['data']['nom'] ?? ''; $z = new ZipArchive(); $z->open(zipClair($rep . '/sauvegardes/' . $nom));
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
$z = new ZipArchive(); $z->open(zipClair($rep . '/sauvegardes/' . $nomE)); $mf = json_decode((string)$z->getFromName('manifest.json'), true); $sqlE = (string)$z->getFromName('database.sql');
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
$pj = $rep . '/sauvegardes/siraj-zed-20200101-000000-import.zip'; copy(zipClair($rep . '/sauvegardes/' . $nomE), $pj);
piegeSql($pj, "SET NAMES utf8mb4;\nDROP TABLE IF EXISTS `siraj_clients`;\n");
$avant = (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn();
ok('sauvegarde d\'école visant l\'annuaire : refusée', (Rpc::call($tk, 'backupRestore', ['siraj-zed-20200101-000000-import.zip', 'RESTAURER'])['ok'] ?? true) === false && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn() === $avant);
@unlink($pj);
// réglage de la durée de conservation
ok('durée réglable (7 jours)', (Rpc::call($tk, 'backupSettings', [7])['data']['jours'] ?? 0) === 7 && Backup::jours() === 7);
ok('durée hors limites refusée', (Rpc::call($tk, 'backupSettings', [2])['ok'] ?? true) === false && (Rpc::call($tk, 'backupSettings', [9999])['ok'] ?? true) === false && Backup::jours() === 7);
Backup::reglerJours(30);
// ===== direction : UNE sauvegarde de nuit pour tout le monde ; la direction la voit en lecture seule, télécharge, importe, restaure, efface =====
foreach (Backup::liste() as $bk) @unlink($rep . '/sauvegardes/' . $bk['nom']);
Rpc::call($tk, 'ecoleCreate', [['code' => 'YOD', 'nom' => 'École Yod', 'admin_email' => 'dir@yod.dz', 'admin_password' => 'secret2', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]);
Rpc::call($tk, 'ecoleCreate', [['code' => 'ZEE', 'nom' => 'École Zee', 'admin_email' => 'dir@zee.dz', 'admin_password' => 'secret3', 'statut' => 'actif', 'plan' => 'annuel', 'fin_licence' => '2027-06-30']]);
$dz = Rpc::call(null, 'login', ['dir@zee.dz', 'secret3', 'ZEE', false])['data']['token'] ?? null; $dy = Rpc::call(null, 'login', ['dir@yod.dz', 'secret2', 'YOD', false])['data']['token'] ?? null;
foreach ([$dz, $dy] as $t) if ($t) Rpc::call($t, 'cguAccept', []);
ok('directions connectées', $dz && $dy);
// contenu à retrouver : un élève et un fichier chez ZEE, un élève et un fichier chez YOD
@mkdir($rep . '/fichiers/ZEE', 0775, true); @mkdir($rep . '/fichiers/YOD', 0775, true); file_put_contents($rep . '/fichiers/ZEE/cours', 'zee'); file_put_contents($rep . '/fichiers/YOD/cours', 'yod');
$ez = Rpc::call($dz, 'eleveSave', [['prenom' => 'Alice', 'nom' => 'Zee', 'parent_nom' => 'Parent Zee', 'parent_email' => 'p@zee.dz', 'niveau' => '3AM']]); $ey = Rpc::call($dy, 'eleveSave', [['prenom' => 'Yacine', 'nom' => 'Yod', 'parent_nom' => 'Parent Yod', 'parent_email' => 'p@yod.dz', 'niveau' => '3AM']]);
ok('élèves créés', !empty($ez['ok']) && !empty($ey['ok']));
$vide = Rpc::call($dz, 'schoolBackupState', []); ok('avant la première nuit : liste vide, durée réglée visible', !empty($vide['ok']) && $vide['data']['liste'] === [] && $vide['data']['age_heures'] === null && $vide['data']['jours'] === 30, $vide);
$mn = Rpc::call($dz, 'schoolBackupCreate', []); ok('la direction peut faire une sauvegarde manuelle de SON école', !empty($mn['ok']) && preg_match('/^siraj-zee-\d{8}-\d{6}-manuel\.zip$/', $mn['data']['nom'] ?? '') === 1 && count(array_filter($mn['data']['liste'], fn($x) => $x['type'] === 'manuel')) === 1, $mn);
$mz = zipClair($rep . '/sauvegardes/' . ($mn['data']['nom'] ?? 'x')); $zz = new ZipArchive(); $zz->open($mz); $mfm = json_decode((string)$zz->getFromName('manifest.json'), true); $sqm = (string)$zz->getFromName('database.sql'); $zz->close();
ok('manuelle de l\'école : portée école, SHA-256 du contenu et schéma au manifeste, aucune autre école', ($mfm['scope'] ?? '') === 'ecole' && ($mfm['sha256'] ?? '') === hash('sha256', $sqm) && ($mfm['schema'] ?? 0) === 1 && !str_contains($sqm, '`siraj_c_yod_') && !str_contains($sqm, '`siraj_clients`'), $mfm);
$brut = (string)file_get_contents($rep . '/sauvegardes/' . ($mn['data']['nom'] ?? 'x'));
ok('chiffrée au repos : le fichier stocké n\'est pas un zip lisible et ne contient aucune donnée en clair', substr($brut, 0, 4) === 'SJB1' && substr($brut, 0, 2) !== 'PK' && !str_contains($brut, 'siraj_c_zee') && !str_contains($brut, 'Alice'));
$alt = $brut; $alt[100] = $alt[100] === 'a' ? 'b' : 'a'; $fa = $rep . '/sauvegardes/siraj-zee-20260101-000000-import.zip'; file_put_contents($fa, $alt);
ok('fichier altéré (un octet changé) : lecture refusée', refus(fn() => Backup::lire($fa)) !== null); @unlink($fa);
ok('la direction ne peut créer que 5 sauvegardes manuelles', (function () use ($dz) { for ($i = 0; $i < 6; $i++) $r = Rpc::call($dz, 'schoolBackupCreate', []); return empty($r['ok']) && str_contains((string)($r['error'] ?? ''), 'Limite de 5'); })());
foreach (Backup::liste('ZEE') as $bz) if ($bz['type'] === 'manuel') Backup::supprimer($bz['nom'], 'ZEE');
$nuit = Backup::creer('auto');   // ancienne nuit « toutes écoles » (avant l'alignement sur la règle commune) : toujours lisible par la direction
ok('ancienne nuit : fichier global', preg_match('/^siraj-\d{8}-\d{6}-auto\.zip$/', $nuit) === 1, $nuit);
$st = Rpc::call($dz, 'schoolBackupState', [])['data']; ok('la direction voit la nuit (lecture seule) sans taille ni contenu', count($st['liste']) === 1 && $st['liste'][0]['type'] === 'nuit' && $st['liste'][0]['nom'] === $nuit && $st['age_heures'] === 0 && !isset($st['ecoles']), $st);
// téléchargement : extraction de SON école seulement
$dl = Rpc::call($dz, 'schoolBackupDownload', [$nuit]); ok('téléchargement d\'une nuit', !empty($dl['ok']) && preg_match('/^siraj-zee-\d{8}-\d{6}-nuit\.zip$/', $dl['data']['nom'] ?? '') === 1, $dl);
$tmpz = tempnam(sys_get_temp_dir(), 'zz'); file_put_contents($tmpz, base64_decode($dl['data']['base64'])); $z = new ZipArchive(); $z->open($tmpz);
$sqlZ = (string)$z->getFromName('database.sql'); $mfz = json_decode((string)$z->getFromName('manifest.json'), true); $nz = []; for ($i = 0; $i < $z->numFiles; $i++) $nz[] = $z->getNameIndex($i); $z->close();
ok('extrait : données de ZEE seulement (ni ZED, ni YOD, ni annuaire, ni licences)', str_contains($sqlZ, '`siraj_c_zee_eleves`') && str_contains($sqlZ, 'Zee') && !str_contains($sqlZ, '`siraj_c_yod_') && !str_contains($sqlZ, '`siraj_c_zed_') && !str_contains($sqlZ, '`siraj_clients`') && !str_contains($sqlZ, 'Yod'));
ok('extrait : fichiers de ZEE seulement', in_array('fichiers/ZEE/cours', $nz, true) && !array_filter($nz, fn($x) => str_contains($x, 'YOD') || str_contains($x, 'ZED')), $nz);
ok('extrait : manifeste de l\'école', ($mfz['scope'] ?? '') === 'ecole' && ($mfz['ecole']['code'] ?? '') === 'ZEE' && ($mfz['extrait_de'] ?? '') === $nuit);
ok('télécharger un nom piégé ou une autre sauvegarde refusé', (Rpc::call($dz, 'schoolBackupDownload', ['../x.zip'])['ok'] ?? true) === false && (Rpc::call($dz, 'schoolBackupDownload', ['siraj-20260101-000000-manuel.zip'])['ok'] ?? true) === false);
// on abîme ZEE, puis on restaure depuis la nuit
Rpc::call($dz, 'eleveSave', [['prenom' => 'Bob', 'nom' => 'Nouveau', 'parent_nom' => 'Parent Bob', 'parent_email' => 'b@zee.dz', 'niveau' => '3AM']]); file_put_contents($rep . '/fichiers/ZEE/cours', 'abîmé'); file_put_contents($rep . '/fichiers/ZEE/ajout', 'x');
ok('sans confirmation : refusé', (Rpc::call($dz, 'schoolBackupRestore', [$nuit, 'oui'])['ok'] ?? true) === false);
$yodAvant = (string)$pdo->query('SELECT MD5(GROUP_CONCAT(nom ORDER BY seq)) FROM `siraj_c_yod_eleves`')->fetchColumn();
$r = Rpc::call($dz, 'schoolBackupRestore', [$nuit, 'École Zee']); ok('restauration d\'une nuit par la direction', !empty($r['ok']) && !empty($r['data']['secours']), $r);
$nb = (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_zee_eleves`')->fetchColumn();
ok('ZEE est revenue à l\'état de la nuit (1 élève, fichier d\'origine, fichier ajouté retiré)', $nb === 1 && file_get_contents($rep . '/fichiers/ZEE/cours') === 'zee' && !is_file($rep . '/fichiers/ZEE/ajout'), $nb);
ok('YOD et l\'annuaire n\'ont pas bougé', (string)$pdo->query('SELECT MD5(GROUP_CONCAT(nom ORDER BY seq)) FROM `siraj_c_yod_eleves`')->fetchColumn() === $yodAvant && file_get_contents($rep . '/fichiers/YOD/cours') === 'yod');
$dz2 = Rpc::call(null, 'login', ['dir@zee.dz', 'secret3', 'ZEE', false])['data']['token'] ?? null; if ($dz2) Rpc::call($dz2, 'cguAccept', []); $dz = $dz2 ?: $dz;
$st = Rpc::call($dz, 'schoolBackupState', [])['data']; $sec = array_values(array_filter($st['liste'], fn($x) => $x['type'] === 'avant-restauration'));
ok('copie de sécurité « avant restauration » visible et téléchargeable par la direction', count($sec) === 1 && !empty(Rpc::call($dz, 'schoolBackupDownload', [$sec[0]['nom']])['ok']));
// import d'un fichier téléchargé
$imp = Rpc::call($dz, 'schoolBackupImport', [$dl['data']['base64']]); ok('import d\'un fichier de son école', !empty($imp['ok']) && count(array_filter($imp['data']['liste'], fn($x) => $x['type'] === 'import')) === 1, $imp);
$dly = Rpc::call($dy, 'schoolBackupDownload', [$nuit])['data']['base64'];
ok('import d\'un fichier d\'une AUTRE école refusé', msg2(Rpc::call($dz, 'schoolBackupImport', [$dly])) === "Ce fichier n'est pas une sauvegarde de votre école");
ok('import d\'une sauvegarde générale ou d\'un texte quelconque refusé', (Rpc::call($dz, 'schoolBackupImport', [base64_encode(file_get_contents($rep . '/sauvegardes/' . $nuit))])['ok'] ?? true) === false && (Rpc::call($dz, 'schoolBackupImport', [base64_encode('pas un zip')])['ok'] ?? true) === false);
$nomImp = array_values(array_filter($imp['data']['liste'], fn($x) => $x['type'] === 'import'))[0]['nom'];
ok('un fichier importé peut être restauré', !empty(Rpc::call($dz, 'schoolBackupRestore', [$nomImp, 'École Zee'])['ok']));
// fichier importé piégé : sauvegarde d'école dont le SQL vise l'annuaire (refusé avant toute écriture)
$piege = $rep . '/piege.zip'; copy($tmpz, $piege); piegeSql($piege, "SET NAMES utf8mb4;\nDROP TABLE IF EXISTS `siraj_clients`;\n");
$cl = (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn(); $ip = Rpc::call($dz, 'schoolBackupImport', [base64_encode(file_get_contents($piege))]); $np = array_values(array_filter($ip['data']['liste'] ?? [], fn($x) => $x['type'] === 'import' && $x['nom'] !== $nomImp))[0]['nom'] ?? '';
ok('fichier piégé importé puis restauré : refusé, annuaire intact', $np !== '' && (Rpc::call($dz, 'schoolBackupRestore', [$np, 'École Zee'])['ok'] ?? true) === false && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_clients`')->fetchColumn() === $cl);
ok('suppression d\'un fichier importé', !empty(Rpc::call($dz, 'schoolBackupDelete', [$np])['ok']) && !is_file($rep . '/sauvegardes/' . $np));
ok('mais jamais la nuit ni les fichiers d\'une autre école', (Rpc::call($dz, 'schoolBackupDelete', [$nuit])['ok'] ?? true) === false && is_file($rep . '/sauvegardes/' . $nuit));
$yimp = Rpc::call($dy, 'schoolBackupImport', [$dly])['data']['nom'] ?? ''; ok('école voisine : import fait', $yimp !== '');
ok('ZEE ne peut ni télécharger, ni restaurer, ni supprimer le fichier de YOD', (Rpc::call($dz, 'schoolBackupDownload', [$yimp])['ok'] ?? true) === false && (Rpc::call($dz, 'schoolBackupRestore', [$yimp, 'École Zee'])['ok'] ?? true) === false && (Rpc::call($dz, 'schoolBackupDelete', [$yimp])['ok'] ?? true) === false && is_file($rep . '/sauvegardes/' . $yimp));
ok('ZEE ne voit pas les fichiers de YOD dans sa liste', !array_filter(Rpc::call($dz, 'schoolBackupState', [])['data']['liste'], fn($x) => $x['nom'] === $yimp));
// effacement complet
$tp = Rpc::call($dz, 'userCreate', [['role' => 'prof', 'nom' => 'Prof Zee', 'email' => 'p@zee.dz', 'mode_paie' => 'seance', 'taux' => 100]]); $okp = !empty($tp['ok']);
Rpc::call($dz, 'paramsSet', [['ville' => 'Alger']]);
ok('sans le mot EFFACER : refusé', (Rpc::call($dz, 'schoolBackupWipe', ['non'])['ok'] ?? true) === false && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_zee_eleves`')->fetchColumn() === 1);
$w = Rpc::call($dz, 'schoolBackupWipe', ['EFFACER']); ok('effacement complet des données de l\'école', !empty($w['ok']) && !empty($w['data']['secours']), $w);
ok('élèves, fichiers et comptes non-direction effacés', (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_zee_eleves`')->fetchColumn() === 0 && !is_file($rep . '/fichiers/ZEE/cours') && (int)$pdo->query("SELECT COUNT(*) FROM `siraj_c_zee_users` WHERE role<>'admin'")->fetchColumn() === 0);
ok('compte de la direction, réglages et catalogue conservés', (int)$pdo->query("SELECT COUNT(*) FROM `siraj_c_zee_users` WHERE role='admin'")->fetchColumn() === 1 && (int)$pdo->query("SELECT COUNT(*) FROM `siraj_c_zee_params` WHERE valeur='Alger'")->fetchColumn() >= 1 && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_zee_niveaux`')->fetchColumn() > 0);
ok('la direction reste connectée et YOD n\'a pas bougé', !empty(Rpc::call($dz, 'schoolBackupState', [])['ok']) && file_get_contents($rep . '/fichiers/YOD/cours') === 'yod' && (string)$pdo->query('SELECT MD5(GROUP_CONCAT(nom ORDER BY seq)) FROM `siraj_c_yod_eleves`')->fetchColumn() === $yodAvant);
$cs = array_values(array_filter(Rpc::call($dz, 'schoolBackupState', [])['data']['liste'], fn($x) => $x['type'] === 'avant-effacement'));
ok('copie de sécurité « avant effacement » conservée', count($cs) === 1);
$rr = Rpc::call($dz, 'schoolBackupRestore', [$cs[0]['nom'], 'École Zee']); ok('on peut revenir en arrière depuis la copie de sécurité', !empty($rr['ok']) && (int)$pdo->query('SELECT COUNT(*) FROM `siraj_c_zee_eleves`')->fetchColumn() === 1, $rr);
// droits
$tpw = Rpc::call(null, 'login', ['p@zee.dz', $tp['data']['password'] ?? 'x', 'ZEE', false])['data']['token'] ?? null;
ok('un professeur n\'a aucun accès aux sauvegardes', !$tpw || (Rpc::call($tpw, 'schoolBackupState', [])['ok'] ?? true) === false);
ok('la direction n\'accède pas aux sauvegardes générales', (Rpc::call($dz, 'backupState', [])['ok'] ?? true) === false && (Rpc::call($dz, 'backupRestore', [$nuit, 'RESTAURER'])['ok'] ?? true) === false && (Rpc::call($dz, 'backupSettings', [5])['ok'] ?? true) === false && (Rpc::call($dz, 'backupCreate', ['ZEE'])['ok'] ?? true) === false);
// licence expirée (lecture seule) : on voit et on télécharge, mais ni restauration ni effacement ni import
Rpc::call($tk, 'ecoleUpdate', ['ZEE', ['fin_licence' => '2026-10-10']]); Store::reset();
$dz3 = Rpc::call(null, 'login', ['dir@zee.dz', 'secret3', 'ZEE', false])['data']['token'] ?? null;
ok('licence expirée (grâce) : liste et téléchargement permis', $dz3 && !empty(Rpc::call($dz3, 'schoolBackupState', [])['ok']) && !empty(Rpc::call($dz3, 'schoolBackupDownload', [$nuit])['ok']));
ok('licence expirée (grâce) : restauration, effacement, import refusés', $dz3 && (Rpc::call($dz3, 'schoolBackupRestore', [$nuit, 'École Zee'])['code'] ?? '') === 'LECTURE_SEULE' && (Rpc::call($dz3, 'schoolBackupWipe', ['EFFACER'])['code'] ?? '') === 'LECTURE_SEULE' && (Rpc::call($dz3, 'schoolBackupImport', [$dl['data']['base64']])['code'] ?? '') === 'LECTURE_SEULE');
Rpc::call($tk, 'ecoleUpdate', ['ZEE', ['fin_licence' => '2027-06-30']]);
// conservation (règle commune des applications multisites) : 7 quotidiennes + la dernière de chaque mois (12 mois) ; manuelles et importées selon la durée réglée ; « avant » au moins 30 jours
$modele = $rep . '/sauvegardes/' . $nuit; $auto = [];
foreach (glob($rep . '/sauvegardes/siraj-*') as $x) if ((str_contains($x, '-auto.zip') || str_ends_with($x, '-auto.zip.meta')) && !str_contains($x, $nuit)) @unlink($x);
for ($k = 0; $k < 60; $k++) { $ts = time() - 86400 * (2 + $k); $f = $rep . '/sauvegardes/siraj-' . gmdate('Ymd', $ts) . '-230000-auto.zip'; copy($modele, $f); touch($f, $ts); $auto[basename($f)] = $ts; }
$glM = $rep . '/sauvegardes/siraj-20250101-100000-manuel.zip'; copy($modele, $glM); touch($glM, time() - 86400 * 400);
$glA = $rep . '/sauvegardes/siraj-20260101-100000-avant-restauration.zip'; copy($modele, $glA); touch($glA, time() - 86400 * 20);
$glB = $rep . '/sauvegardes/siraj-20250202-100000-avant-effacement.zip'; copy($modele, $glB); touch($glB, time() - 86400 * 45);
foreach (Backup::liste('ZEE') as $b) touch($rep . '/sauvegardes/' . $b['nom'], time() - 86400 * 40);
Backup::reglerJours(30);
$avant = array_values(array_filter(Backup::liste(), fn($x) => $x['type'] === 'auto' && $x['ecole'] === '')); $att = []; $jj = []; $mm = [];
usort($avant, fn($a, $b) => [$b['date'], $b['nom']] <=> [$a['date'], $a['nom']]);
foreach ($avant as $b) { $j = gmdate('Y-m-d', strtotime($b['date']) + 3600); $m = substr($j, 0, 7); if (!isset($jj[$j]) && count($jj) < 7) { $jj[$j] = 1; $att[$b['nom']] = 1; continue; } if (!isset($mm[$m]) && $b['date'] >= gmdate('Y-m-d\TH:i:s\Z', time() - 366 * 86400)) { $mm[$m] = 1; $att[$b['nom']] = 1; } }   // règle commune : 7 quotidiennes, puis la dernière de chaque mois (366 jours)
$ent = Backup::entrees(); $gardes = []; foreach ($ent as $e) if ($e['garde']) $gardes[$e['id']] = $e['garde'];
ok('rotation : « garde » annoncé par l\'API = quotidiennes + mensuelles attendues', count($gardes) === count($att) && !array_diff_key($att, $gardes), [count($gardes), count($att)]);
Backup::purger(); $nuits = array_filter(Backup::liste(), fn($x) => $x['type'] === 'auto' && $x['ecole'] === ''); $rest = array_column($nuits, 'nom');
ok('rotation : exactement les 7 dernières nuits + la dernière de chaque mois, le reste effacé', count($rest) === count($att) && !array_diff($rest, array_keys($att)) && count($rest) < 25, [count($rest), count($att)]);
ok('rotation : au plus 7 quotidiennes + 12 mensuelles', count(array_filter($ent, fn($e) => $e['garde'] === 'quotidienne')) === 7 && count(array_filter($ent, fn($e) => $e['garde'] === 'mensuelle')) <= 12);
ok('fichiers d\'école plus vieux que la durée : effacés (manuelles, copies de sécurité, importés)', Backup::liste('ZEE') === [] && count(Backup::liste('YOD')) === 1);
ok('manuelle de l\'éditeur plus vieille que la durée réglée : effacée (elle ne compte pas dans les 7)', !is_file($glM) && !is_file($glM . '.meta'));
ok('« avant restauration » : gardée 30 jours au moins (20 jours : gardée ; 45 jours : effacée)', is_file($glA) && !is_file($glB)); Backup::reglerJours(5); Backup::purger();
ok('« avant restauration » de 20 jours gardée même si la durée réglée est 5 jours', is_file($glA)); @unlink($glA); @unlink($glA . '.meta');
Backup::reglerJours(30);
foreach (Backup::liste() as $bk) @unlink($rep . '/sauvegardes/' . $bk['nom']);
$ecs = Backup::ecolesSauvegardables(); $fa = Backup::automatique();
ok('repli local : une sauvegarde automatique PAR école (comme la console avec « tous »), jamais la démonstration', count($fa) === count($ecs) && count($ecs) >= 2 && !array_filter($fa, fn($x) => str_contains($x, 'demo')), $fa);
ok('chaque fichier est de portée école, au nom de son école', !array_filter(Backup::liste(), fn($x) => $x['ecole'] === '' || $x['type'] !== 'auto'));
ok('repli local : aucune sauvegarde en plus si la console est passée il y a moins de 36 h', Backup::automatique() === []);
$zc = Backup::liste('ZEE')[0]; $mfz2 = Backup::inspecter($rep . '/sauvegardes/' . $zc['nom']);
ok('le fichier d\'une école ne contient que cette école', ($mfz2['scope'] ?? '') === 'ecole' && ($mfz2['ecole']['code'] ?? '') === 'ZEE');
// rotation par école : 20 nuits de ZEE ne font pas disparaître celles de YOD
$mod = $rep . '/sauvegardes/' . $zc['nom']; $modY = $rep . '/sauvegardes/' . Backup::liste('YOD')[0]['nom'];
for ($k = 1; $k <= 20; $k++) { $ts = time() - 86400 * $k; foreach ([['ZEE', $mod], ['YOD', $modY]] as [$cc, $mm0]) { $f = $rep . '/sauvegardes/siraj-' . strtolower($cc) . '-' . gmdate('Ymd', $ts) . '-230000-auto.zip'; copy($mm0, $f); copy($mm0 . '.meta', $f . '.meta'); touch($f, $ts); } }
Backup::purger();
$cz = count(array_filter(Backup::liste('ZEE'), fn($x) => $x['type'] === 'auto')); $cy = count(array_filter(Backup::liste('YOD'), fn($x) => $x['type'] === 'auto'));
ok('rotation par école : 7 quotidiennes (+ mensuelles anciennes) pour chacune, séparément', $cz >= 7 && $cz <= 10 && $cy >= 7 && $cy <= 10, [$cz, $cy]);
ok('rotation : l\'API annonce « garde » par fichier', count(array_filter(Backup::entrees(), fn($e) => $e['garde'] === 'quotidienne')) >= 14);
foreach (Backup::liste() as $bk) @unlink($rep . '/sauvegardes/' . $bk['nom']); $pdo->exec('DROP TABLE `autre_appli`');
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
