<?php
/** Séances : génération depuis les créneaux hebdomadaires, annulation, déplacement, rattrapage, calendrier, demandes des profs. Miroir de Seances.gs. */
final class Seances {
    public static function list(): array { return Store::readTable('Seances'); }
    public static function get($id): ?array { foreach (self::list() as $s) if ($s['id'] === $id) return $s; return null; }
    public static function vacances(): array { $a = json_decode(Params::get()['vacances'] ?: '[]', true); return is_array($a) ? $a : []; }
    private static function enVacances(string $date, array $vac): bool { foreach ($vac as $v) if ($date >= $v['du'] && $date <= $v['au']) return true; return false; }
    private static function key(array $s): string { return $s['groupe_id'] . '|' . $s['date'] . '|' . $s['debut']; }
    private static function cmp(array $a, array $b): int { return $a['date'] <=> $b['date'] ?: Dates::minutes($a['debut']) <=> Dates::minutes($b['debut']); }

    /** Crée les séances manquantes d'un groupe (jusqu'à l'horizon réglé, ou la fin du groupe). */
    public static function generate($groupeId, ?string $horizonEnd = null): int {
        $g = Groups::get($groupeId); if (!$g || $g['actif'] !== '1') return 0;
        $slots = Groups::slots($g); if (!$slots) return 0;
        $today = Dates::today(); $weeks = max(1, (int)Params::get()['horizon_semaines'] ?: 8);
        $from = $g['debut'] > Dates::addDays($today, -400) ? $g['debut'] : Dates::addDays($today, -400);
        $to = $horizonEnd ?: Dates::addDays($today, $weeks * 7); if ($g['fin'] !== '' && $g['fin'] < $to) $to = $g['fin'];
        if ($from > $to) return 0;
        $rows = self::list(); $have = []; foreach ($rows as $s) if ($s['groupe_id'] === $g['id']) $have[self::key($s)] = 1;
        $vac = self::vacances(); $n = 0;
        for ($d = $from; $d <= $to; $d = Dates::addDays($d, 1)) {
            if (self::enVacances($d, $vac)) continue;
            $dw = Dates::dow($d);
            foreach ($slots as $sl) {
                if ((float)$sl['j'] !== (float)$dw) continue;
                $s = ['id' => newId('S'), 'groupe_id' => $g['id'], 'date' => $d, 'debut' => $sl['h'], 'fin' => $sl['f'], 'salle_id' => ($sl['salle_id'] ?? '') ?: ($g['salle_id'] ?: ''), 'prof_id' => $g['prof_id'], 'statut' => 'prevue', 'motif' => '', 'rattrapage' => '0', 'note' => ''];
                if (isset($have[self::key($s)])) continue;
                $rows[] = $s; $have[self::key($s)] = 1; $n++;
            }
        }
        if ($n) Store::writeTable('Seances', $rows);
        return $n;
    }
    public static function generateAll(): int { $n = 0; foreach (Groups::list() as $g) $n += self::generate($g['id']); return $n; }

    /** Les créneaux du groupe ont changé : les séances futures automatiques sont recalculées et les familles prévenues. */
    public static function applySlotChange($groupeId, $oldSlotsRaw): ?array {
        $g = Groups::get($groupeId); if (!$g) return null;
        $changed = (string)$oldSlotsRaw !== (string)$g['creneaux']; $today = Dates::today(); $pres = [];
        foreach (Store::readTable('Presences') as $p) $pres[$p['seance_id']] = 1;
        $rows = self::list();
        $keep = array_values(array_filter($rows, fn($s) => !($s['groupe_id'] === $groupeId && $s['date'] >= $today && $s['statut'] === 'prevue' && $s['motif'] === '' && $s['rattrapage'] !== '1' && !isset($pres[$s['id']]))));
        $removed = count($rows) - count($keep); if ($removed) Store::writeTable('Seances', $keep);
        $n = self::generate($groupeId);
        if ($changed && ($removed || $n)) Notify::toGroup($groupeId, 'horaire', ['g' => $g['nom']], ['include_prof' => true]);
        return ['retirees' => $removed, 'creees' => $n];
    }
    private static function overlaps(array $a, array $b): bool { return $a['date'] === $b['date'] && Dates::minutes($a['debut']) < Dates::minutes($b['fin']) && Dates::minutes($b['debut']) < Dates::minutes($a['fin']); }
    public static function conflicts(array $cand, $ignoreId = null): array {
        $out = [];
        foreach (self::list() as $s) {
            if ($s['statut'] === 'annulee' || $s['id'] === $ignoreId || $s['date'] !== $cand['date'] || !self::overlaps($s, $cand)) continue;
            if (!empty($cand['prof_id']) && $s['prof_id'] === $cand['prof_id']) $out[] = ['type' => 'prof', 'seance' => $s['id'], 'groupe_id' => $s['groupe_id']];
            if (!empty($cand['salle_id']) && $s['salle_id'] === $cand['salle_id']) $out[] = ['type' => 'salle', 'seance' => $s['id'], 'groupe_id' => $s['groupe_id']];
        }
        return $out;
    }
    public static function conflictsOfGroup($groupeId): array {
        $today = Dates::today(); $rows = array_values(array_filter(self::list(), fn($s) => $s['date'] >= $today && $s['statut'] !== 'annulee')); $out = []; $seen = [];
        foreach ($rows as $s) {
            if ($s['groupe_id'] !== $groupeId) continue;
            foreach ($rows as $o) {
                if ($o['id'] === $s['id'] || $o['groupe_id'] === $groupeId || !self::overlaps($s, $o)) continue;
                $t = ($s['prof_id'] !== '' && $s['prof_id'] === $o['prof_id']) ? 'prof' : (($s['salle_id'] !== '' && $s['salle_id'] === $o['salle_id']) ? 'salle' : '');
                if ($t && !isset($seen[$s['id'] . $o['id']])) { $seen[$s['id'] . $o['id']] = 1; $seen[$o['id'] . $s['id']] = 1; $out[] = ['type' => $t, 'date' => $s['date'], 'debut' => $s['debut'], 'groupe_id' => $s['groupe_id'], 'autre_groupe_id' => $o['groupe_id']]; }
            }
        }
        return $out;
    }
    private static function mayManage(array $actor): bool { return Users::has($actor, 'planning'); }
    private static function validTimes(array $o): void {
        if (!Dates::isDate($o['date'] ?? null)) throw httpErr('Date invalide');
        if (!Dates::isTime($o['debut'] ?? null) || !Dates::isTime($o['fin'] ?? null)) throw httpErr('Heures invalides (HH:MM)');
        if (Dates::minutes($o['fin']) <= Dates::minutes($o['debut'])) throw httpErr('La fin doit être après le début');
    }
    public static function add(array $actor, ?array $o): array {
        if (!self::mayManage($actor)) throw httpErr('Accès refusé', 'FORBIDDEN'); $o = $o ?? [];
        $g = Groups::get($o['groupe_id'] ?? null); if (!$g) throw httpErr('Groupe introuvable'); self::validTimes($o);
        $s = ['id' => newId('S'), 'groupe_id' => $g['id'], 'date' => $o['date'], 'debut' => Dates::normTime($o['debut']), 'fin' => Dates::normTime($o['fin']), 'salle_id' => ($o['salle_id'] ?? '') ?: ($g['salle_id'] ?: ''), 'prof_id' => ($o['prof_id'] ?? '') ?: $g['prof_id'], 'statut' => 'prevue', 'motif' => 'manuel', 'rattrapage' => !empty($o['rattrapage']) ? '1' : '0', 'note' => Format::clip($o['note'] ?? '', 200)];
        $c = self::conflicts($s); if ($c && empty($o['forcer'])) throw httpErr('Conflit de ' . ($c[0]['type'] === 'prof' ? 'prof' : 'salle') . ' à cette heure', 'CONFLICT');
        $rows = self::list(); $rows[] = $s; Store::writeTable('Seances', $rows);
        Billing::sync(['groupe_id' => $g['id']]);
        Notify::toGroup($g['id'], 'horaire', ['g' => $g['nom'], 'd' => $s['date'], 'h' => $s['debut'], 'nouveau' => 1], ['include_prof' => true]);
        return $s;
    }
    public static function cancel(array $actor, $id, $motif, bool $silent = false): array {
        $rows = self::list(); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Séance introuvable');
        if (!self::mayManage($actor)) throw httpErr('Accès refusé', 'FORBIDDEN');
        if ($rows[$i]['statut'] === 'annulee') return $rows[$i];
        $s = &$rows[$i]; $s['statut'] = 'annulee'; $s['motif'] = $s['motif'] === 'manuel' ? 'manuel' : (Format::clip($motif, 120) ?: 'annulée');
        $s['note'] = Format::clip($motif, 200) ?: $s['note']; $res = $s; unset($s);
        Store::writeTable('Seances', $rows); Billing::sync(['groupe_id' => $res['groupe_id']]);
        if (!$silent) Notify::toGroup($res['groupe_id'], 'horaire', ['g' => Groups::get($res['groupe_id'])['nom'] ?? null, 'd' => $res['date'], 'h' => $res['debut'], 'annule' => 1, 'm' => $motif ?: ''], ['include_prof' => true]);
        return $res;
    }
    /** Déplacement = annulation de l'ancienne séance + création de la nouvelle (l'historique reste lisible). */
    public static function move(array $actor, $id, ?array $o): array {
        $o = $o ?? []; $s0 = self::get($id); if (!$s0) throw httpErr('Séance introuvable');
        if (!self::mayManage($actor)) throw httpErr('Accès refusé', 'FORBIDDEN');
        $cand = ['date' => ($o['date'] ?? '') ?: $s0['date'], 'debut' => ($o['debut'] ?? '') ?: $s0['debut'], 'fin' => ($o['fin'] ?? '') ?: $s0['fin']]; self::validTimes($cand);
        $cand['salle_id'] = array_key_exists('salle_id', $o) ? $o['salle_id'] : $s0['salle_id']; $cand['prof_id'] = ($o['prof_id'] ?? '') ?: $s0['prof_id'];
        $c = self::conflicts($cand, $id); if ($c && empty($o['forcer'])) throw httpErr('Conflit de ' . ($c[0]['type'] === 'prof' ? 'prof' : 'salle') . ' à cette heure', 'CONFLICT');
        $rows = self::list(); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        $rows[$i]['statut'] = 'annulee'; $rows[$i]['motif'] = 'manuel'; $rows[$i]['note'] = 'Déplacée vers le ' . Dates::frDate($cand['date']) . ' ' . $cand['debut']; $s = $rows[$i];
        $n = ['id' => newId('S'), 'groupe_id' => $s['groupe_id'], 'date' => $cand['date'], 'debut' => Dates::normTime($cand['debut']), 'fin' => Dates::normTime($cand['fin']), 'salle_id' => $cand['salle_id'], 'prof_id' => $cand['prof_id'], 'statut' => 'prevue', 'motif' => 'manuel', 'rattrapage' => $s['rattrapage'], 'note' => 'Déplacée du ' . Dates::frDate($s['date']) . ' ' . $s['debut']];
        $rows[] = $n; Store::writeTable('Seances', $rows); Billing::sync(['groupe_id' => $s['groupe_id']]);
        Notify::toGroup($s['groupe_id'], 'horaire', ['g' => Groups::get($s['groupe_id'])['nom'] ?? null, 'd' => $n['date'], 'h' => $n['debut'], 'ancien_d' => $s['date'], 'ancien_h' => $s['debut'], 'deplace' => 1], ['include_prof' => true]);
        return $n;
    }
    /** Séances visibles pour l'utilisateur entre deux dates, avec le décor (groupe, matière, couleur, prof, salle). */
    public static function between(array $user, string $from, string $to): array {
        $groups = []; foreach (Groups::visible($user) as $g) $groups[$g['id']] = $g;
        $mat = []; foreach (Store::readTable('Matieres') as $x) $mat[$x['id']] = $x; $salles = []; foreach (Store::readTable('Salles') as $x) $salles[$x['id']] = $x['nom'];
        $users = []; foreach (Users::list() as $x) $users[$x['id']] = $x['nom'];
        $kids = $user['role'] === 'parent' ? Students::visible($user) : []; $kidIds = array_column($kids, 'id'); $kidBy = []; foreach ($kids as $k) $kidBy[$k['id']] = $k;
        $kidIns = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['statut'] === 'active' && in_array($i['eleve_id'], $kidIds, true));
        $pres = $user['role'] === 'parent' ? Store::readTable('Presences') : []; $out = [];
        foreach (self::list() as $s) {
            if (!($s['date'] >= $from && $s['date'] <= $to && isset($groups[$s['groupe_id']]) && ($user['role'] !== 'prof' || $s['prof_id'] === $user['id'] || $groups[$s['groupe_id']]['prof_id'] === $user['id']))) continue;
            $g = $groups[$s['groupe_id']]; $m = $mat[$g['matiere_id']] ?? [];
            $o = ['id' => $s['id'], 'groupe_id' => $s['groupe_id'], 'groupe' => $g['nom'], 'matiere' => $m['nom'] ?? '', 'couleur' => ($g['couleur'] ?: ($m['couleur'] ?? '')) ?: '#2563eb', 'date' => $s['date'], 'debut' => $s['debut'], 'fin' => $s['fin'], 'salle' => $salles[$s['salle_id']] ?? '', 'prof' => $users[$s['prof_id']] ?? '', 'statut' => $s['statut'], 'motif' => $s['motif'] === 'manuel' ? '' : $s['motif'], 'note' => $s['note'], 'rattrapage' => $s['rattrapage'], 'type' => $g['type']];
            if ($user['role'] === 'parent') {
                $o['enfants'] = [];
                foreach ($kidIns as $i) {
                    if ($i['groupe_id'] !== $s['groupe_id']) continue; $k = $kidBy[$i['eleve_id']]; $pp = null;
                    foreach ($pres as $x) if ($x['seance_id'] === $s['id'] && $x['eleve_id'] === $i['eleve_id']) { $pp = $x; break; }
                    $o['enfants'][] = ['id' => $k['id'], 'nom' => $k['prenom'] ?: $k['nom'], 'presence' => $pp ? $pp['statut'] : ''];
                }
            }
            $out[] = $o;
        }
        usort($out, fn($a, $b) => self::cmp($a, $b)); return $out;
    }
    public static function calendar(array $user, $from, $to): array {
        if (!Dates::isDate($from) || !Dates::isDate($to)) throw httpErr('Période invalide');
        if (Dates::diffDays($from, $to) > 120) throw httpErr('Période trop longue');
        return ['seances' => self::between($user, $from, $to), 'evenements' => Annonces::events($user, $from, $to), 'vacances' => array_values(array_filter(self::vacances(), fn($v) => $v['au'] >= $from && $v['du'] <= $to)), 'semaine_debut' => CFG()['WEEK_START']];
    }
    // ----- Demandes des profs (annuler / déplacer) validées par la direction -----
    public static function demandeCreate(array $prof, ?array $o): array {
        $o = $o ?? []; $s = self::get($o['seance_id'] ?? null);
        if (!$s || $s['prof_id'] !== $prof['id']) throw httpErr('Séance introuvable');
        $type = ($o['type'] ?? '') === 'deplacer' ? 'deplacer' : 'annuler';
        if ($type === 'deplacer') self::validTimes(['date' => $o['date'] ?? null, 'debut' => $o['debut'] ?? null, 'fin' => $o['fin'] ?? null]);
        $rows = Store::readTable('Demandes');
        $d = ['id' => newId('D'), 'prof_id' => $prof['id'], 'seance_id' => $s['id'], 'type' => $type, 'date' => $type === 'deplacer' ? $o['date'] : '', 'debut' => $type === 'deplacer' ? Dates::normTime($o['debut']) : '', 'fin' => $type === 'deplacer' ? Dates::normTime($o['fin']) : '', 'motif' => Format::clip($o['motif'] ?? '', 200), 'statut' => 'attente', 'cree_le' => Dates::today(), 'reponse' => ''];
        $rows[] = $d; Store::writeTable('Demandes', $rows);
        Notify::toStaff('planning', 'horaire_demande', ['p' => $prof['nom'], 'g' => Groups::get($s['groupe_id'])['nom'] ?? null, 'd' => $s['date'], 't' => $type]);
        return $d;
    }
    public static function demandes(array $user): array {
        $rows = Store::readTable('Demandes'); $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u['nom'];
        if ($user['role'] === 'prof') $rows = array_values(array_filter($rows, fn($d) => $d['prof_id'] === $user['id'])); elseif (!Users::has($user, 'planning')) throw httpErr('Accès refusé', 'FORBIDDEN');
        $out = array_map(function ($d) use ($users) { $s = self::get($d['seance_id']) ?: []; $g = Groups::get($s['groupe_id'] ?? null) ?: []; return array_merge($d, ['prof_nom' => $users[$d['prof_id']] ?? '', 'groupe' => $g['nom'] ?? '', 'seance_date' => $s['date'] ?? null, 'seance_debut' => $s['debut'] ?? null]); }, $rows);
        usort($out, fn($a, $b) => strcmp($b['cree_le'], $a['cree_le'])); return $out;
    }
    public static function demandeRepondre(array $actor, $id, $accepter, $reponse): array {
        if (!Users::has($actor, 'planning')) throw httpErr('Accès refusé', 'FORBIDDEN');
        $rows = Store::readTable('Demandes'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null || $rows[$i]['statut'] !== 'attente') throw httpErr('Demande introuvable ou déjà traitée');
        $d = $rows[$i];
        if ($accepter) { if ($d['type'] === 'annuler') self::cancel($actor, $d['seance_id'], $d['motif'] ?: 'Demande du prof'); else self::move($actor, $d['seance_id'], ['date' => $d['date'], 'debut' => $d['debut'], 'fin' => $d['fin'], 'forcer' => true]); }
        $rows = Store::readTable('Demandes'); foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        $rows[$i]['statut'] = $accepter ? 'acceptee' : 'refusee'; $rows[$i]['reponse'] = Format::clip($reponse, 200); Store::writeTable('Demandes', $rows);
        Notify::toUsers([$rows[$i]['prof_id']], 'horaire_reponse', ['ok' => $accepter ? 1 : 0, 'r' => $rows[$i]['reponse']]);
        return $rows[$i];
    }
    /** Rang d'une séance parmi les séances non annulées du groupe (sert à la facturation par session). */
    public static function ordered($groupeId): array {
        $l = array_values(array_filter(self::list(), fn($s) => $s['groupe_id'] === $groupeId && $s['statut'] !== 'annulee')); usort($l, fn($a, $b) => self::cmp($a, $b)); return $l;
    }
}
