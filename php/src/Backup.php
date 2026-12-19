<?php
/**
 * Moteur Siraj (propre à l'application, hors du cœur) : lit et réécrit les tables « siraj_* » d'UNE entreprise (ou de l'espace éditeur) et ses fichiers déposés.
 * Le cœur (Sauvegardes.php) s'occupe du reste : fichier chiffré, manifeste, nommage, rotation, garde-fous. Ici : le CONTENU seulement.
 * Contenu d'un espace = un zip (database.sql + fichiers/) encodé en base64 dans le champ « zip ». database.sql est validé instruction par instruction avant
 * d'être joué (liste blanche : seules les instructions que l'export produit, sur les tables de l'espace) ; une base partagée avec d'autres applications n'est jamais touchée.
 */
final class Backup {
    const EDITEUR = ['props'];   // tables communes qui font partie de l'espace éditeur (à adapter ; jamais l'annuaire « clients » ni le cache)
    public static function racine(): string { return (string)Store::racine(); }
    private static function fichiers(): string { return rtrim((string)conf('data_dir', SIRAJ_ROOT . '/data'), '/') . '/fichiers'; }
    private static function dossierFichiers(string $code): string { return preg_replace('/[^A-Za-z0-9_-]/', '', $code); }
    /** Noms complets des tables d'un espace : entreprise (préfixe + onglets propres) ou éditeur (tables communes de EDITEUR). */
    public static function tablesEspace(array $e): array {
        $r = self::racine(); $out = [];
        if ($e['portee'] === 'editeur') { foreach (self::EDITEUR as $t) $out[] = $r . $t; return $out; }
        foreach (array_keys(CFG()['TABLES']) as $n) { $n = strtolower($n); if (!in_array($n, Store::GLOBALES, true)) $out[] = $r . $e['prefixe'] . $n; }
        $out[] = $r . $e['prefixe'] . 'activite';
        return array_values(array_unique($out));
    }
    private static function ecrireSql(PDO $pdo, $fh, array $e): array {
        $permis = self::tablesEspace($e); $tables = []; $rows = 0;
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) if (in_array($t, $permis, true)) $tables[] = $t;
        fwrite($fh, '-- ' . CFG()['VERSION'] . ' · ' . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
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

    /** Contenu d'un espace pour le cœur : ['format' => 'siraj-zip', 'zip' => base64, 'tables' => n, 'lignes' => n, 'fichiers' => n]. */
    public static function exporter(array $e): array {
        if (!class_exists('ZipArchive')) throw new SauvegardesErreur("L'extension ZIP de PHP est absente du serveur : demandez son activation à l'hébergeur");
        $tmp = tempnam(sys_get_temp_dir(), 'sirajsql'); $fh = fopen($tmp, 'wb'); [$nt, $nl] = self::ecrireSql(Store::pdo(), $fh, $e); fclose($fh);
        $zf = tempnam(sys_get_temp_dir(), 'sirajzip'); $z = new ZipArchive();
        if ($z->open($zf, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); @unlink($zf); throw new SauvegardesErreur('Sauvegarde impossible'); }
        $z->addFile($tmp, 'database.sql'); $nf = 0;
        if ($e['portee'] === 'espace') {
            $dossier = self::dossierFichiers((string)$e['code']); $base = self::fichiers() . '/' . $dossier;
            if (is_dir($base)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $x) if ($x->isFile()) { $z->addFile($x->getPathname(), 'fichiers/' . $dossier . '/' . str_replace('\\', '/', substr($x->getPathname(), strlen($base) + 1))); $nf++; }
        }
        $ok = $z->close(); $b64 = $ok && is_file($zf) ? base64_encode((string)file_get_contents($zf)) : ''; @unlink($tmp); @unlink($zf);
        if ($b64 === '') throw new SauvegardesErreur('Sauvegarde impossible');
        return ['format' => 'siraj-zip', 'zip' => $b64, 'tables' => $nt, 'lignes' => $nl, 'fichiers' => $nf];
    }
    /** Remplace l'espace par le contenu : tout est validé AVANT de toucher à la base ; les fichiers de l'espace sont remplacés par ceux de la sauvegarde. */
    public static function importer(array $e, array $c): array {
        if (($c['format'] ?? '') !== 'siraj-zip' || !class_exists('ZipArchive')) throw new SauvegardesErreur('Contenu de sauvegarde inattendu');
        $zf = tempnam(sys_get_temp_dir(), 'sirajimp'); file_put_contents($zf, (string)base64_decode((string)($c['zip'] ?? ''), true));
        $z = new ZipArchive(); if ($z->open($zf) !== true) { @unlink($zf); throw new SauvegardesErreur('Sauvegarde illisible'); }
        try {
            $sql = $z->getFromName('database.sql'); if ($sql === false) throw new SauvegardesErreur('Sauvegarde refusée : contenu inattendu dans le fichier');
            $lignes = self::instructions($sql, self::tablesEspace($e)); unset($sql);   // 1) tout valider avant de toucher à quoi que ce soit
            $pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0'); $n = 0;
            try { foreach ($lignes as $l) { $pdo->exec($l); $n++; } } finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
            $nf = 0;
            if ($e['portee'] === 'espace') {   // fichiers : noms contrôlés, jamais de « .. », seulement le dossier de l'espace
                $dossier = self::dossierFichiers((string)$e['code']); $base = self::fichiers() . '/' . $dossier;
                if (is_dir($base)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
                for ($i = 0; $i < $z->numFiles; $i++) {
                    if (!preg_match('#^fichiers/([A-Za-z0-9_-]+)/([A-Za-z0-9._-]+)$#', (string)$z->getNameIndex($i), $m) || $m[1] !== $dossier) continue;
                    if (!is_dir($base)) @mkdir($base, 0775, true);
                    file_put_contents($base . '/' . $m[2], (string)$z->getFromIndex($i)); $nf++;
                }
            }
        } finally { $z->close(); @unlink($zf); }
        Store::reset(); if ($e['portee'] === 'espace') Activite::oublier(Store::prefix());
        return ['tables' => (int)($c['tables'] ?? 0), 'instructions' => $n, 'fichiers' => $nf];
    }
    /** Verrou d'écriture de la base : un seul espace restauré à la fois, et pas d'écriture concurrente pendant l'opération. */
    public static function exclusif(callable $f) {
        $pdo = Store::pdo(); $verrou = 'siraj_write_' . substr(md5(Store::racine() . json_encode(conf('db', []))), 0, 8);
        if (!$pdo->query("SELECT GET_LOCK('$verrou', 25)")->fetchColumn()) throw new SauvegardesErreur('Le serveur est occupé, réessayez dans un instant');
        try { return $f(); } finally { $pdo->query("DO RELEASE_LOCK('$verrou')"); }
    }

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
        $bon = fn(string $t) => in_array($t, $permis ?? [], true);
        foreach (explode("\n", $sql) as $l) {
            $l = trim($l); if ($l === '' || strpos($l, '--') === 0) continue; $ok = false;
            if (preg_match('/^SET NAMES utf8mb4;$|^SET FOREIGN_KEY_CHECKS=[01];$/', $l)) $ok = true;
            elseif (preg_match('/^DROP TABLE IF EXISTS `(' . $r . '[A-Za-z0-9_]+)`;$/', $l, $m)) $ok = $bon($m[1]);
            elseif (preg_match('/^CREATE TABLE `(' . $r . '[A-Za-z0-9_]+)` \(/', $l, $m)) $ok = $bon($m[1]) && substr_count($l, ';') === 1 && substr($l, -1) === ';' && !preg_match('/\b(DROP|GRANT|TRIGGER|PROCEDURE|FUNCTION|DATABASE|OUTFILE|LOAD_FILE)\b/i', $l);
            elseif (preg_match('/^INSERT INTO `(' . $r . '[A-Za-z0-9_]+)` VALUES /', $l, $m)) $ok = $bon($m[1]) && substr($l, -1) === ';' && self::valeursValides(substr($l, strlen($m[0]), -1));
            if (!$ok) throw new SauvegardesErreur('Sauvegarde refusée : contenu inattendu dans le fichier');
            $out[] = $l;
        }
        return $out;
    }
    /** Restauration par l'éditeur (console de l'application) : UNE entreprise à la fois, nom retapé, mêmes garde-fous que la direction. Une sauvegarde « tous » (globale) ne se restaure pas en un clic. */
}
