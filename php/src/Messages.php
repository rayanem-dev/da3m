<?php
/** Messagerie par élève : le parent écrit à l'administration ; l'administration et les profs écrivent au parent. Miroir de Messages.gs. */
final class Messages {
    private static function mayStaff(array $u): bool { return Users::has($u, 'messages'); }
    private static function profSees(array $m): bool { return $m['prof_voit'] === '1'; }
    private static function visibleRows(array $user, $eleveId): array {
        $rows = array_values(array_filter(Store::readTable('Messages'), fn($m) => $m['eleve_id'] === $eleveId));
        if ($user['role'] === 'prof') $rows = array_values(array_filter($rows, fn($m) => $m['de_id'] === $user['id'] || self::profSees($m)));
        usort($rows, fn($a, $b) => strcmp($a['date'], $b['date'])); return $rows;
    }
    public static function threads(array $user): array {
        $eleves = Students::visible($user); if ($user['role'] !== 'parent' && !self::mayStaff($user) && $user['role'] !== 'prof') throw httpErr('Accès refusé', 'FORBIDDEN');
        $all = Store::readTable('Messages'); $out = [];
        foreach ($eleves as $e) {
            $rows = array_values(array_filter($all, fn($m) => $m['eleve_id'] === $e['id']));
            if ($user['role'] === 'prof') $rows = array_values(array_filter($rows, fn($m) => $m['de_id'] === $user['id'] || self::profSees($m)));
            if (!$rows && $user['role'] !== 'parent') continue;
            usort($rows, fn($a, $b) => strcmp($a['date'], $b['date'])); $last = $rows ? $rows[count($rows) - 1] : null;
            $unread = count(array_filter($rows, fn($m) => $m['lu'] !== '1' && ($user['role'] === 'parent' ? $m['vers'] === 'parent' : (self::mayStaff($user) ? $m['vers'] === 'admin' : false))));
            $out[] = ['eleve_id' => $e['id'], 'eleve' => Students::full($e), 'dernier' => $last ? mb_substr($last['texte'], 0, 80) : '', 'date' => $last ? $last['date'] : '', 'non_lus' => $unread];
        }
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date'])); return $out;
    }
    public static function thread(array $user, $eleveId): array {
        Students::must($user, $eleveId); $rows = Store::readTable('Messages'); $changed = false; $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u;
        foreach ($rows as $k => $m) if ($m['eleve_id'] === $eleveId && $m['lu'] !== '1' && (($user['role'] === 'parent' && $m['vers'] === 'parent') || (self::mayStaff($user) && $m['vers'] === 'admin'))) { $rows[$k]['lu'] = '1'; $changed = true; }
        if ($changed) Store::writeTable('Messages', $rows);
        return array_map(fn($m) => ['id' => $m['id'], 'de' => isset($users[$m['de_id']]) ? $users[$m['de_id']]['nom'] : '?', 'de_role' => $m['de_role'], 'vers' => $m['vers'], 'texte' => $m['texte'], 'date' => $m['date'], 'prof_voit' => $m['prof_voit'] === '1', 'moi' => $m['de_id'] === $user['id']], self::visibleRows($user, $eleveId));
    }
    public static function send(array $user, ?array $o): array {
        $o = $o ?? []; $e = Students::must($user, $o['eleve_id'] ?? null); $texte = Format::clip($o['texte'] ?? '', 2000); if ($texte === '') throw httpErr('Message vide');
        if (!Format::allow('MSG_' . Store::tenantCode() . '_' . $user['id'], 40, 3600)) throw httpErr('Trop de messages : réessayez plus tard');
        $p = Params::get();
        if ($user['role'] === 'parent') { $vers = 'admin'; $pv = $p['prof_voit_messages'] === '1' ? '1' : '0'; }
        elseif ($user['role'] === 'prof') { $vers = 'parent'; $pv = '1'; }
        elseif (self::mayStaff($user)) { $vers = 'parent'; $pv = !empty($o['prof_voit']) ? '1' : '0'; }
        else throw httpErr('Accès refusé', 'FORBIDDEN');
        $m = ['id' => newId('G'), 'eleve_id' => $e['id'], 'de_id' => $user['id'], 'de_role' => $user['role'], 'vers' => $vers, 'texte' => $texte, 'date' => Dates::now(), 'lu' => '0', 'prof_voit' => $pv];
        $rows = Store::readTable('Messages'); $rows[] = $m; Store::writeTable('Messages', $rows);
        if ($vers === 'admin') Notify::toStaff('messages', 'message', ['de' => $user['nom']], ['sans_email' => false]); elseif ($e['parent_id'] !== '') Notify::toUsers([$e['parent_id']], 'message', ['de' => $user['nom']]);
        return $m;
    }
    public static function setProfVoit(array $actor, $id, $v): bool {
        if (!self::mayStaff($actor)) throw httpErr('Accès refusé', 'FORBIDDEN'); $rows = Store::readTable('Messages'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Message introuvable'); $rows[$i]['prof_voit'] = $v ? '1' : '0'; Store::writeTable('Messages', $rows); return true;
    }
    public static function unread(array $user): int {
        $rows = array_filter(Store::readTable('Messages'), fn($m) => $m['lu'] !== '1');
        if ($user['role'] === 'parent') { $ids = array_column(Students::visible($user), 'id'); return count(array_filter($rows, fn($m) => $m['vers'] === 'parent' && in_array($m['eleve_id'], $ids, true))); }
        if (self::mayStaff($user)) return count(array_filter($rows, fn($m) => $m['vers'] === 'admin'));
        return 0;
    }
}
