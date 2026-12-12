<?php
/**
 * Sauvegardes (éditeur seulement) : un fichier .zip = toutes les tables « siraj_* » de la base (database.sql) + les fichiers déposés
 * (fichiers/) + manifest.json. Dans data/sauvegardes/ (hors du site, bloqué au web). La base peut être partagée avec d'autres applications :
 * seules les tables dont le nom commence par le préfixe de Siraj sont sauvegardées ET restaurées. La table de cache (sessions, nonces) est exclue.
 * Restauration : tout est validé AVANT de toucher à la base, une sauvegarde « avant-restauration » est faite d'abord, une seule écriture à la fois.
 * Règle commune des applications multisites (JawlaDev) : fichiers CHIFFRÉS au repos (AES-256-GCM, clé hors dépôt), empreinte SHA-256 vérifiée
 * à chaque téléchargement / restauration, rotation « 7 quotidiennes + dernière de chaque mois (12 mois) », programmation faite par la console.
 */
final class Backup {
    const FORMAT = 1; const SCHEMA = 1; const JOURS_DEFAUT = 30; const IMPORTS_ECOLE = 5; const MANUELLES_ECOLE = 5;
    const QUOTIDIENNES = 7; const MENSUELLES = 12; const AVANT_JOURS = 30; const MENSUELLES_JOURS = 366; const LIEN_SECONDES = 300; const MAGIE = 'SJB1';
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
    // ----- Chiffrement au repos : « SJB1 » + IV (12) + étiquette GCM (16) + données. Clé : SIRAJ_BACKUP_KEY / config « backup_key » (≥ 32 caractères), sinon fichier data/.cle-sauvegardes (créé une fois, hors du web) -----
    private static function cle(): string {
        $k = getenv('SIRAJ_BACKUP_KEY'); if (!is_string($k) || strlen($k) < 32) $k = (string)conf('backup_key', '');
        if (strlen($k) < 32) {
            $f = rtrim((string)conf('data_dir', SIRAJ_ROOT . '/data'), '/') . '/.cle-sauvegardes';
            if (!is_file($f)) { if (@file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX) === false) throw httpErr('Clé de chiffrement des sauvegardes inaccessible'); @chmod($f, 0600); }
            $k = trim((string)file_get_contents($f));
        }
        return hash('sha256', 'siraj-sauvegardes|' . $k, true);
    }
    public static function chiffre(string $clair): string {
        $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt($clair, 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($c === false) throw httpErr('Chiffrement impossible');
        return self::MAGIE . $iv . $tag . $c;
    }
    /** Octets en clair d'un fichier de sauvegarde (déchiffré s'il l'est ; les anciens fichiers non chiffrés restent lisibles). Lève une erreur si le fichier a été altéré. */
    public static function lire(string $p): string {
        $b = (string)file_get_contents($p);
        if (substr($b, 0, 4) !== self::MAGIE) return $b;
        $c = openssl_decrypt(substr($b, 32), 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, substr($b, 4, 12), substr($b, 16, 16));
        if ($c === false) throw httpErr('Sauvegarde altérée ou clé de chiffrement incorrecte');
        return $c;
    }
    /** Écrit les octets $clair dans $p, chiffrés. */
    private static function ecrireChiffre(string $p, string $clair): void {
        $tmp = $p . '.tmp'; if (@file_put_contents($tmp, self::chiffre($clair), LOCK_EX) === false || !@rename($tmp, $p)) { @unlink($tmp); throw httpErr('Sauvegarde impossible'); }
        @chmod($p, 0640);
    }
    /** Copie en clair dans un fichier temporaire (à supprimer par l'appelant). */
    private static function clair(string $p): string {
        $t = tempnam(sys_get_temp_dir(), 'sirajclr'); if (file_put_contents($t, self::verifie($p)) === false) { @unlink($t); throw httpErr('Sauvegarde impossible'); } return $t;
    }
    /** Métadonnées d'un fichier (fichier voisin « .meta », créé au besoin) : empreinte SHA-256 du zip en clair, version, schéma, portée, école. */
    private static function meta(string $p): ?array {
        $f = $p . '.meta'; $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        if (is_array($j) && isset($j['sha256'], $j['scope'])) return $j;
        try { $b = self::lire($p); } catch (Throwable $e) { return null; }
        $t = tempnam(sys_get_temp_dir(), 'sirajmeta'); file_put_contents($t, $b); $m = self::manifeste($t); @unlink($t); if (!$m) return null;
        $j = ['sha256' => hash('sha256', $b), 'version' => (string)($m['version'] ?? ''), 'schema' => (int)($m['schema'] ?? 1), 'scope' => (string)($m['scope'] ?? 'tout'),
            'ecole' => ['code' => (string)($m['ecole']['code'] ?? ''), 'nom' => (string)($m['ecole']['nom'] ?? '')], 'created' => (string)($m['created'] ?? '')];
        @file_put_contents($f, json_encode($j, JSON_UNESCAPED_UNICODE), LOCK_EX); return $j;
    }
    private static function retirer(string $p): void { @unlink($p); @unlink($p . '.meta'); }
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
        if ($code !== null) { $m = self::meta($p); if (!$m || ($m['ecole']['code'] ?? '') !== $code) return null; }
        return $p;
    }
    /** Chemin d'un fichier de la liste (nom contrôlé) ou null. */
    public static function cheminFichier(string $nom): ?string { return self::chemin($nom); }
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
        $z->addFromString('manifest.json', json_encode(['app' => 'siraj', 'format' => self::FORMAT, 'schema' => self::SCHEMA, 'version' => CFG()['VERSION'], 'created' => gmdate('c'), 'tables' => $nt, 'lignes' => $nl, 'fichiers' => $nf, 'scope' => $ecole ? 'ecole' : 'tout',
            'sha256' => hash_file('sha256', $tmp)] + ($ecole ? ['ecole' => ['code' => (string)$ecole['code'], 'nom' => (string)$ecole['nom']]] : []), JSON_UNESCAPED_UNICODE));
        $ok = $z->close(); @unlink($tmp);
        if (!$ok || !is_file($f)) throw httpErr('Sauvegarde impossible');
        try { $zip = (string)file_get_contents($f); self::ecrireChiffre($f, $zip); self::meta($f); } catch (Throwable $e) { self::retirer($f); throw $e; }   // chiffré au repos ; empreinte du zip en clair mémorisée
        return basename($f);
    }
    /** Liste (la plus récente d'abord) ; avec $code, seulement les sauvegardes de cette école. */
    public static function liste(?string $code = null): array {
        $out = [];
        foreach (glob(self::dossier() . '/siraj-*.zip') ?: [] as $f) {
            $n = basename($f); $a = self::analyser($n); if (!$a) continue;
            $e = ['code' => '', 'nom' => '']; $m = self::meta($f);
            if ($a['ecole'] !== '') $e = ['code' => (string)($m['ecole']['code'] ?? ''), 'nom' => (string)($m['ecole']['nom'] ?? '')];
            if ($code !== null && $e['code'] !== $code) continue;
            $out[] = ['nom' => $n, 'taille' => (int)filesize($f), 'date' => gmdate('Y-m-d\TH:i:s\Z', (int)filemtime($f)), 'type' => $a['type'], 'ecole' => $a['ecole'] !== '' ? $e['code'] : '', 'ecole_nom' => $e['nom'],
                'sha256' => (string)($m['sha256'] ?? ''), 'version' => (string)($m['version'] ?? '')];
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
    /** Jour « Alger » (UTC+1) d'une date : la console déclenche à minuit, heure d'Alger. */
    private static function jourAlger(string $date): string { return gmdate('Y-m-d', strtotime($date) + 3600); }
    /** Rotation des sauvegardes automatiques, PAR SÉRIE (une série = une école ; les anciennes nuits « toutes écoles » en forment une) : $liste = liste() ; renvoie nom => 'quotidienne' | 'mensuelle' pour celles à GARDER
     *  (la plus récente de chacun des 7 derniers jours + la dernière de chaque mois, pendant 366 jours). Les autres sont à effacer. */
    public static function rotation(array $liste, ?int $now = null): array {
        $now = $now ?? time(); $limite = gmdate('Y-m-d\TH:i:s\Z', $now - self::MENSUELLES_JOURS * 86400);
        $autos = array_values(array_filter($liste, fn($b) => $b['type'] === 'auto')); usort($autos, fn($a, $b) => [$b['date'], $b['nom']] <=> [$a['date'], $a['nom']]);
        $garde = []; $jours = []; $mois = [];
        foreach ($autos as $b) {
            $s = $b['ecole']; $j = self::jourAlger($b['date']); $m = substr($j, 0, 7);
            if (!isset($jours[$s][$j]) && count($jours[$s] ?? []) < self::QUOTIDIENNES) { $jours[$s][$j] = 1; $garde[$b['nom']] = 'quotidienne'; continue; }
            if (!isset($mois[$s][$m]) && $b['date'] >= $limite) { $mois[$s][$m] = 1; $garde[$b['nom']] = 'mensuelle'; }
        }
        return $garde;
    }
    /** Efface ce qui sort de la rotation. Automatiques : 7 quotidiennes + dernière de chaque mois sur 12 mois (rien d'autre ne compte dans les 7).
     *  Copies « avant restauration / effacement » : au moins 30 jours. Manuelles et fichiers importés : durée réglée par l'éditeur (30 par défaut). */
    public static function purger(?int $jours = null): int {
        $jours = $jours ?? self::jours(); $n = 0; $liste = self::liste(); $garde = self::rotation($liste);
        foreach ($liste as $b) {
            $age = time() - strtotime($b['date']);
            if ($b['type'] === 'auto') $effacer = !isset($garde[$b['nom']]);
            elseif (strpos($b['type'], 'avant-') === 0) $effacer = $age > max(self::AVANT_JOURS, $jours) * 86400;
            else $effacer = $age > $jours * 86400;
            if ($effacer) { self::retirer(self::dossier() . '/' . $b['nom']); $n++; }
        }
        return $n;
    }
    /** Repli local : la console JawlaDev déclenche la sauvegarde de minuit ; si elle n'est pas passée depuis plus de 36 h, la tâche planifiée en fait une. Applique toujours la rotation. */
    public static function automatique(): array {
        $faits = [];
        foreach (self::ecolesSauvegardables() as $c) {
            $age = null; foreach (self::liste($c['code']) as $b) if ($b['type'] === 'auto') { $age = (int)floor((time() - strtotime($b['date'])) / 3600); break; }
            if ($age === null || $age >= 36) $faits[] = self::creer('auto', $c);
        }
        self::purger();
        return $faits;
    }
    /** Écoles de l'annuaire qui ont un espace de données (jamais la démonstration publique). */
    public static function ecolesSauvegardables(): array { return array_values(array_filter(Tenants::list(), fn($c) => ($c['code'] ?? '') !== '' && $c['code'] !== Demo::CODE && ($c['classeur_id'] ?? '') !== '')); }
    public static function supprimer(string $nom, ?string $code = null): bool { $p = self::chemin($nom, $code); if (!$p) throw httpErr('Sauvegarde introuvable'); self::retirer($p); return true; }
    public static function telecharger(string $nom, ?string $code = null): array {
        $p = self::chemin($nom, $code); if (!$p) throw httpErr('Sauvegarde introuvable');
        if (filesize($p) > 24 * 1048576) throw httpErr('Sauvegarde trop volumineuse pour être téléchargée ici : récupérez-la par FTP dans data/sauvegardes');
        return ['nom' => $nom, 'base64' => base64_encode(self::verifie($p))];
    }
    /** Octets en clair d'un fichier, après contrôle de l'empreinte SHA-256 mémorisée à la création. */
    private static function verifie(string $p): string {
        $b = self::lire($p); $m = is_file($p . '.meta') ? json_decode((string)file_get_contents($p . '.meta'), true) : null;
        if (is_array($m) && !empty($m['sha256']) && !hash_equals((string)$m['sha256'], hash('sha256', $b))) throw httpErr('Sauvegarde altérée : empreinte incorrecte');
        return $b;
    }
    /** Contrôle un zip sans rien modifier ; renvoie le manifeste ou null. */
    public static function inspecter(string $zip): ?array {
        $c = null; try { if (is_file($zip) && file_get_contents($zip, false, null, 0, 4) === self::MAGIE) { $c = self::clair($zip); $zip = $c; } return self::manifeste($zip); }
        catch (Throwable $e) { return null; } finally { if ($c) @unlink($c); }
    }
    /** Manifeste d'un zip EN CLAIR (ou null). */
    private static function manifeste(string $zip): ?array {
        if (!class_exists('ZipArchive')) return null; $z = new ZipArchive(); if ($z->open($zip) !== true) return null;
        $m = json_decode((string)$z->getFromName('manifest.json'), true); $sql = $z->locateName('database.sql') !== false; $z->close();
        return is_array($m) && ($m['app'] ?? '') === 'siraj' && (int)($m['format'] ?? 0) === self::FORMAT && $sql ? $m : null;
    }
    public static function importer($b64, ?array $ecole = null): array {
        if ($e = self::pret()) throw httpErr('Le dossier des sauvegardes est inaccessible en écriture');
        $bin = base64_decode((string)$b64, true); if ($bin === false || $bin === '') throw httpErr('Fichier illisible');
        if (strlen($bin) > 40 * 1048576) throw httpErr('Fichier trop volumineux');
        $tmp = tempnam(sys_get_temp_dir(), 'sirajimp'); file_put_contents($tmp, $bin);
        $m = self::inspecter($tmp); if (!$m) { @unlink($tmp); throw httpErr("Ce fichier n'est pas une sauvegarde Siraj valide"); }
        if ((int)($m['schema'] ?? 1) > self::SCHEMA) { @unlink($tmp); throw httpErr("Ce fichier vient d'une version plus récente de Siraj : mettez l'application à jour"); }
        $code = ($m['scope'] ?? 'tout') === 'ecole' ? (string)($m['ecole']['code'] ?? '') : '';
        if ($ecole && $code !== $ecole['code']) { @unlink($tmp); throw httpErr("Ce fichier n'est pas une sauvegarde de votre école"); }
        if ($ecole && count(array_filter(self::liste($ecole['code']), fn($b) => $b['type'] === 'import')) >= self::IMPORTS_ECOLE) { @unlink($tmp); throw httpErr('Limite de 5 fichiers importés atteinte : supprimez-en un'); }
        $sl = $code !== '' ? self::slug($code) . '-' : '';
        $ts = time(); while (is_file($f = self::dossier() . '/siraj-' . $sl . gmdate('Ymd-His', $ts) . '-import.zip')) $ts++;
        try { self::ecrireChiffre($f, $bin); self::meta($f); } catch (Throwable $e) { self::retirer($f); @unlink($tmp); throw $e; }
        @unlink($tmp); return ['nom' => basename($f)];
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
        return self::appliquer($p, $ecole);
    }
    /** Restauration d'UN espace (école) depuis un fichier de la liste : fichier de CET espace, ou nuit de toutes les écoles dont on extrait cet espace seul. Jamais l'annuaire ni les autres écoles. */
    public static function restaurerPour(string $nom, array $ecole): array {
        $p = self::chemin($nom); $m = $p ? self::inspecter($p) : null; if (!$m) throw httpErr('Sauvegarde introuvable');
        if (($m['scope'] ?? 'tout') === 'ecole') { if (($m['ecole']['code'] ?? '') !== $ecole['code']) throw httpErr("Ce fichier n'est pas une sauvegarde de cet espace"); return self::appliquer($p, $ecole); }
        $tmp = self::extraire($nom, $ecole);
        try { return self::appliquer($tmp, $ecole); } finally { @unlink($tmp); }
    }
    /** Restauration par la direction : une nuit de la liste, ou un fichier de SON école (copie de sécurité, fichier importé). */
    public static function restaurerEcole(string $nom, $confirmation, array $ecole): array {
        if (mb_strtolower(trim((string)$confirmation)) !== mb_strtolower(trim((string)$ecole['nom']))) throw httpErr("Retapez le nom de l'école pour confirmer");
        $tmp = null; $a = self::analyser($nom);
        if ($a && $a['ecole'] === '') { if ($a['type'] !== 'auto') throw httpErr('Sauvegarde introuvable'); $p = $tmp = self::extraire($nom, $ecole); }
        else $p = self::chemin($nom, $ecole['code']);
        if (!$p) throw httpErr('Sauvegarde introuvable');
        try { return self::appliquer($p, $ecole); } finally { if ($tmp) @unlink($tmp); }
    }
    /** Valide tout, fait une copie de sécurité, puis remplace les tables (et fichiers) de l'école — ou de toutes les écoles si $ecole est nul. */
    private static function appliquer(string $p, ?array $ecole): array {
        $man = self::inspecter($p); if (!$man) throw httpErr('Sauvegarde introuvable');
        if ($ecole && (($man['scope'] ?? 'tout') !== 'ecole' || ($man['ecole']['code'] ?? '') !== $ecole['code'])) throw httpErr("Ce fichier n'est pas une sauvegarde de votre école");
        if ((int)($man['schema'] ?? 1) > self::SCHEMA) throw httpErr("Cette sauvegarde vient d'une version plus récente de Siraj : mettez l'application à jour avant de restaurer");
        $cl = self::clair($p);
        try { return self::appliquerClair($cl, $ecole, $man); } finally { @unlink($cl); }
    }
    private static function appliquerClair(string $p, ?array $ecole, array $man): array {
        $z = new ZipArchive(); $z->open($p); $sql = $z->getFromName('database.sql');
        if ($sql === false) { $z->close(); throw httpErr('Sauvegarde refusée : contenu inattendu dans le fichier'); }
        if (!empty($man['sha256']) && !hash_equals((string)$man['sha256'], hash('sha256', $sql))) { $z->close(); throw httpErr('Sauvegarde altérée : empreinte incorrecte'); }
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
        Store::reset(); Activite::oublier(Store::prefix());
        return ['instructions' => $n, 'fichiers' => $nf, 'secours' => $secours];
    }
    /** Extrait d'une sauvegarde de nuit (toutes les écoles) un fichier contenant UNIQUEMENT les données et fichiers de l'école ; renvoie le chemin du zip temporaire. */
    private static function extraire(string $nom, array $ecole): string {
        $src = self::chemin($nom); if (!$src) throw httpErr('Sauvegarde introuvable');
        $cl = self::clair($src); try { return self::extraireClair($cl, $nom, $ecole); } finally { @unlink($cl); }
    }
    private static function extraireClair(string $src, string $nom, array $ecole): string {
        $zs = new ZipArchive(); if ($zs->open($src) !== true) throw httpErr('Sauvegarde introuvable');
        $in = $zs->getStream('database.sql'); if (!$in) { $zs->close(); throw httpErr('Sauvegarde introuvable'); }
        $permis = self::tablesEcole((string)$ecole['classeur_id']); $tmpSql = tempnam(sys_get_temp_dir(), 'sirajext'); $out = fopen($tmpSql, 'wb'); $nt = 0; $nl = 0;
        fwrite($out, '-- Siraj ' . CFG()['VERSION'] . ' · école ' . $ecole['code'] . ' · extrait de ' . $nom . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        while (($l = fgets($in)) !== false) {
            if (!preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([^`]+)`/', $l, $m) || !in_array($m[2], $permis, true)) continue;
            if ($m[1] === 'CREATE TABLE') $nt++; if ($m[1] === 'INSERT INTO') $nl += substr_count($l, '),(') + 1;
            fwrite($out, rtrim($l, "\r\n") . "\n");
        }
        fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n"); fclose($out); fclose($in);
        $f = tempnam(sys_get_temp_dir(), 'sirajzip'); $z = new ZipArchive();
        if ($z->open($f, ZipArchive::OVERWRITE) !== true) { $zs->close(); @unlink($tmpSql); @unlink($f); throw httpErr('Sauvegarde impossible'); }
        $z->addFile($tmpSql, 'database.sql'); $nf = 0; $dir = self::dossierFichiers((string)$ecole['code']);
        for ($i = 0; $i < $zs->numFiles; $i++) { $nm = (string)$zs->getNameIndex($i); if (preg_match('#^fichiers/' . preg_quote($dir, '#') . '/[A-Za-z0-9._-]+$#', $nm)) { $z->addFromString($nm, (string)$zs->getFromIndex($i)); $nf++; } }
        $z->addFromString('manifest.json', json_encode(['app' => 'siraj', 'format' => self::FORMAT, 'schema' => self::SCHEMA, 'version' => CFG()['VERSION'], 'created' => gmdate('c'), 'tables' => $nt, 'lignes' => $nl, 'fichiers' => $nf, 'scope' => 'ecole', 'sha256' => hash_file('sha256', $tmpSql), 'ecole' => ['code' => (string)$ecole['code'], 'nom' => (string)$ecole['nom']], 'extrait_de' => $nom], JSON_UNESCAPED_UNICODE));
        $ok = $z->close(); $zs->close(); @unlink($tmpSql);
        if (!$ok) { @unlink($f); throw httpErr('Sauvegarde impossible'); }
        if ($nt === 0) { @unlink($f); throw httpErr("Cette sauvegarde ne contient pas les données de l'école"); }   // nuit antérieure à la création de l'école : rien à restaurer
        return $f;
    }
    /** Téléchargement par la direction : une nuit (extraite pour son école seulement) ou un fichier de son école. */
    public static function telechargerEcole(string $nom, array $ecole): array {
        $a = self::analyser($nom);
        if (!$a || $a['ecole'] !== '') return self::telecharger($nom, $ecole['code']);
        if ($a['type'] !== 'auto') throw httpErr('Sauvegarde introuvable');
        $f = self::extraire($nom, $ecole);
        try {
            if (filesize($f) > 24 * 1048576) throw httpErr('Sauvegarde trop volumineuse pour être téléchargée ici : demandez-la à l\'éditeur');
            preg_match('/^siraj-(\d{8}-\d{6})-/', $nom, $m);
            return ['nom' => 'siraj-' . self::slug((string)$ecole['code']) . '-' . $m[1] . '-nuit.zip', 'base64' => base64_encode((string)file_get_contents($f))];
        } finally { @unlink($f); }
    }
    /** Efface TOUTES les données de l'école (élèves, groupes, paiements, messages, fichiers…) ; garde le compte de la direction, les réglages et le catalogue (niveaux, matières, salles). Copie de sécurité d'abord. */
    public static function effacerEcole(array $ecole, $confirmation): array {
        if (trim((string)$confirmation) !== 'EFFACER') throw httpErr('Tapez EFFACER pour confirmer');
        if (Store::tenantCode() !== $ecole['code']) throw httpErr('École introuvable');
        $secours = self::creer('avant-effacement', $ecole); $garde = ['Params', 'Niveaux', 'Matieres', 'Salles', 'Users']; $retires = [];
        Store::withLock(function () use ($garde, &$retires) {
            foreach (array_keys(CFG()['TABLES']) as $t) { if (in_array(strtolower($t), Store::GLOBALES, true) || in_array($t, $garde, true)) continue; Store::writeTable($t, []); }
            $tous = Store::readTable('Users'); $admins = array_values(array_filter($tous, fn($u) => $u['role'] === 'admin'));
            foreach ($tous as $u) if ($u['role'] !== 'admin') $retires[] = $u['id'];
            Store::writeTable('Users', $admins);
        });
        foreach ($retires as $id) Auth::closeSessions($ecole['code'], (string)$id);
        $base = self::fichiers() . '/' . self::dossierFichiers((string)$ecole['code']);
        if (is_dir($base)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        Store::reset();
        return ['secours' => $secours, 'comptes_retires' => count($retires)];
    }
    /** Nombre de sauvegardes manuelles d'une école (limite : 5, pour borner l'espace disque). */
    public static function manuellesEcole(string $code): int { return count(array_filter(self::liste($code), fn($b) => $b['type'] === 'manuel')); }
    /** Liste au format du contrat JawlaDev (GET /sauvegardes) : une ligne par fichier ; « tous » = nuit de toutes les écoles (portée application). */
    public static function entrees(): array {
        $liste = self::liste(); $garde = self::rotation($liste); $out = [];
        foreach ($liste as $b) $out[] = ['id' => $b['nom'], 'espace' => $b['ecole'] !== '' ? $b['ecole'] : 'tous', 'type' => $b['type'] === 'auto' ? 'auto' : (strpos($b['type'], 'avant-') === 0 ? 'avant_restauration' : 'manuelle'),
            'portee' => $b['ecole'] !== '' ? 'espace' : 'application', 'date' => $b['date'], 'taille' => $b['taille'], 'sha256' => $b['sha256'], 'version_app' => $b['version'], 'statut' => 'ok', 'garde' => $garde[$b['nom']] ?? null];
        return $out;
    }
    /** Lien de téléchargement à usage unique et de courte durée (5 minutes) pour la console ; le fichier n'est jamais servi sans ce jeton. */
    public static function creerLien(string $nom): array {
        $p = self::chemin($nom); if (!$p) throw httpErr('Sauvegarde introuvable');
        $b = self::verifie($p); $tk = bin2hex(random_bytes(16)); $exp = time() + self::LIEN_SECONDES;
        Store::pdo()->prepare('INSERT INTO ' . Store::t('cache') . ' (k,v,expire) VALUES (?,?,?)')->execute(['JDL_' . $tk, $nom, $exp]);
        return ['jeton' => $tk, 'expire' => gmdate('Y-m-d\TH:i:s\Z', $exp), 'sha256' => hash('sha256', $b), 'taille' => strlen($b)];
    }
    /** Consomme un jeton (un seul usage, même en cas d'appels simultanés) ; renvoie les octets en clair et le nom, ou null. */
    public static function consommerLien(string $jeton): ?array {
        if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) return null;
        $pdo = Store::pdo(); $t = Store::t('cache'); $k = 'JDL_' . $jeton;
        $s = $pdo->prepare('SELECT v FROM ' . $t . ' WHERE k=? AND expire>?'); $s->execute([$k, time()]); $nom = $s->fetchColumn();
        $d = $pdo->prepare('DELETE FROM ' . $t . ' WHERE k=?'); $d->execute([$k]);
        if ($nom === false || $d->rowCount() !== 1) return null;
        $p = self::chemin((string)$nom); if (!$p) return null;
        return ['nom' => (string)$nom, 'octets' => self::verifie($p)];
    }
    /** État pour l'éditeur (toutes les sauvegardes, liste des écoles) ou, avec $code, pour la direction d'une école (ses sauvegardes seulement). */
    public static function etat(?string $code = null): array {
        $r = ['liste' => self::liste($code), 'pret' => self::pret() === null, 'age_heures' => self::ageHeures($code), 'jours' => self::jours()];
        if ($code === null) {
            $r['cron'] = (string)conf('cron_key', '') !== '';
            $r['ecoles'] = array_values(array_map(fn($c) => ['code' => $c['code'], 'nom' => $c['nom']], array_filter(Tenants::list(), fn($c) => $c['code'] !== Demo::CODE && $c['classeur_id'] !== '')));
        }
        return $r;
    }
    /** État pour la direction d'une école : les nuits (toutes écoles confondues, lecture seule : le contenu n'en sort jamais qu'extrait pour son école) + ses propres copies de sécurité et fichiers importés. */
    public static function etatEcole(string $code): array {
        $liste = []; $nuit = null;
        foreach (self::liste() as $b) {
            if ($b['ecole'] === '' && $b['type'] === 'auto') { $liste[] = ['nom' => $b['nom'], 'date' => $b['date'], 'taille' => 0, 'type' => 'nuit']; $nuit = $nuit ?? $b['date']; }
            elseif ($b['ecole'] === $code) { $liste[] = ['nom' => $b['nom'], 'date' => $b['date'], 'taille' => $b['taille'], 'type' => $b['type'] === 'auto' ? 'nuit' : $b['type']]; if ($b['type'] === 'auto') $nuit = $nuit ?? $b['date']; }
        }
        usort($liste, fn($a, $b) => [$b['date'], $b['nom']] <=> [$a['date'], $a['nom']]);
        return ['liste' => $liste, 'pret' => self::pret() === null, 'age_heures' => $nuit ? max(0, (int)floor((time() - strtotime($nuit)) / 3600)) : null, 'jours' => self::jours(), 'max_imports' => self::IMPORTS_ECOLE, 'max_manuelles' => self::MANUELLES_ECOLE];
    }
}
