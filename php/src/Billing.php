<?php
/**
 * Facturation : sessions (paquets de N séances), échéances par élève, paiements hors ligne, soldes, reçus numérotés. Miroir de Billing.gs.
 * Une échéance = un élève × un groupe × un cycle (session de N séances, mois, ou séance), calculé sur les séances non annulées du groupe.
 */
final class Billing {
    private static function N(array $g): float { return max(1, (float)$g['seances_session'] ?: 8); }
    private static function cycleKey(array $g, int $pos, array $s): string {
        $N = self::N($g);
        if ($g['facturation'] === 'mois') return substr($s['date'], 0, 7);
        if ($g['facturation'] === 'seance') return (string)($pos + 1);
        return (string)((int)floor($pos / $N) + 1);
    }
    private static function remiseOf(array $e, array $ins): float { return min(100, max(0, (float)$e['remise'] + (float)$ins['remise'])); }

    /** Recalcule les échéances (filtre : eleve_id, groupe_id). Les échéances figées (montant fixé à la main) gardent leur montant. */
    public static function sync(?array $filter = null): bool {
        $filter = $filter ?? []; $p = Params::get(); $prorata = $p['prorata'] === '1';
        $groups = array_filter(Groups::list(), fn($g) => $g['actif'] === '1' && $g['facturation'] !== 'libre' && (empty($filter['groupe_id']) || $g['id'] === $filter['groupe_id']));
        $eleves = []; foreach (Students::list() as $e) $eleves[$e['id']] = $e;
        $ins = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['statut'] === 'active' && $i['libre'] !== '1' && (empty($filter['eleve_id']) || $i['eleve_id'] === $filter['eleve_id']) && isset($eleves[$i['eleve_id']]) && $eleves[$i['eleve_id']]['actif'] === '1');
        $rows = Store::readTable('Echeances'); $byKey = []; foreach ($rows as $k => $r) $byKey[$r['eleve_id'] . '|' . $r['groupe_id'] . '|' . $r['cycle']] = $k;
        $seen = []; $changed = false;
        foreach ($groups as $g) {
            $ordered = Seances::ordered($g['id']); if (!$ordered) continue;
            $cycles = []; $order = [];
            foreach ($ordered as $pos => $s) { $k = self::cycleKey($g, $pos, $s); if (!isset($cycles[$k])) { $cycles[$k] = []; $order[] = $k; } $cycles[$k][] = $s; }
            $N = self::N($g); $tarif = (float)$g['tarif'];
            foreach ($ins as $i) {
                if ($i['groupe_id'] !== $g['id']) continue; $e = $eleves[$i['eleve_id']];
                foreach ($order as $k) {
                    $list = $cycles[$k];
                    $before = count(array_filter($list, fn($s) => $s['date'] < $i['debut']));
                    $after = $i['fin'] !== '' ? count(array_filter($list, fn($s) => $s['date'] > $i['fin'])) : 0;
                    $total = $g['facturation'] === 'session' ? max($N, count($list)) : ($g['facturation'] === 'seance' ? 1 : count($list));
                    $nb = $total - $before - $after; if ($nb <= 0) continue;
                    $du = $tarif;
                    if ($g['facturation'] !== 'seance' && $prorata && $nb < $total) $du = Format::rnd($tarif * $nb / $total);
                    $r = self::remiseOf($e, $i); if ($r) $du = Format::rnd($du * (1 - $r / 100));
                    $key = $i['eleve_id'] . '|' . $g['id'] . '|' . $k; $seen[$key] = 1;
                    $first = $list[0]['date']; $last = $list[count($list) - 1]['date']; $start = $first < $i['debut'] ? $i['debut'] : $first;
                    if (!isset($byKey[$key])) { $rows[] = ['id' => newId('Q'), 'eleve_id' => $i['eleve_id'], 'groupe_id' => $g['id'], 'cycle' => (string)$k, 'debut' => $start, 'fin' => $last, 'nb' => Format::s($nb), 'nb_total' => Format::s($total), 'du' => Format::s($du), 'libre' => '0', 'fige' => '0', 'rappel' => '', 'note' => '']; $byKey[$key] = count($rows) - 1; $changed = true; }
                    elseif ($rows[$byKey[$key]]['fige'] !== '1') {
                        $ex = &$rows[$byKey[$key]]; $nv = [$start, $last, Format::s($nb), Format::s($total), Format::s($du)];
                        if (implode('|', [$ex['debut'], $ex['fin'], $ex['nb'], $ex['nb_total'], $ex['du']]) !== implode('|', $nv)) { $ex['debut'] = $nv[0]; $ex['fin'] = $nv[1]; $ex['nb'] = $nv[2]; $ex['nb_total'] = $nv[3]; $ex['du'] = $nv[4]; $changed = true; }
                        unset($ex);
                    }
                }
            }
        }
        // Échéances qui n'existent plus : supprimées si rien n'a été payé, sinon figées.
        $paid = []; foreach (Store::readTable('Paiements') as $x) if ($x['annule'] !== '1' && $x['echeance_id'] !== '') $paid[$x['echeance_id']] = 1;
        $next = [];
        foreach ($rows as $r) {
            $inScope = (empty($filter['eleve_id']) || $r['eleve_id'] === $filter['eleve_id']) && (empty($filter['groupe_id']) || $r['groupe_id'] === $filter['groupe_id']);
            if (!$inScope || isset($seen[$r['eleve_id'] . '|' . $r['groupe_id'] . '|' . $r['cycle']])) { $next[] = $r; continue; }
            if (isset($paid[$r['id']])) { if ($r['fige'] !== '1') { $r['fige'] = '1'; $changed = true; } $next[] = $r; continue; }
            $changed = true;
        }
        if ($changed) Store::writeTable('Echeances', $next);
        return $changed;
    }
    /** Répartition des paiements : d'abord ceux rattachés à une échéance, puis le reste à la plus ancienne échéance impayée. */
    public static function allocate($eleveId): array {
        $ech = array_values(array_filter(Store::readTable('Echeances'), fn($r) => $r['eleve_id'] === $eleveId)); usort($ech, fn($a, $b) => strcmp($a['debut'], $b['debut']));
        $pays = array_filter(Store::readTable('Paiements'), fn($x) => $x['eleve_id'] === $eleveId && $x['annule'] !== '1'); $paye = []; $pool = 0.0; $duBy = [];
        foreach ($ech as $r) { $paye[$r['id']] = 0.0; $duBy[$r['id']] = (float)$r['du']; }
        foreach ($pays as $x) {
            $m = (float)$x['montant'];
            if ($x['echeance_id'] !== '' && isset($paye[$x['echeance_id']])) { $take = min($m, max(0, $duBy[$x['echeance_id']] - $paye[$x['echeance_id']])); $paye[$x['echeance_id']] += $take; $pool += $m - $take; }
            else $pool += $m;
        }
        foreach ($ech as $r) { if ($pool <= 0) continue; $take = min($pool, max(0, $duBy[$r['id']] - $paye[$r['id']])); $paye[$r['id']] += $take; $pool -= $take; }
        return ['paye' => $paye, 'surplus' => $pool, 'echeances' => $ech];
    }
    private static function statutOf(array $r, float $paye, string $today): string {
        $du = (float)$r['du']; $reste = max(0, $du - $paye);
        if ($reste <= 0) return 'paye';
        if ($r['debut'] < $today) return $paye > 0 ? 'partiel_retard' : 'retard';
        if ($r['debut'] <= Dates::addDays($today, 7)) return $paye > 0 ? 'partiel' : 'impaye';
        return $paye > 0 ? 'partiel' : 'a_venir';
    }
    public static function decorate(array $eleveIds): array {
        $today = Dates::today(); $out = []; $eleves = []; foreach (Students::list() as $e) $eleves[$e['id']] = $e; $groups = []; foreach (Groups::list() as $g) $groups[$g['id']] = $g;
        foreach ($eleveIds as $id) {
            $a = self::allocate($id);
            foreach ($a['echeances'] as $r) {
                $du = (float)$r['du']; $paye = $a['paye'][$r['id']] ?? 0.0; $e = $eleves[$id] ?? null; $g = $groups[$r['groupe_id']] ?? [];
                $out[] = ['id' => $r['id'], 'eleve_id' => $id, 'eleve' => $e ? Students::full($e) : '?', 'groupe_id' => $r['groupe_id'], 'groupe' => ($g['nom'] ?? '') ?: '?', 'cycle' => $r['cycle'], 'debut' => $r['debut'], 'fin' => $r['fin'], 'nb' => Format::n($r['nb']), 'nb_total' => Format::n($r['nb_total']), 'partielle' => (float)$r['nb'] < (float)$r['nb_total'],
                    'du' => Format::n($du), 'paye' => Format::n($paye), 'reste' => Format::n(max(0, $du - $paye)), 'statut' => self::statutOf($r, $paye, $today), 'fige' => $r['fige'] === '1', 'note' => $r['note'], 'parent_id' => $e ? $e['parent_id'] : ''];
            }
        }
        return $out;
    }
    public static function soldes(): array {
        $today = Dates::today(); $res = []; $ids = [];
        foreach (Store::readTable('Echeances') as $r) $ids[$r['eleve_id']] = 1;
        foreach (self::decorate(array_map('strval', array_keys($ids))) as $d) {
            if (!isset($res[$d['eleve_id']])) $res[$d['eleve_id']] = ['du' => 0, 'paye' => 0, 'reste' => 0, 'retard' => 0];
            if ($d['debut'] <= Dates::addDays($today, 7)) { $s = &$res[$d['eleve_id']]; $s['du'] += $d['du']; $s['paye'] += $d['paye']; $s['reste'] += $d['reste']; if ($d['debut'] < $today) $s['retard'] += $d['reste']; unset($s); }
        }
        return $res;
    }
    public static function mayView(array $user): bool { return Users::has($user, 'paiements') || Users::has($user, 'compta'); }
    public static function echeances(array $user, ?array $f): array {
        $f = $f ?? [];
        if ($user['role'] === 'parent') $ids = array_column(Students::visible($user), 'id');
        elseif (self::mayView($user)) $ids = !empty($f['eleve_id']) ? [$f['eleve_id']] : array_column(Students::list(), 'id');
        else throw httpErr('Accès refusé', 'FORBIDDEN');
        if ($user['role'] === 'parent' && !empty($f['eleve_id'])) $ids = array_values(array_filter($ids, fn($i) => $i === $f['eleve_id']));
        $list = self::decorate(array_map('strval', $ids));
        if (!empty($f['groupe_id'])) $list = array_values(array_filter($list, fn($d) => $d['groupe_id'] === $f['groupe_id']));
        if (($f['statut'] ?? '') === 'impayes') $list = array_values(array_filter($list, fn($d) => $d['reste'] > 0 && $d['statut'] !== 'a_venir'));
        elseif (!empty($f['statut'])) $list = array_values(array_filter($list, fn($d) => $d['statut'] === $f['statut']));
        if (!empty($f['mois'])) $list = array_values(array_filter($list, fn($d) => substr($d['debut'], 0, 7) === $f['mois']));
        usort($list, fn($a, $b) => strcmp($a['debut'], $b['debut']) ?: Format::cmp($a['eleve'], $b['eleve']));
        if (!Users::has($user, 'paiements')) foreach ($list as $k => $d) unset($list[$k]['parent_id']);
        return $list;
    }
    public static function payments(array $user, ?array $f): array {
        $f = $f ?? []; $eleves = []; foreach (Students::list() as $e) $eleves[$e['id']] = $e; $rows = Store::readTable('Paiements');
        if ($user['role'] === 'parent') { $ids = array_column(Students::visible($user), 'id'); $rows = array_filter($rows, fn($p) => in_array($p['eleve_id'], $ids, true) && $p['annule'] !== '1'); }
        elseif (!self::mayView($user)) throw httpErr('Accès refusé', 'FORBIDDEN');
        if (!empty($f['eleve_id'])) $rows = array_filter($rows, fn($p) => $p['eleve_id'] === $f['eleve_id']);
        if (!empty($f['mois'])) $rows = array_filter($rows, fn($p) => substr($p['date'], 0, 7) === $f['mois']);
        $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u['nom'];
        $out = array_values(array_map(fn($p) => array_merge($p, ['montant' => Format::n($p['montant']), 'eleve' => isset($eleves[$p['eleve_id']]) ? Students::full($eleves[$p['eleve_id']]) : '?', 'par_nom' => $users[$p['par']] ?? '']), $rows));
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date']) ?: strcmp($b['recu'], $a['recu']));
        return $out;
    }
    public static function pay(array $actor, ?array $o): array {
        Users::require_($actor, 'paiements'); $o = $o ?? [];
        $e = Students::get($o['eleve_id'] ?? null); if (!$e) throw httpErr('Élève introuvable');
        $raw = trim((string)($o['montant'] ?? '')); $m = Format::num($raw, NAN); $libre = ($o['libre'] ?? null) === true;
        if (!is_finite($m) || $m < 0 || ($m == 0 && !$libre)) throw httpErr('Montant invalide');
        if ($m > 10000000) throw httpErr('Montant trop élevé');
        $mode = $libre && $m == 0 ? 'aucun' : (in_array($o['mode'] ?? '', CFG()['MODES_PAIEMENT'], true) ? $o['mode'] : 'especes');
        if (!empty($o['echeance_id'])) { $ok = false; foreach (Store::readTable('Echeances') as $r) if ($r['id'] === $o['echeance_id'] && $r['eleve_id'] === $e['id']) $ok = true; if (!$ok) throw httpErr('Échéance introuvable'); }
        $date = Dates::isDate($o['date'] ?? null) ? $o['date'] : Dates::today(); if ($date > Dates::addDays(Dates::today(), 1)) throw httpErr('Date dans le futur');
        $rows = Store::readTable('Paiements');
        $p = ['id' => newId('Y'), 'eleve_id' => $e['id'], 'echeance_id' => $o['echeance_id'] ?? '', 'montant' => Format::s($m), 'mode' => $mode, 'date' => $date, 'recu' => Params::nextReceipt(), 'par' => $actor['id'], 'note' => Format::clip($o['note'] ?? '', 160), 'annule' => '0'];
        $rows[] = $p; Store::writeTable('Paiements', $rows);
        if ($e['parent_id'] !== '' && $m > 0) Notify::toUsers([$e['parent_id']], 'paiement_recu', ['e' => $e['prenom'] ?: $e['nom'], 'm' => Format::n($m), 'r' => $p['recu']], ['cle' => 'pay_' . $p['id']]);
        return $p;
    }
    public static function cancelPayment(array $actor, $id, $raison): array {
        Users::require_($actor, 'paiements');
        if ($actor['role'] !== 'admin') throw httpErr("Dérogation de la direction requise : envoyez une demande d'annulation", 'FORBIDDEN');
        $rows = Store::readTable('Paiements'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Paiement introuvable');
        $rows[$i]['annule'] = '1'; $rows[$i]['note'] = ($rows[$i]['note'] !== '' ? $rows[$i]['note'] . ' · ' : '') . 'Annulé par ' . $actor['nom'] . ' le ' . Dates::today() . ' : ' . Format::clip($raison, 100);
        Store::writeTable('Paiements', $rows); return $rows[$i];
    }
    public static function setEcheance(array $actor, $id, ?array $patch): array {
        Users::require_($actor, 'paiements'); $patch = $patch ?? []; $rows = Store::readTable('Echeances'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Échéance introuvable');
        if (array_key_exists('du', $patch)) { $du = Format::num($patch['du'], NAN); if (!is_finite($du) || $du < 0) throw httpErr('Montant invalide'); $rows[$i]['du'] = (string)Format::rnd($du); $rows[$i]['fige'] = '1'; }
        if (array_key_exists('fige', $patch) && $patch['fige'] === false) $rows[$i]['fige'] = '0';
        if (array_key_exists('note', $patch)) $rows[$i]['note'] = Format::clip($patch['note'], 160);
        Store::writeTable('Echeances', $rows); if ($rows[$i]['fige'] === '0') self::sync(['eleve_id' => $rows[$i]['eleve_id']]);
        return $rows[$i];
    }
    public static function receipt(array $user, $id): array {
        $p = null; foreach (Store::readTable('Paiements') as $x) if ($x['id'] === $id) $p = $x; if (!$p) throw httpErr('Paiement introuvable');
        $e = Students::get($p['eleve_id']);
        if ($user['role'] === 'parent') { if (!$e || $e['parent_id'] !== $user['id']) throw httpErr('Accès refusé', 'FORBIDDEN'); } elseif (!self::mayView($user)) throw httpErr('Accès refusé', 'FORBIDDEN');
        $par = $e && $e['parent_id'] !== '' ? Users::get($e['parent_id']) : null; $prm = Params::get(); $lignes = [];
        if ($p['echeance_id'] !== '') foreach (self::decorate([$p['eleve_id']]) as $d) if ($d['id'] === $p['echeance_id']) { $lignes[] = ['libelle' => $d['groupe'] . ' — ' . $d['nb'] . '/' . $d['nb_total'] . ' séances', 'du' => $d['du']]; break; }
        $solde = self::soldes()[$p['eleve_id']]['reste'] ?? 0;
        return ['numero' => $p['recu'], 'date' => $p['date'], 'montant' => Format::n($p['montant']), 'mode' => $p['mode'], 'annule' => $p['annule'] === '1', 'eleve' => $e ? Students::full($e) : '?', 'parent' => $par ? $par['nom'] : '', 'ecole' => ['nom' => $prm['nom'], 'adresse' => $prm['adresse'], 'tel' => $prm['tel'], 'ville' => $prm['ville'], 'logo' => $prm['logo']], 'lignes' => $lignes, 'reste' => $solde, 'note' => $p['note']];
    }
    public static function studentSessions(array $user, $eleveId): array {
        Students::must($user, $eleveId); $today = Dates::today(); $d = self::decorate([$eleveId]); $p = Params::get();
        $pres = array_filter(Store::readTable('Presences'), fn($x) => $x['eleve_id'] === $eleveId); $seances = []; foreach (Seances::list() as $s) $seances[$s['id']] = $s; $credits = [];
        foreach ($pres as $x) {
            if (!isset($seances[$x['seance_id']])) continue;
            $c = $p['absence_regle'] === 'jamais' ? in_array($x['statut'], ['absent', 'justifie'], true) : ($p['absence_regle'] === 'justifiee_credit' ? $x['statut'] === 'justifie' : false);
            if ($c) { $g = $seances[$x['seance_id']]['groupe_id']; $credits[$g] = ($credits[$g] ?? 0) + 1; }
        }
        $parGroupe = []; foreach ($d as $x) if ($x['debut'] <= $today && $x['fin'] >= $today) $parGroupe[$x['groupe_id']] = $x;
        return ['echeances' => $d, 'courantes' => array_values($parGroupe), 'credits' => (object)$credits];
    }
    /** Relances automatiques : pour chaque échéance non payée, un message aux jours réglés (avant / après le début de la session). */
    public static function relances(): int {
        $today = Dates::today(); $offs = Params::relanceJours(); if (!$offs) return 0;
        $rows = Store::readTable('Echeances'); $sent = 0; $changed = false; $ids = []; foreach ($rows as $r) $ids[$r['eleve_id']] = 1;
        $dec = []; foreach (self::decorate(array_map('strval', array_keys($ids))) as $d) $dec[$d['id']] = $d;
        foreach ($rows as $k => $r) {
            $d = $dec[$r['id']] ?? null; if (!$d || $d['reste'] <= 0) continue;
            $e = Students::get($r['eleve_id']); if (!$e || $e['parent_id'] === '') continue;
            $delta = Dates::diffDays($r['debut'], $today);
            if (!in_array($delta, $offs, true) || $r['rappel'] === $today) continue;
            $type = $delta < 0 ? 'avant' : ($delta === 0 ? 'jour' : 'retard');
            Notify::toUsers([$e['parent_id']], 'paiement_du', ['e' => $e['prenom'] ?: $e['nom'], 'm' => $d['reste'], 'd' => $r['debut'], 'j' => abs($delta), 'q' => $type], ['cle' => 'due_' . $r['id'] . '_' . $delta]);
            $rows[$k]['rappel'] = $today; $sent++; $changed = true;
        }
        if ($changed) Store::writeTable('Echeances', $rows);
        return $sent;
    }
}
