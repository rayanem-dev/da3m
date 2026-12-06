<?php
/**
 * Sauvegardes (éditeur seulement) : un fichier .zip = toutes les tables « siraj_* » de la base (database.sql) + les fichiers déposés
 * (fichiers/) + manifest.json. Dans data/sauvegardes/ (hors du site, bloqué au web). La base peut être partagée avec d'autres applications :
 * seules les tables dont le nom commence par le préfixe de Siraj sont sauvegardées ET restaurées. La table de cache (sessions, nonces) est exclue.
 * Restauration : tout est validé AVANT de toucher à la base, une sauvegarde « avant-restauration » est faite d'abord, une seule écriture à la fois.
 */
final class Backup {
    const FORMAT = 1; const JOURS_DEFAUT = 30; const MANUELLES_ECOLE = 20; const PAR_PASSAGE = 6;
    public static function racine(): string { return (string)Store::racine(); }
    public static function dossier(): string {
        $d = rtrim((string)conf('data_dir', SIRAJ_ROOT . '/data'), '/') . '/sauvegardes';
        if (!is_dir($d)) @mkdir($d, 0775, true);
        if (is_dir($d) && !is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n");
        return $d;
    }
    private static function fichiers(): string { return rtrim((string)conf('data_dir', SIRAJ_ROOT . '/data'), '/') . '/fichiers'; }
    public static function pret(): ?string {
        if (!class_exists('ZipArchive')) return 'zip';
        $d = self::dossier(); return (!is_dir($d) || !is_writable($d)) ? 'dossier' : null;
    }
    /** Nom d'un fichier : siraj-AAAAMMJJ-HHMMSS-type.zip (toutes les écoles) ou siraj-<école>-AAAAMMJJ-HHMMSS-type.zip (une école). */
    private static function analyser(string $n): ?array {
        return preg_match('/^siraj-(?:([a-z0-9]{1,24})-)?(\d{8})-(\d{6})-([a-z0-9-]{1,24})\.zip$/', $n, $m) ? ['ecole' => $m[1], 'type' => $m[4]] : null;
    }
    private static function nomValide(string $n): bool { return self::analyser($n) !== null; }
    private static function slug(string $code): string { return substr(strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code)), 0, 24) ?: 'ecole'; }
    /** Chemin d'un fichier ; avec $code, seulement s'il est bien une sauvegarde de CETTE école. */
    private static function chemin(string $n, ?string $code = null): ?string {
        if (!self::nomValide($n) || !is_file(self::dossier() . '/' . $n)) return null;
        $p = self::dossier() . '/' . $n;
        if ($code !== null) { $m = self::inspecter($p); if (!$m || (($m['ecole']['code'] ?? '') !== $code)) return null; }
        return $p;
    }
    private static function dossierFichiers(string $code): string { return preg_replace('/[^A-Za-z0-9_-]/', '', $code); }
    /** Noms complets des tables d'une école (préfixe de l'école + onglets propres à l'école). */
    public static function tablesEcole(string $prefixe): array {
        $out = [];
        foreach (array_keys(CFG()['TABLES']) as $n) { $n = strtolower($n); if (!in_array($n, Store::GLOBALES, true)) $out[] = self::racine() . $prefixe . $n; }
        $out[] = self::racine() . $prefixe . 'activite';
        return array_values(array_unique($out));
    }
    private static function tables(PDO $pdo, ?array $ecole = null): array {
        $r = self::racine(); $out = []; $permis = $ecole ? self::tablesEcole((string)$ecole['classeur_id']) : null;
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if ($permis !== null ? in_array($t, $permis, true) : (strpos($t, $r) === 0 && $t !== $r . 'cache')) $out[] = $t;
        }
        return $out;
    }
    private static function ecrireSql(PDO $pdo, $fh, ?array $ecole = null): array {
        $tables = self::tables($pdo, $ecole); $rows = 0;
        fwrite($fh, '-- Siraj ' . CFG()['VERSION'] . ' · ' . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($tables as $t) {
            $create = $pdo->query('SHOW CREATE TABLE `' . $t . '`')->fetch(PDO::FETCH_NUM)[1];
            fwrite($fh, 'DROP TABLE IF EXISTS `' . $t . "`;\n" . preg_replace('/[ \t]*[\r\n]+[ \t]*/', ' ', $create) . ";\n");
            $st = $pdo->query('SELECT * FROM `' . $t . '`', PDO::FETCH_NUM); $lot = [];
            while (($r = $st->fetch()) !== false) {
                $lot[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')'; $rows++;
                if (count($lot) >= 100) { fwrite($fh, 'INSERT INTO `' . $t . '` VALUES ' . implode(',', $lot) . ";\n"); $lot = []; }
            }
            if ($lot) fwrite($fh, 'INSERT INTO `' . $t . '` VALUES ' . implode(',', $lot) . ";\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        return [count($tables), $rows];
    }
    /** Crée une sauvegarde (toutes les écoles, ou une seule si $ecole = ligne de l'annuaire) ; renvoie son nom. */
    public static function creer(string $etiquette = 'manuel', ?array $ecole = null): string {
        if ($e = self::pret()) throw httpErr($e === 'zip' ? "L'extension ZIP de PHP est absente du serveur : demandez son activation à l'hébergeur" : 'Le dossier des sauvegardes est inaccessible en écriture');
        $etiquette = preg_replace('/[^a-z0-9-]/', '', strtolower($etiquette)) ?: 'manuel'; $pdo = Store::pdo();
        $tmp = tempnam(sys_get_temp_dir(), 'sirajsql'); $fh = fopen($tmp, 'wb'); [$nt, $nl] = self::ecrireSql($pdo, $fh, $ecole); fclose($fh);
        $sl = $ecole ? self::slug((string)$ecole['code']) . '-' : '';
        $ts = time(); while (is_file($f = self::dossier() . '/siraj-' . $sl . gmdate('Ymd-His', $ts) . '-' . $etiquette . '.zip')) $ts++;
        $z = new ZipArchive(); if ($z->open($f, ZipArchive::CREATE | ZipArchive::EXCL) !== true) { @unlink($tmp); throw httpErr('Sauvegarde impossible'); }
        $z->addFile($tmp, 'database.sql'); $nf = 0; $base = self::fichiers(); $ent = 'fichiers/';
        if ($ecole) { $ent .= self::dossierFichiers((string)$ecole['code']) . '/'; $base .= '/' . self::dossierFichiers((string)$ecole['code']); }
        if (is_dir($base)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $x) if ($x->isFile()) { $z->addFile($x->getPathname(), $ent . str_replace('\\', '/', substr($x->getPathname(), strlen($base) + 1))); $nf++; }
        $z->addFromString('manifest.json', json_encode(['app' => 'siraj', 'format' => self::FORMAT, 'version' => CFG()['VERSION'], 'created' => gmdate('c'), 'tables' => $nt, 'lignes' => $nl, 'fichiers' => $nf, 'scope' => $ecole ? 'ecole' : 'tout']
            + ($ecole ? ['ecole' => ['code' => (string)$ecole['code'], 'nom' => (string)$ecole['nom']]] : []), JSON_UNESCAPED_UNICODE));
        $ok = $z->close(); @unlink($tmp);
        if (!$ok || !is_file($f)) throw httpErr('Sauvegarde impossible');
        @chmod($f, 0640); return basename($f);
    }
    /** Liste (la plus récente d'abord) ; avec $code, seulement les sauvegardes de cette école. */
    public static function liste(?string $code = null): array {
        $out = [];
        foreach (glob(self::dossier() . '/siraj-*.zip') ?: [] as $f) {
            $n = basename($f); $a = self::analyser($n); if (!$a) continue;
            $e = ['code' => '', 'nom' => ''];
            if ($a['ecole'] !== '') { $m = self::inspecter($f); $e = ['code' => (string)($m['ecole']['code'] ?? ''), 'nom' => (string)($m['ecole']['nom'] ?? '')]; }
            if ($code !== null && $e['code'] !== $code) continue;
            $out[] = ['nom' => $n, 'taille' => (int)filesize($f), 'date' => gmdate('Y-m-d\TH:i:s\Z', (int)filemtime($f)), 'type' => $a['type'], 'ecole' => $a['ecole'] !== '' ? $e['code'] : '', 'ecole_nom' => $e['nom']];
        }
        usort($out, fn($a, $b) => [$b['date'], $b['nom']] <=> [$a['date'], $a['nom']]);
        return $out;
    }
    public static function ageHeures(?string $code = null): ?int {
        $l = $code === null ? array_values(array_filter(self::liste(), fn($b) => $b['ecole'] === '')) : self::liste($code);
        return $l ? max(0, (int)floor((time() - strtotime($l[0]['date'])) / 3600)) : null;
    }
    /** Durée de conservation des sauvegardes automatiques, en jours (réglable par l'éditeur ; 30 par défaut). */
    public static function jours(): int { $v = (int)(Props::get('backup_jours') ?? 0); return $v >= 3 && $v <= 365 ? $v : self::JOURS_DEFAUT; }
    public static function reglerJours($n): int {
        $n = (int)$n; if ($n < 3 || $n > 365) throw httpErr('Durée invalide : entre 3 et 365 jours');
        Props::set('backup_jours', (string)$n); return $n;
    }
    /** Efface ce qui dépasse la durée réglée. Pour une école : toutes ses sauvegardes (automatiques, manuelles de la direction, « avant restauration ») ; les 3 plus récentes sont toujours gardées.
     *  Pour l'ensemble des écoles : les automatiques seulement (les manuelles et importées de l'éditeur ne sont jamais effacées seules). */
    public static function purger(?int $jours = null): int {
        $jours = $jours ?? self::jours(); $n = 0; $vus = [];
        foreach (self::liste() as $b) {
            if ($b['ecole'] === '' ? $b['type'] !== 'auto' : $b['type'] === 'import') continue;
            $k = $b['ecole']; $vus[$k] = ($vus[$k] ?? 0) + 1;
            if ($vus[$k] > 3 && strtotime($b['date']) < time() - $jours * 86400) { @unlink(self::dossier() . '/' . $b['nom']); $n++; }
        }
        return $n;
    }
    /** Tâche planifiée : une sauvegarde automatique par jour de l'ensemble, puis une par école (au plus PAR_PASSAGE par passage ; le reste au passage suivant). Renvoie les fichiers créés. */
    public static function automatique(): array {
        $faits = []; $age = self::ageHeures(null);
        if ($age === null || $age >= 20) $faits[] = self::creer('auto');
        $n = 0;
        foreach (Tenants::list() as $c) {
            if ($c['code'] === Demo::CODE || $c['classeur_id'] === '') continue;
            $a = self::ageHeures($c['code']); if ($a !== null && $a < 20) continue;
            if ($n++ >= self::PAR_PASSAGE) break;
            try { $faits[] = self::creer('auto', $c); } catch (Throwable $e) { error_log('sauvegarde ' . $c['code'] . ' : ' . $e->getMessage()); }
        }
        if ($faits) self::purger();
        return $faits;
    }
    public static function supprimer(string $nom, ?string $code = null): bool { $p = self::chemin($nom, $code); if (!$p) throw httpErr('Sauvegarde introuvable'); return @unlink($p); }
    public static function telecharger(string $nom, ?string $code = null): array {
        $p = self::chemin($nom, $code); if (!$p) throw httpErr('Sauvegarde introuvable');
        if (filesize($p) > 24 * 1048576) throw httpErr('Sauvegarde trop volumineuse pour être téléchargée ici : récupérez-la par FTP dans data/sauvegardes');
        return ['nom' => $nom, 'base64' => base64_encode((string)file_get_contents($p))];
    }
    /** Contrôle un zip sans rien modifier ; renvoie le manifeste ou null. */
    public static function inspecter(string $zip): ?array {
        if (!class_exists('ZipArchive')) return null; $z = new ZipArchive(); if ($z->open($zip) !== true) return null;
        $m = json_decode((string)$z->getFromName('manifest.json'), true); $sql = $z->locateName('database.sql') !== false; $z->close();
        return is_array($m) && ($m['app'] ?? '') === 'siraj' && (int)($m['format'] ?? 0) === self::FORMAT && $sql ? $m : null;
    }
    public static function importer($b64): array {
        if ($e = self::pret()) throw httpErr('Le dossier des sauvegardes est inaccessible en écriture');
        $bin = base64_decode((string)$b64, true); if ($bin === false || $bin === '') throw httpErr('Fichier illisible');
        if (strlen($bin) > 40 * 1048576) throw httpErr('Fichier trop volumineux');
        $tmp = tempnam(sys_get_temp_dir(), 'sirajimp'); file_put_contents($tmp, $bin);
        if (!self::inspecter($tmp)) { @unlink($tmp); throw httpErr("Ce fichier n'est pas une sauvegarde Siraj valide"); }
        $ts = time(); while (is_file($f = self::dossier() . '/siraj-' . gmdate('Ymd-His', $ts) . '-import.zip')) $ts++;
        $ok = @rename($tmp, $f) || (@copy($tmp, $f) && @unlink($tmp)); if (!$ok) throw httpErr('Sauvegarde impossible');
        @chmod($f, 0640); return ['nom' => basename($f)];
    }

    // ----- Validation stricte de database.sql : seules les instructions que creer() produit, sur des tables « siraj_* » (hors cache) -----
    /** Vrai si $v est une suite de n-uplets (valeurs) : NULL, nombres, chaînes entre apostrophes ; rien d'autre (pas de second ordre SQL). */
    public static function valeursValides(string $s): bool {
        $n = strlen($s); $i = 0;
        if ($n === 0) return false;
        while (true) {
            if ($i >= $n || $s[$i] !== '(') return false; $i++;
            while (true) {
                if ($i >= $n) return false;
                if ($s[$i] === "'") {
                    $i++;
                    while (true) {
                        if ($i >= $n) return false;
                        if ($s[$i] === '\\') { $i += 2; continue; }
                        if ($s[$i] === "'") { if (($s[$i + 1] ?? '') === "'") { $i += 2; continue; } $i++; break; }
                        $i++;
                    }
                } elseif (substr($s, $i, 4) === 'NULL') { $i += 4; }
                else { if (!preg_match('/\G-?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?/', $s, $m, 0, $i)) return false; $i += strlen($m[0]); }
                if ($i >= $n) return false;
                if ($s[$i] === ',') { $i++; continue; }
                if ($s[$i] === ')') { $i++; break; }
                return false;
            }
            if ($i < $n && $s[$i] === ',') { $i++; continue; }
            return $i === $n;
        }
    }
    /** Découpe et valide ; renvoie la liste des instructions ou lève une erreur (rien n'est exécuté). */
    public static function instructions(string $sql, ?array $permis = null): array {
        $r = preg_quote(self::racine(), '/'); $out = [];
        $bon = fn(string $t) => $permis === null ? $t !== self::racine() . 'cache' : in_array($t, $permis, true);
        foreach (explode("\n", $sql) as $l) {
            $l = trim($l); if ($l === '' || strpos($l, '--') === 0) continue; $ok = false;
            if (preg_match('/^SET NAMES utf8mb4;$|^SET FOREIGN_KEY_CHECKS=[01];$/', $l)) $ok = true;
            elseif (preg_match('/^DROP TABLE IF EXISTS `(' . $r . '[A-Za-z0-9_]+)`;$/', $l, $m)) $ok = $bon($m[1]);
            elseif (preg_match('/^CREATE TABLE `(' . $r . '[A-Za-z0-9_]+)` \(/', $l, $m)) $ok = $bon($m[1]) && substr_count($l, ';') === 1 && substr($l, -1) === ';' && !preg_match('/\b(DROP|GRANT|TRIGGER|PROCEDURE|FUNCTION|DATABASE|OUTFILE|LOAD_FILE)\b/i', $l);
            elseif (preg_match('/^INSERT INTO `(' . $r . '[A-Za-z0-9_]+)` VALUES /', $l, $m)) $ok = $bon($m[1]) && substr($l, -1) === ';' && self::valeursValides(substr($l, strlen($m[0]), -1));
            if (!$ok) throw httpErr('Sauvegarde refusée : contenu inattendu dans le fichier');
            $out[] = $l;
        }
        return $out;
    }
    public static function restaurer(string $nom, $confirmation): array {
        if (trim((string)$confirmation) !== 'RESTAURER') throw httpErr('Tapez RESTAURER pour confirmer');
        $p = self::chemin($nom); $man = $p ? self::inspecter($p) : null; if (!$p || !$man) throw httpErr('Sauvegarde introuvable');
        $ecole = null;   // sauvegarde d'une seule école : seules les tables et les fichiers de CETTE école sont remplacés
        if (($man['scope'] ?? 'tout') === 'ecole') { $ecole = Tenants::find((string)($man['ecole']['code'] ?? '')); if (!$ecole || $ecole['classeur_id'] === '') throw httpErr('École introuvable'); }
        $z = new ZipArchive(); $z->open($p); $sql = $z->getFromName('database.sql');
        if ($sql === false) { $z->close(); throw httpErr('Sauvegarde refusée : contenu inattendu dans le fichier'); }
        $lignes = self::instructions($sql, $ecole ? self::tablesEcole((string)$ecole['classeur_id']) : null); unset($sql);   // 1) tout valider avant de toucher à quoi que ce soit
        $pdo = Store::pdo(); $verrou = 'siraj_write_' . substr(md5(Store::racine() . json_encode(conf('db', []))), 0, 8);
        if (!$pdo->query("SELECT GET_LOCK('$verrou', 25)")->fetchColumn()) { $z->close(); throw httpErr('Le serveur est occupé, réessayez dans un instant'); }
        try {
            $secours = self::creer('avant-restauration', $ecole);   // 2) filet de sécurité
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0'); $n = 0;
            try { foreach ($lignes as $l) { $pdo->exec($l); $n++; } } finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
            // fichiers : remplacés par ceux de la sauvegarde (noms contrôlés, jamais de « .. »)
            $base = self::fichiers(); $dossierEcole = $ecole ? self::dossierFichiers((string)$ecole['code']) : null;
            if ($ecole) $base .= '/' . $dossierEcole;
            if (is_dir($base)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            $nf = 0;
            for ($i = 0; $i < $z->numFiles; $i++) {
                $nm = (string)$z->getNameIndex($i);
                if (!preg_match('#^fichiers/([A-Za-z0-9_-]+)/([A-Za-z0-9._-]+)$#', $nm, $m)) continue;
                if ($ecole && $m[1] !== $dossierEcole) continue;
                $d = self::fichiers() . '/' . $m[1]; if (!is_dir($d)) @mkdir($d, 0775, true);
                file_put_contents($d . '/' . $m[2], (string)$z->getFromIndex($i)); $nf++;
            }
        } finally { $z->close(); $pdo->query("DO RELEASE_LOCK('$verrou')"); }
        Store::reset();
        return ['instructions' => $n, 'fichiers' => $nf, 'secours' => $secours];
    }
    /** État pour l'éditeur (toutes les sauvegardes, liste des écoles) ou, avec $code, pour la direction d'une école (ses sauvegardes seulement). */
    public static function etat(?string $code = null): array {
        $r = ['liste' => self::liste($code), 'pret' => self::pret() === null, 'age_heures' => self::ageHeures($code), 'jours' => self::jours()];
        if ($code === null) {
            $r['cron'] = (string)conf('cron_key', '') !== '';
            $r['ecoles'] = array_values(array_map(fn($c) => ['code' => $c['code'], 'nom' => $c['nom']], array_filter(Tenants::list(), fn($c) => $c['code'] !== Demo::CODE && $c['classeur_id'] !== '')));
        } else $r['max_manuelles'] = self::MANUELLES_ECOLE;
        return $r;
    }
    /** Sauvegarde manuelle faite par la direction (limitée, pour ne pas remplir le serveur). */
    public static function creerPourEcole(array $ecole): string {
        $n = count(array_filter(self::liste($ecole['code']), fn($b) => $b['type'] === 'manuel'));
        if ($n >= self::MANUELLES_ECOLE) throw httpErr('Limite de 20 sauvegardes manuelles atteinte : supprimez-en une ancienne');
        return self::creer('manuel', $ecole);
    }
}
