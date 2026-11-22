<?php
/** Appel (présences) : présent / absent / retard / justifié ; visible par les parents ; notifie les absences. Miroir de Presences.gs. */
final class Presences {
    const STATUTS = ['present', 'absent', 'retard', 'justifie'];
    private static function mayMark(array $user, array $s): bool {
        if (Users::has($user, 'planning')) return true;
        return $user['role'] === 'prof' && ($s['prof_id'] === $user['id'] || (Groups::get($s['groupe_id'])['prof_id'] ?? null) === $user['id']);
    }
    public static function sheet(array $user, $seanceId): array {
        $s = Seances::get($seanceId); if (!$s || !self::mayMark($user, $s)) throw httpErr('Séance introuvable', 'FORBIDDEN');
        $g = Groups::get($s['groupe_id']); $pres = array_filter(Store::readTable('Presences'), fn($p) => $p['seance_id'] === $seanceId);
        $ins = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['groupe_id'] === $s['groupe_id'] && $i['statut'] === 'active' && $i['debut'] <= $s['date'] && ($i['fin'] === '' || $i['fin'] >= $s['date']));
        $by = []; foreach (Students::list() as $e) $by[$e['id']] = $e; $eleves = [];
        foreach ($ins as $i) { if (!isset($by[$i['eleve_id']])) continue; $p = null; foreach ($pres as $x) if ($x['eleve_id'] === $i['eleve_id']) { $p = $x; break; } $eleves[] = ['id' => $i['eleve_id'], 'nom_complet' => Students::full($by[$i['eleve_id']]), 'statut' => $p ? $p['statut'] : '', 'note' => $p ? $p['note'] : '']; }
        usort($eleves, fn($a, $b) => Format::cmp($a['nom_complet'], $b['nom_complet']));
        return ['seance' => $s, 'groupe' => $g['nom'], 'eleves' => $eleves];
    }
    public static function mark(array $user, $seanceId, $items): array {
        $s = Seances::get($seanceId); if (!$s || !self::mayMark($user, $s)) throw httpErr('Séance introuvable', 'FORBIDDEN');
        if ($s['statut'] === 'annulee') throw httpErr('Séance annulée');
        if ($s['date'] > Dates::today()) throw httpErr("Impossible de faire l'appel d'une séance à venir");
        $rows = Store::readTable('Presences'); $absents = [];
        foreach (($items ?: []) as $it) {
            if (!in_array($it['statut'] ?? '', self::STATUTS, true)) continue;
            $k = null; foreach ($rows as $j => $x) if ($x['seance_id'] === $seanceId && $x['eleve_id'] === ($it['eleve_id'] ?? null)) $k = $j;
            $wasAbsent = $k !== null && in_array($rows[$k]['statut'], ['absent', 'justifie'], true);
            if ($k === null) { $rows[] = ['id' => newId('P'), 'seance_id' => $seanceId, 'eleve_id' => (string)$it['eleve_id'], 'statut' => '', 'note' => '']; $k = count($rows) - 1; }
            $rows[$k]['statut'] = $it['statut']; $rows[$k]['note'] = Format::clip($it['note'] ?? '', 120);
            if (in_array($it['statut'], ['absent', 'justifie'], true) && !$wasAbsent) $absents[] = $it['eleve_id'];
        }
        Store::writeTable('Presences', $rows);
        $all = Seances::list(); foreach ($all as $k => $x) if ($x['id'] === $seanceId && $x['statut'] === 'prevue') { $all[$k]['statut'] = 'faite'; Store::writeTable('Seances', $all); }
        foreach ($absents as $eid) { $e = Students::get($eid); if ($e && $e['parent_id'] !== '') Notify::toUsers([$e['parent_id']], 'absence', ['e' => $e['prenom'] ?: $e['nom'], 'g' => Groups::get($s['groupe_id'])['nom'] ?? null, 'd' => $s['date']], ['cle' => 'abs_' . $seanceId . '_' . $eid]); }
        Billing::sync(['groupe_id' => $s['groupe_id']]);
        return ['ok' => true, 'absents' => count($absents)];
    }
    public static function ofStudent(array $user, $eleveId, $groupeId): array {
        Students::must($user, $eleveId); $seances = []; foreach (Seances::list() as $s) $seances[$s['id']] = $s; $groups = []; foreach (Groups::list() as $g) $groups[$g['id']] = $g['nom'];
        $rows = array_filter(Store::readTable('Presences'), fn($p) => $p['eleve_id'] === $eleveId && isset($seances[$p['seance_id']]) && (!$groupeId || $seances[$p['seance_id']]['groupe_id'] === $groupeId));
        if ($user['role'] === 'prof') $rows = array_filter($rows, function ($p) use ($seances, $user) { $g = Groups::get($seances[$p['seance_id']]['groupe_id']); return $g && $g['prof_id'] === $user['id']; });
        $list = []; foreach ($rows as $p) { $s = $seances[$p['seance_id']]; $list[] = ['date' => $s['date'], 'debut' => $s['debut'], 'groupe' => $groups[$s['groupe_id']] ?? '', 'groupe_id' => $s['groupe_id'], 'statut' => $p['statut'], 'note' => $p['note']]; }
        usort($list, fn($a, $b) => strcmp($b['date'], $a['date']));
        $c = ['present' => 0, 'absent' => 0, 'retard' => 0, 'justifie' => 0]; foreach ($list as $x) $c[$x['statut']]++;
        return ['liste' => array_slice($list, 0, 120), 'compte' => $c, 'total' => count($list)];
    }
}
