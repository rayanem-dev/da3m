<?php
/** Suivi pédagogique : évaluation mensuelle (points forts, difficultés, objectifs) et notes de contrôles. Miroir de Suivi.gs. */
final class Suivi {
    private static function isProfOf(array $user, $groupeId): bool { $g = Groups::get($groupeId); return $g !== null && ($g['prof_id'] === $user['id'] || Users::has($user, 'groupes')); }
    public static function saveEval(array $user, ?array $o): array {
        $o = $o ?? []; $e = Students::get($o['eleve_id'] ?? null); $g = Groups::get($o['groupe_id'] ?? null); if (!$e || !$g) throw httpErr('Élève ou groupe introuvable');
        if (!self::isProfOf($user, $g['id']) || ($user['role'] !== 'prof' && !Users::has($user, 'groupes'))) throw httpErr('Accès refusé', 'FORBIDDEN');
        if (!Dates::isMonthKey($o['mois'] ?? null)) throw httpErr('Mois invalide (AAAA-MM)');
        $rows = Store::readTable('Suivis'); $i = null; foreach ($rows as $k => $x) if ($x['eleve_id'] === $e['id'] && $x['groupe_id'] === $g['id'] && $x['mois'] === $o['mois']) $i = $k;
        $was = $i !== null && $rows[$i]['publie'] === '1';
        if ($i === null) { $rows[] = ['id' => newId('V'), 'eleve_id' => $e['id'], 'groupe_id' => $g['id'], 'mois' => $o['mois']]; $i = count($rows) - 1; }
        $raw = $o['note20'] ?? ''; $n = ($raw === '' || $raw === null) ? '' : Format::num($raw, NAN); if ($n !== '' && (!is_finite($n) || $n < 0 || $n > 20)) throw httpErr('Note : entre 0 et 20');
        $s = $rows[$i]; $s['auteur_id'] = $user['id']; $s['note20'] = $n === '' ? '' : Format::s($n); $s['appreciation'] = Format::clip($o['appreciation'] ?? '', 40); $s['forts'] = Format::clip($o['forts'] ?? '', 600); $s['difficultes'] = Format::clip($o['difficultes'] ?? '', 600); $s['objectifs'] = Format::clip($o['objectifs'] ?? '', 600);
        $s['publie'] = !empty($o['publie']) ? '1' : '0'; $s['date'] = Dates::today(); $rows[$i] = $s; Store::writeTable('Suivis', $rows);
        if ($s['publie'] === '1' && !$was && $e['parent_id'] !== '') Notify::toUsers([$e['parent_id']], 'evaluation', ['e' => $e['prenom'] ?: $e['nom'], 'mois' => $o['mois']], ['cle' => 'eval_' . $s['id']]);
        return $s;
    }
    public static function evalsOf(array $user, $eleveId): array {
        Students::must($user, $eleveId); $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u['nom']; $groups = []; foreach (Groups::list() as $g) $groups[$g['id']] = $g;
        $rows = array_filter(Store::readTable('Suivis'), fn($s) => $s['eleve_id'] === $eleveId);
        if ($user['role'] === 'parent') $rows = array_filter($rows, fn($s) => $s['publie'] === '1'); elseif ($user['role'] === 'prof') $rows = array_filter($rows, fn($s) => isset($groups[$s['groupe_id']]) && $groups[$s['groupe_id']]['prof_id'] === $user['id']);
        $out = array_values(array_map(fn($s) => array_merge($s, ['auteur' => $users[$s['auteur_id']] ?? '', 'groupe' => isset($groups[$s['groupe_id']]) ? $groups[$s['groupe_id']]['nom'] : '?']), $rows));
        usort($out, fn($a, $b) => strcmp($b['mois'], $a['mois'])); return $out;
    }
    public static function saveNotes(array $user, ?array $o): array {
        $o = $o ?? []; $g = Groups::get($o['groupe_id'] ?? null); if (!$g || !self::isProfOf($user, $g['id'])) throw httpErr('Accès refusé', 'FORBIDDEN');
        $titre = Format::clip($o['titre'] ?? '', 80); if ($titre === '') throw httpErr('Titre du contrôle obligatoire');
        $date = Dates::isDate($o['date'] ?? null) ? $o['date'] : Dates::today(); $sur = Format::num($o['sur'] ?? '', 20); $coef = Format::num($o['coef'] ?? '', 1); if ($sur <= 0 || $sur > 100) throw httpErr('Barème invalide');
        $rows = Store::readTable('Notes'); $n = 0; $same = fn($x, $it) => $x['groupe_id'] === $g['id'] && $x['eleve_id'] === ($it['eleve_id'] ?? null) && $x['titre'] === $titre && $x['date'] === $date;
        foreach (($o['notes'] ?? []) as $it) {
            if (!array_key_exists('note', $it) || $it['note'] === '' || $it['note'] === null) { $rows = array_values(array_filter($rows, fn($r) => !$same($r, $it))); continue; }
            $v = Format::num($it['note'], NAN); if (!is_finite($v) || $v < 0 || $v > $sur) throw httpErr('Note invalide (0 à ' . Format::s($sur) . ')');
            $k = null; foreach ($rows as $j => $x) if ($same($x, $it)) $k = $j;
            if ($k === null) { $rows[] = ['id' => newId('O'), 'groupe_id' => $g['id'], 'eleve_id' => (string)$it['eleve_id'], 'titre' => $titre, 'date' => $date]; $k = count($rows) - 1; }
            $rows[$k]['note'] = Format::s($v); $rows[$k]['sur'] = Format::s($sur); $rows[$k]['coef'] = Format::s($coef); $rows[$k]['auteur_id'] = $user['id']; $n++;
        }
        Store::writeTable('Notes', $rows); return ['enregistrees' => $n];
    }
    public static function notesOf(array $user, $eleveId): array {
        Students::must($user, $eleveId); $groups = []; foreach (Groups::list() as $g) $groups[$g['id']] = $g;
        $rows = array_filter(Store::readTable('Notes'), fn($n) => $n['eleve_id'] === $eleveId && isset($groups[$n['groupe_id']]));
        if ($user['role'] === 'prof') $rows = array_filter($rows, fn($n) => $groups[$n['groupe_id']]['prof_id'] === $user['id']);
        $list = array_values(array_map(fn($n) => ['id' => $n['id'], 'groupe_id' => $n['groupe_id'], 'groupe' => $groups[$n['groupe_id']]['nom'], 'titre' => $n['titre'], 'date' => $n['date'], 'note' => Format::n($n['note']), 'sur' => Format::n($n['sur']), 'coef' => Format::n((float)$n['coef'] ?: 1), 'sur20' => Format::n(round((float)$n['note'] / (float)$n['sur'] * 200) / 10)], $rows));
        usort($list, fn($a, $b) => strcmp($a['date'], $b['date'])); $moy = [];
        foreach ($list as $n) { $m = $moy[$n['groupe_id']] ?? ['groupe' => $n['groupe'], 's' => 0.0, 'c' => 0.0]; $m['s'] += $n['sur20'] * $n['coef']; $m['c'] += $n['coef']; $moy[$n['groupe_id']] = $m; }
        return ['notes' => $list, 'moyennes' => array_values(array_map(fn($k, $m) => ['groupe_id' => (string)$k, 'groupe' => $m['groupe'], 'moyenne' => Format::n(round($m['s'] / $m['c'] * 10) / 10)], array_keys($moy), $moy))];
    }
    public static function notesOfGroup(array $user, $groupeId): array {
        $g = Groups::get($groupeId); if (!$g || !self::isProfOf($user, $g['id'])) throw httpErr('Accès refusé', 'FORBIDDEN'); $by = [];
        foreach (Store::readTable('Notes') as $n) { if ($n['groupe_id'] !== $groupeId) continue; $k = $n['titre'] . '|' . $n['date']; if (!isset($by[$k])) $by[$k] = ['titre' => $n['titre'], 'date' => $n['date'], 'sur' => Format::n($n['sur']), 'coef' => Format::n($n['coef']), 'notes' => []]; $by[$k]['notes'][$n['eleve_id']] = Format::n($n['note']); }
        $l = array_values($by); usort($l, fn($a, $b) => strcmp($b['date'], $a['date'])); foreach ($l as $k => $x) $l[$k]['notes'] = (object)$x['notes']; return $l;
    }
}
