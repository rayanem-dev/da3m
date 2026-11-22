<?php
/** Annonces (cible : tous, rôles, niveaux, groupes, personnes) ; une annonce datée devient un événement du calendrier. Miroir de Annonces.gs. */
final class Annonces {
    private static function parse($c): array { $o = json_decode((string)($c ?: '{}'), true); return is_array($o) ? $o : []; }
    private static function matches(array $user, array $cible, array $ctx): bool {
        if (Users::isStaff($user)) return true; if (!empty($cible['tous'])) return true;
        if (in_array($user['id'], $cible['users'] ?? [], true)) return true; if (in_array($user['role'], $cible['roles'] ?? [], true)) return true;
        if (!empty($cible['niveaux']) || !empty($cible['groupes'])) {
            foreach (($cible['groupes'] ?? []) as $g) if (isset($ctx['groupes'][$g])) return true;
            foreach (($cible['niveaux'] ?? []) as $n) if (isset($ctx['niveaux'][$n])) return true;
        }
        return false;
    }
    private static function context(array $user): array {
        $gs = []; $ns = []; foreach (Groups::visible($user) as $g) { $gs[$g['id']] = 1; if ($g['niveau_id'] !== '') $ns[$g['niveau_id']] = 1; }
        if ($user['role'] === 'parent') foreach (Students::visible($user) as $e) if ($e['niveau_id'] !== '') $ns[$e['niveau_id']] = 1;
        return ['groupes' => $gs, 'niveaux' => $ns];
    }
    private static function cleanCible(array $actor, ?array $c): array {
        $c = $c ?? []; $out = ['tous' => !empty($c['tous']), 'roles' => array_values(array_filter($c['roles'] ?? [], fn($r) => in_array($r, ['parent', 'prof', 'secretaire', 'admin'], true))), 'niveaux' => array_values($c['niveaux'] ?? []), 'groupes' => array_values($c['groupes'] ?? []), 'users' => array_values($c['users'] ?? [])];
        if ($actor['role'] === 'prof') {
            $mine = array_column(Groups::mine($actor), 'id'); $out = ['tous' => false, 'roles' => [], 'niveaux' => [], 'groupes' => array_values(array_filter($out['groupes'], fn($g) => in_array($g, $mine, true))), 'users' => []];
            if (!$out['groupes']) throw httpErr('Choisissez au moins un de vos groupes');
        } elseif (!$out['tous'] && !$out['roles'] && !$out['niveaux'] && !$out['groupes'] && !$out['users']) throw httpErr('Choisissez à qui adresser cette annonce');
        return $out;
    }
    public static function create(array $actor, ?array $o): array {
        if ($actor['role'] !== 'prof') Users::require_($actor, 'annonces');
        $o = $o ?? []; $titre = Format::clip($o['titre'] ?? '', 120); $texte = Format::clip($o['texte'] ?? '', 3000); if ($titre === '') throw httpErr('Titre obligatoire');
        $cible = self::cleanCible($actor, $o['cible'] ?? null); $evt = Dates::isDate($o['date_evt'] ?? null) ? $o['date_evt'] : '';
        if (!empty($o['date_evt']) && $evt === '') throw httpErr("Date de l'événement invalide");
        $debut = Dates::isTime($o['debut'] ?? null) ? Dates::normTime($o['debut']) : ''; $fin = Dates::isTime($o['fin'] ?? null) ? Dates::normTime($o['fin']) : '';
        $a = ['id' => newId('A'), 'titre' => $titre, 'texte' => $texte, 'cible' => json_encode($cible), 'auteur_id' => $actor['id'], 'date' => Dates::now(), 'epingle' => !empty($o['epingle']) ? '1' : '0', 'date_evt' => $evt, 'debut' => $debut, 'fin' => $fin];
        $rows = Store::readTable('Annonces'); $rows[] = $a; Store::writeTable('Annonces', $rows);
        $ids = array_values(array_filter(Notify::audience($cible), fn($id) => $id !== $actor['id']));
        $n = Notify::toUsers($ids, 'annonce', ['t' => $titre], ['cle' => 'ann_' . $a['id']]);
        return ['annonce' => $a, 'destinataires' => count($ids), 'notifies' => $n];
    }
    public static function list(array $user): array {
        $rows = Store::readTable('Annonces'); usort($rows, fn($a, $b) => (((int)($b['epingle'] === '1')) <=> ((int)($a['epingle'] === '1'))) ?: strcmp($b['date'], $a['date'])); $rows = array_slice($rows, 0, 150);
        $ctx = self::context($user); $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u['nom']; $groups = []; foreach (Groups::list() as $g) $groups[$g['id']] = $g['nom']; $niv = []; foreach (Store::readTable('Niveaux') as $g) $niv[$g['id']] = $g['nom']; $out = [];
        foreach ($rows as $a) {
            $c = self::parse($a['cible']); if (!($a['auteur_id'] === $user['id'] || self::matches($user, $c, $ctx))) continue;
            $o = ['id' => $a['id'], 'titre' => $a['titre'], 'texte' => $a['texte'], 'date' => $a['date'], 'epingle' => $a['epingle'] === '1', 'date_evt' => $a['date_evt'], 'debut' => $a['debut'], 'fin' => $a['fin'], 'auteur' => $users[$a['auteur_id']] ?? '', 'auteur_id' => $a['auteur_id']];
            if (Users::isStaff($user) || $a['auteur_id'] === $user['id']) $o['cible'] = ['tous' => !empty($c['tous']), 'roles' => $c['roles'] ?? [], 'groupes' => array_map(fn($g) => $groups[$g] ?? '?', $c['groupes'] ?? []), 'niveaux' => array_map(fn($n) => $niv[$n] ?? '?', $c['niveaux'] ?? []), 'nb_users' => count($c['users'] ?? [])];
            $out[] = $o;
        }
        return $out;
    }
    public static function events(array $user, string $from, string $to): array {
        $ctx = self::context($user);
        return array_values(array_map(fn($a) => ['id' => $a['id'], 'titre' => $a['titre'], 'texte' => $a['texte'], 'date' => $a['date_evt'], 'debut' => $a['debut'], 'fin' => $a['fin']],
            array_filter(Store::readTable('Annonces'), fn($a) => $a['date_evt'] !== '' && $a['date_evt'] >= $from && $a['date_evt'] <= $to && ($a['auteur_id'] === $user['id'] || self::matches($user, self::parse($a['cible']), $ctx)))));
    }
    public static function remove(array $actor, $id): bool {
        $rows = Store::readTable('Annonces'); $a = null; foreach ($rows as $x) if ($x['id'] === $id) $a = $x; if (!$a) throw httpErr('Annonce introuvable');
        if ($a['auteur_id'] !== $actor['id'] && !Users::has($actor, 'annonces')) throw httpErr('Accès refusé', 'FORBIDDEN');
        Store::writeTable('Annonces', array_values(array_filter($rows, fn($x) => $x['id'] !== $id))); return true;
    }
}
