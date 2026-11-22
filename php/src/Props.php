<?php
/** « Propriétés du script » : petites valeurs durables (clé → texte), communes à toutes les écoles (les clés portent le code de l'école). */
final class Props {
    public static function get(string $k): ?string { $s = Store::pdo()->prepare('SELECT v FROM ' . Store::t('props') . ' WHERE k=?'); $s->execute([$k]); $v = $s->fetchColumn(); return $v === false ? null : (string)$v; }
    public static function set(string $k, string $v): void { Store::pdo()->prepare('INSERT INTO ' . Store::t('props') . ' (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]); }
    public static function delete(string $k): void { Store::pdo()->prepare('DELETE FROM ' . Store::t('props') . ' WHERE k=?')->execute([$k]); }
    public static function prefix(string $p): array { $s = Store::pdo()->prepare('SELECT k,v FROM ' . Store::t('props') . ' WHERE k LIKE ?'); $s->execute([addcslashes($p, '%_\\') . '%']); $o = []; foreach ($s->fetchAll() as $r) $o[$r['k']] = (string)$r['v']; return $o; }
}
