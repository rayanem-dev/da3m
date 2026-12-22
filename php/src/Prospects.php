<?php
/** Demandes d'essai (reçues par la vitrine JawlaDev, plus de dépôt public ici) : suivies dans la console de l'éditeur, transformées en école en essai en un clic. Miroir de Prospects.gs. */
final class Prospects {
    private static function all(): array { return Store::withMaster(fn() => Store::readTable('Prospects')); }
    private static function save(array $rows): void { Store::withMaster(fn() => Store::writeTable('Prospects', array_values($rows))); }
    public static function list(array $user): array { Tenants::requireOwner($user); $l = self::all(); usort($l, fn($a, $b) => strcmp($b['date'], $a['date'])); return $l; }
    public static function update(array $user, $id, ?array $patch): array {
        Tenants::requireOwner($user); $patch = $patch ?? []; $rows = self::all(); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k; if ($i === null) throw httpErr('Demande introuvable');
        if (array_key_exists('statut', $patch)) { if (!in_array($patch['statut'], ['nouveau', 'contacté', 'converti', 'rejeté'], true)) throw httpErr('Statut invalide'); $rows[$i]['statut'] = $patch['statut']; }
        if (array_key_exists('note', $patch)) $rows[$i]['note'] = Format::clip($patch['note'], 500);
        self::save($rows); return $rows[$i];
    }
    public static function convertir(array $user, $id, ?array $o): array {
        Tenants::requireOwner($user); $o = $o ?? []; $p = null; foreach (self::all() as $x) if ($x['id'] === $id) $p = $x;
        if (!$p) throw httpErr('Demande introuvable'); if ($p['statut'] === 'converti') throw httpErr('Déjà transformée en école (' . $p['client'] . ')');
        $jours = max(1, min(365, (int)($o['jours'] ?? 0) ?: 30));
        $res = Tenants::create($user, ['code' => $o['code'] ?? '', 'nom' => $p['ecole'], 'admin_email' => $p['email'], 'admin_nom' => $p['nom'], 'admin_tel' => $p['tel'], 'contact' => $p['tel'], 'statut' => 'essai', 'plan' => $o['plan'] ?? 'mensuel', 'prix' => $o['prix'] ?? '', 'fin_licence' => Dates::addDays(Dates::today(), $jours)]);
        $rows = self::all(); foreach ($rows as $k => $x) if ($x['id'] === $id) { $rows[$k]['statut'] = 'converti'; $rows[$k]['client'] = $res['ecole']['code']; } self::save($rows);
        return $res;
    }
}
