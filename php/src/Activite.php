<?php
/**
 * Journal d'activité d'une école : qui a fait quoi et quand (toute écriture passe par Rpc::call, un seul crochet).
 * Ne garde que : date, personne (identifiant, nom, rôle), action (nom de la fonction) et l'identifiant visé s'il y en a un :
 * jamais le contenu saisi, jamais de mot de passe. Table propre à Siraj PHP, créée à la demande dans chaque école.
 */
final class Activite {
    const SANS_TRACE = ['notifsRead', 'thread', 'rappelsRun', 'syncBilling', 'logout', 'boot'];
    const DUREE_JOURS = 400; const MAX = 400;
    private static array $prets = [];
    public static function oublier(string $prefix): void { unset(self::$prets[$prefix]); }
    private static function table(): string { return Store::t('activite'); }
    private static function ensure(): void {
        $k = Store::prefix(); if (isset(self::$prets[$k])) return;
        Store::pdo()->exec('CREATE TABLE IF NOT EXISTS ' . self::table() . " (\n  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,\n  `ts` INT UNSIGNED NOT NULL,\n  `uid` VARCHAR(40) NOT NULL DEFAULT '',\n  `nom` VARCHAR(80) NOT NULL DEFAULT '',\n  `role` VARCHAR(16) NOT NULL DEFAULT '',\n  `action` VARCHAR(48) NOT NULL,\n  `cible` VARCHAR(64) NOT NULL DEFAULT '',\n  `support` TINYINT NOT NULL DEFAULT 0,\n  KEY `ts` (`ts`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$prets[$k] = true;
    }
    /** Identifiant visé : premier argument qui ressemble à un identifiant (jamais un texte libre). */
    private static function cible(array $args): string {
        $c = $args[0] ?? null; if (is_array($c)) $c = $c['id'] ?? ($c['eleve_id'] ?? ($c['groupe_id'] ?? ($c['seance_id'] ?? null)));
        return is_string($c) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $c) ? $c : '';
    }
    public static function trace(?array $user, string $action, array $args): void {
        if (!$user || in_array($action, self::SANS_TRACE, true)) return;
        try {
            self::ensure();
            Store::pdo()->prepare('INSERT INTO ' . self::table() . ' (ts,uid,nom,role,action,cible,support) VALUES (?,?,?,?,?,?,?)')
                ->execute([time(), mb_substr((string)$user['id'], 0, 40), mb_substr((string)$user['nom'], 0, 80), (string)$user['role'], mb_substr($action, 0, 48), self::cible($args), !empty($user['_support']) ? 1 : 0]);
            if (random_int(1, 200) === 1) Store::pdo()->prepare('DELETE FROM ' . self::table() . ' WHERE ts<?')->execute([time() - self::DUREE_JOURS * 86400]);
        } catch (Throwable $e) { error_log('Journal d\'activité : ' . get_class($e)); }
    }
    /** Consultation (direction) : filtres facultatifs personne, action, du, au (AAAA-MM-JJ). */
    public static function liste(array $u, $f): array {
        if ($u['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        self::ensure(); $f = is_array($f) ? $f : []; $w = ['1=1']; $a = [];
        if (!empty($f['uid']) && is_string($f['uid'])) { $w[] = 'uid=?'; $a[] = $f['uid']; }
        if (!empty($f['action']) && is_string($f['action']) && preg_match('/^[A-Za-z]{1,48}$/', $f['action'])) { $w[] = 'action=?'; $a[] = $f['action']; }
        if (!empty($f['du']) && Dates::isDate($f['du'])) { $w[] = 'ts>=?'; $a[] = strtotime($f['du'] . ' 00:00:00'); }
        if (!empty($f['au']) && Dates::isDate($f['au'])) { $w[] = 'ts<=?'; $a[] = strtotime($f['au'] . ' 23:59:59'); }
        $s = Store::pdo()->prepare('SELECT ts,uid,nom,role,action,cible,support FROM ' . self::table() . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT ' . self::MAX);
        $s->execute($a); $rows = [];
        foreach ($s->fetchAll() as $r) $rows[] = ['date' => gmdate('Y-m-d\TH:i:s\Z', (int)$r['ts']), 'uid' => $r['uid'], 'nom' => $r['nom'], 'role' => $r['role'], 'action' => $r['action'], 'cible' => $r['cible'], 'support' => (int)$r['support'] === 1];
        $acts = Store::pdo()->query('SELECT DISTINCT action FROM ' . self::table() . ' ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
        return ['lignes' => $rows, 'actions' => $acts, 'max' => self::MAX];
    }
}
