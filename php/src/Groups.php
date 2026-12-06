<?php
/** Groupes (classes) : matière, niveau, prof, salle, créneaux hebdomadaires, tarification. Miroir de Groups.gs. */
final class Groups {
    public static function list(): array { return Store::readTable('Groupes'); }
    public static function get($id): ?array { foreach (self::list() as $g) if ($g['id'] === $id) return $g; return null; }
    public static function slots(array $g): array { $a = json_decode($g['creneaux'] ?: '[]', true); return is_array($a) ? array_values($a) : []; }
    public static function mine(array $user): array { return array_values(array_filter(self::list(), fn($g) => $g['prof_id'] === $user['id'] && $g['actif'] === '1')); }
    public static function visible(array $user): array {
        if (Users::isStaff($user)) return self::list();
        if ($user['role'] === 'prof') return array_values(array_filter(self::list(), fn($g) => $g['prof_id'] === $user['id']));
        if ($user['role'] === 'parent') {
            $kids = array_column(Students::visible($user), 'id'); $gids = [];
            foreach (Store::readTable('Inscriptions') as $i) if ($i['statut'] === 'active' && in_array($i['eleve_id'], $kids, true)) $gids[$i['groupe_id']] = 1;
            return array_values(array_filter(self::list(), fn($g) => isset($gids[$g['id']])));
        }
        return [];
    }
    private static function cleanSlots($raw): array {
        $a = is_array($raw) ? $raw : (json_decode((string)($raw ?: '[]'), true) ?: []); $out = [];
        foreach ($a as $s) {
            $j = $s['j'] ?? null; if (!is_numeric($j) || $j < 0 || $j > 6) throw httpErr('Créneau : jour invalide');
            if (!Dates::isTime($s['h'] ?? null) || !Dates::isTime($s['f'] ?? null)) throw httpErr('Créneau : heures invalides (HH:MM)');
            $h = Dates::normTime($s['h']); $f = Dates::normTime($s['f']);
            if (Dates::minutes($f) <= Dates::minutes($h)) throw httpErr('Créneau : la fin doit être après le début');
            $out[] = ['j' => $j + 0, 'h' => $h, 'f' => $f, 'salle_id' => $s['salle_id'] ?? ''];
        }
        return $out;
    }
    public static function save(array $actor, ?array $o): array {
        Users::require_($actor, 'groupes'); $o = $o ?? [];
        $nom = Format::clip($o['nom'] ?? '', 80); if ($nom === '') throw httpErr('Nom du groupe obligatoire');
        $rows = self::list(); $i = null;
        if (!empty($o['id'])) { foreach ($rows as $k => $x) if ($x['id'] === $o['id']) $i = $k; if ($i === null) throw httpErr('Groupe introuvable'); }
        $creating = $i === null; $oldSlots = $creating ? '' : $rows[$i]['creneaux'];
        if ($creating) { $rows[] = ['id' => newId('G'), 'actif' => '1', 'debut' => '', 'couleur' => '', 'creneaux' => '']; $i = count($rows) - 1; }
        $g = $rows[$i];
        $g['nom'] = $nom; $g['matiere_id'] = $o['matiere_id'] ?? ''; $g['niveau_id'] = $o['niveau_id'] ?? '';
        if (!empty($o['prof_id'])) { $p = Users::get($o['prof_id']); if (!$p || $p['role'] !== 'prof') throw httpErr('Prof introuvable'); }
        $g['prof_id'] = $o['prof_id'] ?? ''; $g['salle_id'] = $o['salle_id'] ?? '';
        $g['type'] = in_array($o['type'] ?? '', CFG()['TYPES_GROUPE'], true) ? $o['type'] : 'normal';
        $g['capacite'] = Format::s(Format::borne($o['capacite'] ?? '', 0, 500, 0));
        $g['tarif'] = Format::s(($o['tarif'] ?? '') === '' ? 0 : Format::montant($o['tarif'], true));
        $g['seances_session'] = Format::s(round(Format::borne($o['seances_session'] ?? '', 1, 100, 8)));
        $g['facturation'] = in_array($o['facturation'] ?? '', CFG()['FACTURATIONS'], true) ? $o['facturation'] : 'session';
        if ($g['facturation'] === 'libre' && Params::get()['mode_libre'] !== '1') throw httpErr('Le tarif libre est désactivé dans les réglages');
        $g['creneaux'] = json_encode(self::cleanSlots(array_key_exists('creneaux', $o) ? $o['creneaux'] : $g['creneaux']));
        $g['debut'] = Dates::isDate($o['debut'] ?? null) ? $o['debut'] : ($g['debut'] ?: Dates::today()); $g['fin'] = Dates::isDate($o['fin'] ?? null) ? $o['fin'] : '';
        if (array_key_exists('actif', $o)) $g['actif'] = ($o['actif'] === true || $o['actif'] === '1' || $o['actif'] === 1) ? '1' : '0';
        $g['couleur'] = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($o['couleur'] ?? '')) ? $o['couleur'] : ($g['couleur'] ?? '');
        $rows[$i] = $g; Store::writeTable('Groupes', $rows);
        $gen = Seances::generate($g['id']);
        if (!$creating) Seances::applySlotChange($g['id'], $oldSlots);
        Billing::sync(['groupe_id' => $g['id']]);
        return ['groupe' => $g, 'seances_creees' => $gen];
    }
    public static function detail(array $user, $id): array {
        $g = self::get($id); $vis = false; foreach (self::visible($user) as $x) if ($x['id'] === $id) $vis = true;
        if (!$g || !$vis) throw httpErr('Groupe introuvable', 'FORBIDDEN');
        $ins = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['groupe_id'] === $id && $i['statut'] !== 'terminee');
        $by = []; foreach (Students::list() as $e) $by[$e['id']] = $e; $eleves = [];
        foreach ($ins as $i) { if (!isset($by[$i['eleve_id']])) continue; $e = $by[$i['eleve_id']]; $eleves[] = ['inscription_id' => $i['id'], 'id' => $e['id'], 'nom_complet' => Students::full($e), 'statut' => $i['statut'], 'debut' => $i['debut'], 'libre' => $i['libre'], 'remise' => $i['remise'], 'tel' => $e['tel']]; }
        usort($eleves, fn($a, $b) => Format::cmp($a['nom_complet'], $b['nom_complet']));
        return ['groupe' => $g, 'creneaux' => self::slots($g), 'eleves' => $eleves];
    }
    public static function summaries(array $user): array {
        $ins = Store::readTable('Inscriptions'); $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u; $out = [];
        foreach (self::visible($user) as $g) {
            $n = count(array_filter($ins, fn($i) => $i['groupe_id'] === $g['id'] && $i['statut'] === 'active')); $att = count(array_filter($ins, fn($i) => $i['groupe_id'] === $g['id'] && $i['statut'] === 'attente'));
            $out[] = array_merge($g, ['creneaux' => self::slots($g), 'nb_eleves' => $n, 'nb_attente' => $att, 'prof_nom' => isset($users[$g['prof_id']]) ? $users[$g['prof_id']]['nom'] : '']);
        }
        return $out;
    }
}
