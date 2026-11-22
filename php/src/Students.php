<?php
/** Élèves (fiche), liaison parent, inscriptions aux groupes. Miroir de Students.gs. */
final class Students {
    public static function list(): array { return Store::readTable('Eleves'); }
    public static function get($id): ?array { foreach (self::list() as $e) if ($e['id'] === $id) return $e; return null; }
    public static function full(array $e): string { return trim($e['prenom'] . ' ' . $e['nom']); }
    /** Élèves visibles : personnel → tous ; parent → ses enfants ; prof → élèves de ses groupes. */
    public static function visible(array $user): array {
        $all = self::list();
        if (Users::isStaff($user)) return $all;
        if ($user['role'] === 'parent') return array_values(array_filter($all, fn($e) => $e['parent_id'] === $user['id']));
        if ($user['role'] === 'prof') {
            $mine = array_column(Groups::mine($user), 'id'); $ids = [];
            foreach (Store::readTable('Inscriptions') as $i) if ($i['statut'] === 'active' && in_array($i['groupe_id'], $mine, true)) $ids[$i['eleve_id']] = 1;
            return array_values(array_filter($all, fn($e) => isset($ids[$e['id']])));
        }
        return [];
    }
    public static function canSee(array $user, $eleveId): bool { foreach (self::visible($user) as $e) if ($e['id'] === $eleveId) return true; return false; }
    public static function must(array $user, $id): array { $e = self::get($id); if (!$e || !self::canSee($user, $id)) throw httpErr('Élève introuvable', 'FORBIDDEN'); return $e; }
    public static function save(array $actor, ?array $o): array {
        Users::require_($actor, 'eleves'); $o = $o ?? [];
        $nom = Format::clip($o['nom'] ?? '', 60); $prenom = Format::clip($o['prenom'] ?? '', 60); if ($nom === '') throw httpErr('Nom obligatoire');
        $rows = self::list(); $i = null;
        if (!empty($o['id'])) { foreach ($rows as $k => $x) if ($x['id'] === $o['id']) $i = $k; if ($i === null) throw httpErr('Élève introuvable'); }
        if ($i === null) { $rows[] = ['id' => newId('E'), 'actif' => '1', 'cree_le' => Dates::today(), 'parent_id' => '', 'consentement' => '']; $i = count($rows) - 1; }
        $e = $rows[$i]; $e['nom'] = $nom; $e['prenom'] = $prenom;
        $nai = $o['naissance'] ?? ''; if (Dates::isDate($nai)) $e['naissance'] = $nai; elseif ($nai) throw httpErr('Date de naissance : AAAA-MM-JJ'); else $e['naissance'] = '';
        $e['niveau_id'] = $o['niveau_id'] ?? ''; $e['etablissement'] = Format::clip($o['etablissement'] ?? '', 80); $e['tel'] = Format::phone($o['tel'] ?? ''); $e['adresse'] = Format::clip($o['adresse'] ?? '', 160); $e['notes'] = Format::clip($o['notes'] ?? '', 400);
        $e['remise'] = Format::s(min(100, max(0, Format::num($o['remise'] ?? '', 0))));
        if (array_key_exists('consentement', $o)) { if (!empty($o['consentement']) && !Dates::isDate($o['consentement'])) throw httpErr('Date du consentement : AAAA-MM-JJ'); $e['consentement'] = $o['consentement'] ?: ''; }
        if (array_key_exists('parent_id', $o)) { if (!empty($o['parent_id']) && !Users::get($o['parent_id'])) throw httpErr('Parent introuvable'); $e['parent_id'] = $o['parent_id'] ?: ''; }
        if (array_key_exists('actif', $o)) $e['actif'] = ($o['actif'] === true || $o['actif'] === '1' || $o['actif'] === 1) ? '1' : '0';
        $e['parent_id'] = $e['parent_id'] ?: ''; $e['actif'] = $e['actif'] ?: '1';
        $rows[$i] = $e; Store::writeTable('Eleves', $rows); return $e;
    }
    /** Création d'un élève et (si besoin) de son compte parent en une opération. */
    public static function createWithParent(array $actor, ?array $o): array {
        Users::require_($actor, 'eleves'); $o = $o ?? []; $cred = null;
        if (empty($o['parent_id']) && (!empty($o['parent_nom']) || !empty($o['parent_email']) || !empty($o['parent_tel']))) {
            $existing = !empty($o['parent_email']) || !empty($o['parent_tel']) ? Users::find($o['parent_email'] ?? '' ?: ($o['parent_tel'] ?? '')) : null;
            if ($existing && $existing['role'] === 'parent') $parent = $existing;
            else { $r = Users::create($actor, ['role' => 'parent', 'nom' => ($o['parent_nom'] ?? '') ?: ('Parent ' . ($o['nom'] ?? '')), 'email' => $o['parent_email'] ?? '', 'tel' => $o['parent_tel'] ?? '', 'langue' => $o['parent_langue'] ?? '']); $parent = Users::get($r['user']['id']); $cred = ['password' => $r['password'], 'message' => $r['message'], 'email_envoye' => $r['email_envoye'], 'user' => $r['user']]; }
            $o['parent_id'] = $parent['id'];
        }
        $e = self::save($actor, $o);
        foreach (($o['groupes'] ?? []) as $gid) self::enroll($actor, ['eleve_id' => $e['id'], 'groupe_id' => $gid, 'debut' => $o['debut'] ?? null]);
        return ['eleve' => $e, 'parent' => $cred];
    }
    public static function enrollments($eleveId): array { return array_values(array_filter(Store::readTable('Inscriptions'), fn($i) => $i['eleve_id'] === $eleveId)); }
    public static function enroll(array $actor, ?array $o): array {
        Users::require_($actor, 'eleves'); $o = $o ?? [];
        $e = self::get($o['eleve_id'] ?? null); $g = Groups::get($o['groupe_id'] ?? null); if (!$e || !$g) throw httpErr('Élève ou groupe introuvable');
        $rows = Store::readTable('Inscriptions');
        foreach ($rows as $i) if ($i['eleve_id'] === $e['id'] && $i['groupe_id'] === $g['id'] && $i['statut'] !== 'terminee') throw httpErr('Déjà inscrit à ce groupe');
        $actifs = count(array_filter($rows, fn($i) => $i['groupe_id'] === $g['id'] && $i['statut'] === 'active'));
        $attente = (float)$g['capacite'] > 0 && $actifs >= (float)$g['capacite'];
        if ($attente && empty($o['forcer']) && ($o['liste_attente'] ?? null) !== true) throw httpErr('Groupe complet (' . $actifs . '/' . $g['capacite'] . ')', 'FULL');
        $debut = Dates::isDate($o['debut'] ?? null) ? $o['debut'] : Dates::today();
        $ins = ['id' => newId('I'), 'eleve_id' => $e['id'], 'groupe_id' => $g['id'], 'debut' => $debut, 'fin' => '', 'statut' => $attente && empty($o['forcer']) ? 'attente' : 'active', 'remise' => Format::s(min(100, max(0, Format::num($o['remise'] ?? '', 0)))), 'libre' => !empty($o['libre']) ? '1' : '0'];
        $rows[] = $ins; Store::writeTable('Inscriptions', $rows);
        if ($ins['statut'] === 'active') Billing::sync(['eleve_id' => $e['id']]);
        return $ins;
    }
    public static function unenroll(array $actor, $id, $fin): array {
        Users::require_($actor, 'eleves'); $rows = Store::readTable('Inscriptions'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Inscription introuvable');
        $rows[$i]['statut'] = 'terminee'; $rows[$i]['fin'] = Dates::isDate($fin) ? $fin : Dates::today();
        Store::writeTable('Inscriptions', $rows); Billing::sync(['eleve_id' => $rows[$i]['eleve_id']]); return $rows[$i];
    }
    public static function promoteWaiting($groupeId): void {
        $g = Groups::get($groupeId); if (!$g) return; $rows = Store::readTable('Inscriptions');
        $actifs = count(array_filter($rows, fn($i) => $i['groupe_id'] === $groupeId && $i['statut'] === 'active')); $cap = (float)$g['capacite']; if (!$cap) return;
        foreach ($rows as $k => $i) if ($i['groupe_id'] === $groupeId && $i['statut'] === 'attente' && $actifs < $cap) { $rows[$k]['statut'] = 'active'; $actifs++; }
        Store::writeTable('Inscriptions', $rows);
    }
    public static function inscriptionSet(array $actor, $id, ?array $patch): array {
        Users::require_($actor, 'eleves'); $patch = $patch ?? []; $rows = Store::readTable('Inscriptions'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Inscription introuvable');
        if (array_key_exists('remise', $patch)) $rows[$i]['remise'] = Format::s(min(100, max(0, Format::num($patch['remise'], 0))));
        if (array_key_exists('libre', $patch)) $rows[$i]['libre'] = !empty($patch['libre']) ? '1' : '0';
        if (($patch['statut'] ?? '') === 'active' || ($patch['statut'] ?? '') === 'attente') $rows[$i]['statut'] = $patch['statut'];
        Store::writeTable('Inscriptions', $rows); Billing::sync(['eleve_id' => $rows[$i]['eleve_id']]); return $rows[$i];
    }
    public static function detail(array $user, $id): array {
        $e = self::must($user, $id); $niv = Store::readTable('Niveaux'); $ins = self::enrollments($id); $groupes = []; foreach (Groups::list() as $g) $groupes[$g['id']] = $g;
        $nivNom = ''; foreach ($niv as $n) if ($n['id'] === $e['niveau_id']) $nivNom = $n['nom'];
        $parent = null; if ($e['parent_id'] !== '') { $p = Users::get($e['parent_id']); if ($p) $parent = ['id' => $p['id'], 'nom' => $p['nom'], 'email' => $p['email'], 'tel' => $p['tel'], 'invite' => $p['invite'] === '1']; }
        $lst = array_values(array_map(fn($i) => array_merge($i, ['groupe_nom' => isset($groupes[$i['groupe_id']]) ? $groupes[$i['groupe_id']]['nom'] : '?']),
            array_filter($ins, fn($i) => $user['role'] !== 'prof' || (isset($groupes[$i['groupe_id']]) && $groupes[$i['groupe_id']]['prof_id'] === $user['id']))));
        return ['eleve' => $e, 'nom_complet' => self::full($e), 'niveau' => $nivNom, 'parent' => $parent, 'inscriptions' => $lst];
    }
    public static function summaries(array $user): array {
        $niv = []; foreach (Store::readTable('Niveaux') as $n) $niv[$n['id']] = $n['nom']; $parents = []; foreach (Users::list() as $u) $parents[$u['id']] = $u;
        $ins = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['statut'] === 'active'); $groupes = []; foreach (Groups::list() as $g) $groupes[$g['id']] = $g;
        $solde = Billing::soldes(); $out = [];
        foreach (self::visible($user) as $e) {
            $p = $parents[$e['parent_id']] ?? null; $mine = array_filter($ins, fn($i) => $i['eleve_id'] === $e['id']);
            $row = ['id' => $e['id'], 'nom' => $e['nom'], 'prenom' => $e['prenom'], 'nom_complet' => self::full($e), 'niveau' => $niv[$e['niveau_id']] ?? '', 'niveau_id' => $e['niveau_id'], 'actif' => $e['actif'], 'parent_id' => $e['parent_id'], 'parent_nom' => $p ? $p['nom'] : '', 'parent_tel' => $p ? $p['tel'] : '', 'tel' => $e['tel'],
                'groupes' => array_values(array_map(fn($i) => ['id' => $i['groupe_id'], 'nom' => isset($groupes[$i['groupe_id']]) ? $groupes[$i['groupe_id']]['nom'] : '?'], $mine))];
            if (Users::has($user, 'paiements') || $user['role'] === 'parent') { $s = $solde[$e['id']] ?? ['du' => 0, 'paye' => 0, 'reste' => 0, 'retard' => 0]; $row['reste'] = $s['reste']; $row['retard'] = $s['retard']; }
            $out[] = $row;
        }
        usort($out, fn($a, $b) => Format::cmp($a['nom_complet'], $b['nom_complet']));
        return $out;
    }
}
