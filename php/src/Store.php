<?php
/**
 * Accès à la base MySQL : une table par « onglet » de la version Apps Script (mêmes noms, mêmes colonnes).
 * Base PARTAGÉE avec d'autres applications : toutes les tables de Siraj commencent par « siraj_ » (config « table_prefix »).
 * Chaque école a son jeu de tables : siraj_c_<code>_eleves… ; l'espace principal (éditeur, annuaire) : siraj_eleves… n'existe pas, seulement siraj_users, siraj_params, siraj_clients, siraj_prospects.
 */
final class Store {
    private static ?PDO $pdo = null;
    private static array $memo = [];
    private static string $prefix = '';   // préfixe de l'école courante (« c_amal_ ») ; vide = espace principal
    private static string $code = '';
    /** Tables communes à toutes les écoles. */
    const GLOBALES = ['clients', 'prospects', 'cache', 'props'];
    public static function racine(): string { return (string)conf('table_prefix', 'siraj_'); }
    public static function prefix(): string { return self::$prefix; }
    public static function tenantCode(): string { return self::$code; }
    public static function tenantId(): string { return self::$prefix; }
    public static function setTenant(string $code, string $prefix): void {
        if (!preg_match('/^(c_[a-z0-9_-]{2,20}_)?$/', $prefix)) throw new InvalidArgumentException('Préfixe invalide');
        if ($prefix !== self::$prefix) self::$memo = [];
        self::$prefix = $prefix; self::$code = $code;
    }
    public static function t(string $name): string {
        $n = strtolower($name);
        return '`' . self::racine() . (in_array($n, self::GLOBALES, true) ? '' : self::$prefix) . $n . '`';
    }
    public static function pdo(): PDO {
        if (!self::$pdo) {
            $c = conf('db');
            $dsn = 'mysql:host=' . ($c['host'] ?? 'localhost') . ';' . (isset($c['port']) ? 'port=' . $c['port'] . ';' : '') . 'dbname=' . $c['name'] . ';charset=utf8mb4';
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
            self::$pdo->exec("SET time_zone = '+00:00'");
        }
        return self::$pdo;
    }
    public static function reset(): void { self::$memo = []; }
    public static function flushLocal(): void { self::$memo = []; }
    /** Exécute fn dans l'espace principal (annuaire, compte suprême), puis revient à l'école courante. */
    public static function withMaster(callable $fn) {
        $p = self::$prefix; $c = self::$code; self::setTenant('', '');
        try { return $fn(); } finally { self::setTenant($c, $p); }
    }
    private static function table(string $name): string {
        if (!isset(CFG()['TABLES'][$name])) throw new InvalidArgumentException("Table inconnue : $name");
        return self::t($name);
    }
    public static function readTable(string $name): array {
        $k = self::$prefix . '|' . $name;
        if (isset(self::$memo[$k])) return self::$memo[$k];
        $cols = CFG()['TABLES'][$name];
        $rows = self::pdo()->query('SELECT `' . implode('`,`', $cols) . '` FROM ' . self::table($name) . ' ORDER BY seq')->fetchAll();
        $out = [];
        foreach ($rows as $r) { $o = []; foreach ($cols as $c) $o[$c] = (string)($r[$c] ?? ''); $out[] = $o; }
        return self::$memo[$k] = $out;
    }
    /** Remplace le contenu de la table (comme Store.writeTable) ; sans effet si rien n'a changé. */
    public static function writeTable(string $name, array $objs): void {
        $cols = CFG()['TABLES'][$name];
        $new = [];
        foreach ($objs as $o) { $r = []; foreach ($cols as $c) $r[] = isset($o[$c]) ? (string)$o[$c] : ''; $new[] = $r; }
        $cur = array_map('array_values', self::readTable($name));
        if ($cur === $new) return;
        $pdo = self::pdo(); $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $same = 0; $n = min(count($cur), count($new));
            while ($same < $n && $cur[$same] === $new[$same]) $same++;
            if ($same === 0) $pdo->exec('DELETE FROM ' . self::table($name));
            else $pdo->exec('DELETE FROM ' . self::table($name) . ' WHERE seq > (SELECT m FROM (SELECT seq AS m FROM ' . self::table($name) . ' ORDER BY seq LIMIT 1 OFFSET ' . ($same - 1) . ') t)');
            $ins = array_slice($new, $same);
            if ($ins) {
                $ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
                foreach (array_chunk($ins, 200) as $chunk) {
                    $st = $pdo->prepare('INSERT INTO ' . self::table($name) . ' (`' . implode('`,`', $cols) . '`) VALUES ' . implode(',', array_fill(0, count($chunk), $ph)));
                    $st->execute(array_merge(...$chunk));
                }
            }
            if ($own && $pdo->inTransaction()) $pdo->commit();
        } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); self::$memo = []; throw $e; }
        self::$memo[self::$prefix . '|' . $name] = array_map(function ($r) use ($cols) { return array_combine($cols, $r); }, $new);
    }
    /** Verrou global pour toute écriture (transaction + verrou nommé : une seule écriture à la fois). */
    public static function withLock(callable $fn) {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();
        $nom = 'siraj_write_' . substr(md5(self::racine() . json_encode(conf('db', []))), 0, 8);
        $ok = $pdo->query("SELECT GET_LOCK('$nom', 25)")->fetchColumn();
        if (!$ok) throw httpErr('Le serveur est occupé, réessayez dans un instant');
        $pdo->beginTransaction();
        try { $r = $fn(); if ($pdo->inTransaction()) $pdo->commit(); return $r; }
        catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); self::$memo = []; throw $e; }
        finally { $pdo->query("DO RELEASE_LOCK('$nom')"); }
    }
}
