<?php
/** Demandes d'essai déposées depuis la page d'accueil : suivies dans la console de l'éditeur, transformées en école en essai en un clic. Miroir de Prospects.gs. */
final class Prospects {
    private static function all(): array { return Store::withMaster(fn() => Store::readTable('Prospects')); }
    private static function save(array $rows): void { Store::withMaster(fn() => Store::writeTable('Prospects', array_values($rows))); }
    public static function soumettre(?array $raw): array {
        $raw = $raw ?? []; if (Format::clip($raw['site'] ?? '', 50) !== '') return ['ok' => true]; // champ piège (robot)
        $ecole = Format::clip($raw['ecole'] ?? '', 80); $email = Format::email($raw['email'] ?? '');
        if (mb_strlen($ecole) < 2) throw httpErr('Indiquez le nom de votre école'); if ($email === '') throw httpErr('Adresse e-mail invalide');
        if (!Format::allow('PROSP_RL', 30, 3600)) throw httpErr('Trop de demandes pour le moment, réessayez plus tard');
        $rows = self::all(); $stamp = gmdate('Y-m-d H:i'); $open = null; foreach ($rows as $k => $p) if ($p['email'] === $email && in_array($p['statut'], ['nouveau', 'contacté'], true)) $open = $k;
        $data = ['ecole' => $ecole, 'nom' => Format::clip($raw['nom'] ?? '', 80), 'tel' => Format::clip($raw['tel'] ?? '', 30), 'message' => Format::clip($raw['message'] ?? '', 1000)]; $isNew = $open === null;
        if (!$isNew) { foreach ($data as $k => $v) if ($v !== '') $rows[$open][$k] = $v; $rows[$open]['date'] = $stamp; }
        else $rows[] = ['id' => newId('P'), 'date' => $stamp, 'ecole' => $ecole, 'nom' => $data['nom'], 'email' => $email, 'tel' => $data['tel'], 'message' => $data['message'], 'statut' => 'nouveau', 'note' => '', 'client' => ''];
        self::save($rows);
        if ($isNew) { try { $to = Store::withMaster(fn() => Tenants::contact()['email']); if ($to) Mail::send(['to' => $to, 'replyTo' => $email, 'subject' => "[Siraj] Demande d'essai — " . $ecole, 'body' => "Nouvelle demande d'essai\n\nÉcole : " . $ecole . "\nContact : " . $data['nom'] . ' <' . $email . ">\nTéléphone : " . $data['tel'] . "\n\n" . $data['message']]); } catch (Throwable $e) { error_log('Prospect non notifié : ' . $e->getMessage()); } }
        return ['ok' => true];
    }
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
