<?php
/** Caisse et contrôle de l'argent : caisse du jour, clôture avec écart signalé, dérogations d'annulation. Miroir de Caisse.gs. */
final class Caisse {
    private static function nm(): array { $m = []; foreach (Users::list() as $u) $m[$u['id']] = $u['nom']; return $m; }
    private static function admins(): array { return array_values(array_map(fn($u) => $u['id'], array_filter(Users::list(), fn($u) => $u['role'] === 'admin' && $u['actif'] === '1'))); }
    private static function cloture($userId, $date): ?array { foreach (Store::readTable('Clotures') as $c) if ($c['user_id'] === $userId && $c['date'] === $date) return $c; return null; }
    /** Caisse du jour de l'utilisateur : uniquement ce qu'il a lui-même encaissé. */
    public static function mine(array $user, $date = null): array {
        Users::require_($user, 'paiements'); $date = Dates::isDate($date) ? $date : Dates::today(); $el = []; foreach (Students::list() as $e) $el[$e['id']] = Students::full($e);
        $rows = array_values(array_filter(Store::readTable('Paiements'), fn($p) => $p['par'] === $user['id'] && $p['date'] === $date));
        $ok = array_values(array_filter($rows, fn($p) => $p['annule'] !== '1')); $parMode = []; foreach ($ok as $p) $parMode[$p['mode']] = ($parMode[$p['mode']] ?? 0) + (float)$p['montant'];
        $c = self::cloture($user['id'], $date);
        return ['date' => $date, 'operations' => array_map(fn($p) => ['id' => $p['id'], 'recu' => $p['recu'], 'eleve' => $el[$p['eleve_id']] ?? '?', 'montant' => Format::n($p['montant']), 'mode' => $p['mode'], 'annule' => $p['annule'] === '1'], $rows),
            'encaisse' => Format::n(array_sum(array_map(fn($p) => (float)$p['montant'], $ok))), 'nb' => count($ok), 'annules' => count($rows) - count($ok), 'par_mode' => (object)array_map([Format::class, 'n'], $parMode), 'especes' => Format::n($parMode['especes'] ?? 0),
            'cloture' => $c ? ['compte' => Format::n($c['compte']), 'attendu' => Format::n($c['attendu']), 'ecart' => Format::n($c['ecart']), 'note' => $c['note']] : null];
    }
    public static function cloturer(array $user, ?array $o): array {
        $o = $o ?? []; $date = Dates::today(); $m = self::mine($user, $date); if ($m['cloture']) throw httpErr("Caisse déjà clôturée pour aujourd'hui");
        $compte = Format::num($o['compte'] ?? '', NAN); if (!is_finite($compte) || $compte < 0) throw httpErr('Montant invalide');
        $ecart = Format::rnd($compte) - $m['especes']; $rows = Store::readTable('Clotures');
        $rows[] = ['id' => newId('K'), 'date' => $date, 'user_id' => $user['id'], 'attendu' => Format::s($m['especes']), 'compte' => (string)Format::rnd($compte), 'ecart' => Format::s($ecart), 'note' => Format::clip($o['note'] ?? '', 160), 'cree_le' => Dates::now()]; Store::writeTable('Clotures', $rows);
        if ($ecart != 0) Notify::toUsers(self::admins(), 'cloture_ecart', ['p' => $user['nom'], 'a' => $m['especes'], 'c' => Format::rnd($compte), 'e' => $ecart, 'd' => $date]);
        return ['attendu' => $m['especes'], 'compte' => Format::rnd($compte), 'ecart' => Format::n($ecart)];
    }
    public static function clotures(array $user, $date = null): array {
        Users::require_($user, 'compta'); $date = Dates::isDate($date) ? $date : Dates::today(); $n = self::nm();
        return array_values(array_map(fn($c) => ['id' => $c['id'], 'user_id' => $c['user_id'], 'nom' => $n[$c['user_id']] ?? '—', 'attendu' => Format::n($c['attendu']), 'compte' => Format::n($c['compte']), 'ecart' => Format::n($c['ecart']), 'note' => $c['note']], array_filter(Store::readTable('Clotures'), fn($c) => $c['date'] === $date)));
    }
    public static function demandeAnnulation(array $user, ?array $o): array {
        $o = $o ?? []; Users::require_($user, 'paiements'); $p = null; foreach (Store::readTable('Paiements') as $x) if ($x['id'] === ($o['paiement_id'] ?? null)) $p = $x;
        if (!$p) throw httpErr('Paiement introuvable'); if ($p['annule'] === '1') throw httpErr('Paiement déjà annulé');
        $motif = Format::clip($o['motif'] ?? '', 160); if (mb_strlen($motif) < 5) throw httpErr('Expliquez la raison (5 caractères minimum)');
        $rows = Store::readTable('Derogations'); foreach ($rows as $d) if ($d['cible_id'] === $p['id'] && $d['statut'] === 'attente') throw httpErr('Une demande est déjà en attente pour ce paiement');
        $r = ['id' => newId('D'), 'type' => 'annulation_paiement', 'cible_id' => $p['id'], 'demandeur_id' => $user['id'], 'motif' => $motif, 'statut' => 'attente', 'cree_le' => Dates::now(), 'decideur_id' => '', 'reponse' => '', 'date_decision' => ''];
        $rows[] = $r; Store::writeTable('Derogations', $rows);
        Notify::toUsers(self::admins(), 'derogation_demande', ['p' => $user['nom'], 'r' => $p['recu'], 'm' => Format::n($p['montant']), 'mo' => $motif]); return $r;
    }
    public static function list(array $user): array {
        if (!Users::isStaff($user)) throw httpErr('Accès refusé', 'FORBIDDEN'); $n = self::nm(); $pay = []; foreach (Store::readTable('Paiements') as $p) $pay[$p['id']] = $p; $el = []; foreach (Students::list() as $e) $el[$e['id']] = Students::full($e);
        $l = array_values(array_filter(Store::readTable('Derogations'), fn($d) => $user['role'] === 'admin' || $d['demandeur_id'] === $user['id'])); usort($l, fn($a, $b) => strcmp($b['cree_le'], $a['cree_le']));
        return array_map(function ($d) use ($n, $pay, $el) { $p = $pay[$d['cible_id']] ?? []; return ['id' => $d['id'], 'statut' => $d['statut'], 'motif' => $d['motif'], 'reponse' => $d['reponse'], 'cree_le' => $d['cree_le'], 'demandeur' => $n[$d['demandeur_id']] ?? '—', 'decideur' => $n[$d['decideur_id']] ?? '', 'recu' => $p['recu'] ?? '', 'montant' => Format::n($p['montant'] ?? 0), 'date_paiement' => $p['date'] ?? '', 'eleve' => $el[$p['eleve_id'] ?? ''] ?? '']; }, array_slice($l, 0, 60));
    }
    public static function pending(array $user): int { return $user['role'] === 'admin' ? count(array_filter(Store::readTable('Derogations'), fn($d) => $d['statut'] === 'attente')) : 0; }
    public static function repondre(array $actor, $id, $accepter, $reponse): array {
        if ($actor['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        $rows = Store::readTable('Derogations'); $i = null; foreach ($rows as $k => $x) if ($x['id'] === $id) $i = $k; if ($i === null || $rows[$i]['statut'] !== 'attente') throw httpErr('Demande introuvable ou déjà traitée');
        $d = $rows[$i]; $reponse = Format::clip($reponse, 160); $p = null; foreach (Store::readTable('Paiements') as $x) if ($x['id'] === $d['cible_id']) $p = $x;
        if ($accepter) Billing::cancelPayment($actor, $d['cible_id'], $d['motif'] . ' (dérogation accordée)');
        $rows[$i]['statut'] = $accepter ? 'accordee' : 'refusee'; $rows[$i]['decideur_id'] = $actor['id']; $rows[$i]['reponse'] = $reponse; $rows[$i]['date_decision'] = Dates::now(); Store::writeTable('Derogations', $rows);
        Notify::toUsers([$d['demandeur_id']], 'derogation_reponse', ['ok' => $accepter ? 1 : 0, 'r' => $p ? $p['recu'] : '', 'rep' => $reponse]); return $rows[$i];
    }
}
