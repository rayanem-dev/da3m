<?php
/** Paie des profs, dépenses de l'école et vue comptable globale / détaillée. Miroir de Accounting.gs. */
final class Accounting {
    private static function monthOf($m): string { return Dates::isMonthKey($m) ? $m : substr(Dates::today(), 0, 7); }
    private static function dur(array $s): float { return (Dates::minutes($s['fin']) - Dates::minutes($s['debut'])) / 60; }
    private static function sum(array $a, ?string $f = null): float { $t = 0.0; foreach ($a as $x) $t += (float)($f !== null ? $x[$f] : $x); return $t; }
    private static function mapOf(array $rows, callable $key, callable $val): array { $m = []; foreach ($rows as $r) $m[$key($r)] = ($m[$key($r)] ?? 0) + $val($r); return $m; }
    private static function obj(array $m): object { return (object)array_map([Format::class, 'n'], $m); }
    /** Paie d'un prof pour un mois, selon son mode (heure / forfait par élève / fixe / pourcentage des encaissements de ses groupes). */
    public static function computeProf(array $prof, string $mois): array {
        $today = Dates::today(); $from = $mois . '-01'; $to = Dates::monthEnd($mois);
        $gids = array_column(array_filter(Groups::list(), fn($g) => $g['prof_id'] === $prof['id']), 'id');
        $sc = array_values(array_filter(Seances::list(), fn($s) => $s['prof_id'] === $prof['id'] && $s['statut'] !== 'annulee' && $s['date'] >= $from && $s['date'] <= $to && $s['date'] <= $today));
        $heures = round(self::sum(array_map(fn($s) => self::dur($s), $sc)) * 100) / 100; $ids = [];
        foreach (Store::readTable('Inscriptions') as $i) if (in_array($i['groupe_id'], $gids, true) && $i['statut'] !== 'attente' && $i['debut'] <= $to && ($i['fin'] === '' || $i['fin'] >= $from)) $ids[$i['eleve_id']] = 1;
        $eleves = count($ids); $base = 0.0;
        if ($prof['mode_paie'] === 'pourcent') { $e = []; foreach (Store::readTable('Echeances') as $r) $e[$r['eleve_id']] = 1; foreach (Billing::decorate(array_map('strval', array_keys($e))) as $d) if (in_array($d['groupe_id'], $gids, true) && $d['debut'] >= $from && $d['debut'] <= $to) $base += $d['paye']; }
        $taux = (float)$prof['taux']; $montant = 0.0;
        if ($prof['mode_paie'] === 'heure') $montant = $heures * $taux; elseif ($prof['mode_paie'] === 'forfait_eleve') $montant = $eleves * $taux; elseif ($prof['mode_paie'] === 'fixe') $montant = $taux; elseif ($prof['mode_paie'] === 'pourcent') $montant = $base * $taux / 100;
        $montant = Format::rnd($montant);
        $paye = self::sum(array_filter(Store::readTable('PayeProfs'), fn($r) => $r['prof_id'] === $prof['id'] && $r['mois'] === $mois), 'montant');
        return ['prof_id' => $prof['id'], 'nom' => $prof['nom'], 'mode' => $prof['mode_paie'], 'taux' => Format::n($taux), 'seances' => count($sc), 'heures' => Format::n($heures), 'eleves' => $eleves, 'base' => Format::rnd($base), 'montant' => $montant, 'paye' => Format::n($paye), 'reste' => Format::n(max(0, $montant - $paye)), 'mois' => $mois];
    }
    public static function payroll(array $user, $mois): array {
        Users::require_($user, 'compta'); $mois = self::monthOf($mois);
        return array_values(array_map(fn($p) => self::computeProf($p, $mois), array_filter(Users::list(), fn($u) => $u['role'] === 'prof' && $u['actif'] === '1')));
    }
    public static function payProf(array $actor, ?array $o): array {
        Users::require_($actor, 'compta'); $o = $o ?? []; $prof = Users::get($o['prof_id'] ?? null); if (!$prof || $prof['role'] !== 'prof') throw httpErr('Prof introuvable');
        $mois = self::monthOf($o['mois'] ?? null); $c = self::computeProf($prof, $mois); $m = (!array_key_exists('montant', $o) || $o['montant'] === '') ? (float)$c['reste'] : Format::num($o['montant'], NAN);
        if (!is_finite($m) || $m <= 0) throw httpErr('Montant invalide');
        $rows = Store::readTable('PayeProfs'); $r = ['id' => newId('W'), 'prof_id' => $prof['id'], 'mois' => $mois, 'montant' => (string)Format::rnd($m), 'date_paiement' => Dates::isDate($o['date'] ?? null) ? $o['date'] : Dates::today(), 'par' => $actor['id'], 'note' => Format::clip($o['note'] ?? '', 120)];
        $rows[] = $r; Store::writeTable('PayeProfs', $rows); return $r;
    }
    /** Vue du prof : sa propre paie ; si le même prof (même e-mail) est dans d'autres écoles, le cumul de toutes. */
    public static function profView(array $user, $mois): array {
        if ($user['role'] !== 'prof') throw httpErr('Accès refusé', 'FORBIDDEN'); $mois = self::monthOf($mois);
        $ici = self::computeProf($user, $mois); $ici['ecole'] = Params::get()['nom']; $autres = [];
        foreach (Tenants::jumelles($user['email']) as $j) {
            $c = Tenants::inClient($j['c'], function () use ($j, $mois) { $u = Users::get($j['uid']); if (!$u) return null; $c = self::computeProf($u, $mois); $c['ecole'] = Params::get()['nom']; return $c; });
            if ($c) $autres[] = $c;
        }
        $tot = ['seances' => 0, 'heures' => 0, 'eleves' => 0, 'montant' => 0, 'paye' => 0, 'reste' => 0];
        foreach (array_merge([$ici], $autres) as $c) foreach ($tot as $k => $_) $tot[$k] += $c[$k];
        $tot['heures'] = Format::n(round($tot['heures'] * 100) / 100);
        return ['mois' => $mois, 'ici' => $ici, 'autres' => $autres, 'total' => $tot];
    }
    public static function depenses(array $user, $mois): array {
        Users::require_($user, 'compta'); $mois = self::monthOf($mois);
        $l = array_values(array_map(fn($d) => array_merge($d, ['montant' => Format::n($d['montant'])]), array_filter(Store::readTable('Depenses'), fn($d) => substr($d['date'], 0, 7) === $mois)));
        usort($l, fn($a, $b) => strcmp($b['date'], $a['date'])); return $l;
    }
    public static function depenseSave(array $actor, ?array $o): array {
        Users::require_($actor, 'compta'); $o = $o ?? []; $m = Format::num($o['montant'] ?? '', NAN);
        if (!is_finite($m) || $m <= 0) throw httpErr('Montant invalide'); $lib = Format::clip($o['libelle'] ?? '', 120); if ($lib === '') throw httpErr('Libellé obligatoire');
        $rows = Store::readTable('Depenses'); $i = null; if (!empty($o['id'])) foreach ($rows as $k => $x) if ($x['id'] === $o['id']) $i = $k;
        if ($i === null) { $rows[] = ['id' => newId('X')]; $i = count($rows) - 1; }
        $rows[$i]['date'] = Dates::isDate($o['date'] ?? null) ? $o['date'] : Dates::today(); $rows[$i]['categorie'] = Format::clip($o['categorie'] ?? '', 40) ?: 'Divers'; $rows[$i]['libelle'] = $lib; $rows[$i]['montant'] = (string)Format::rnd($m); $rows[$i]['par'] = $actor['id'];
        Store::writeTable('Depenses', $rows); return $rows[$i];
    }
    public static function depenseRemove(array $actor, $id): bool { Users::require_($actor, 'compta'); Store::writeTable('Depenses', array_values(array_filter(Store::readTable('Depenses'), fn($d) => $d['id'] !== $id))); return true; }
    /** Tableau de bord comptable : global (totaux, mois en cours, série sur 6 mois) et détaillé. */
    public static function overview(array $user, $mois): array {
        Users::require_($user, 'compta'); $mois = self::monthOf($mois); $today = Dates::today();
        $pays = array_values(array_filter(Store::readTable('Paiements'), fn($p) => $p['annule'] !== '1')); $inMonth = array_values(array_filter($pays, fn($p) => substr($p['date'], 0, 7) === $mois));
        $parMode = self::mapOf($inMonth, fn($p) => $p['mode'], fn($p) => (float)$p['montant']);
        $ech = Billing::decorate(array_map(fn($e) => $e['id'], Students::list()));
        $parGroupe = []; foreach ($ech as $d) { if (substr($d['debut'], 0, 7) !== $mois) continue; $x = $parGroupe[$d['groupe_id']] ?? ['groupe' => $d['groupe'], 'du' => 0, 'paye' => 0]; $x['du'] += $d['du']; $x['paye'] += $d['paye']; $parGroupe[$d['groupe_id']] = $x; }
        $exigible = array_values(array_filter($ech, fn($d) => $d['debut'] <= Dates::addDays($today, 7))); $retards = array_values(array_filter($exigible, fn($d) => $d['reste'] > 0 && $d['debut'] < $today));
        $deps = array_values(array_filter(Store::readTable('Depenses'), fn($d) => substr($d['date'], 0, 7) === $mois)); $parCat = self::mapOf($deps, fn($d) => $d['categorie'], fn($d) => (float)$d['montant']);
        $paie = self::payroll($user, $mois); $payeProfsMois = array_values(array_filter(Store::readTable('PayeProfs'), fn($r) => substr($r['date_paiement'], 0, 7) === $mois)); $serie = [];
        for ($i = 5; $i >= 0; $i--) {
            $k = Dates::addMonths($mois, -$i);
            $enc = self::sum(array_filter($pays, fn($p) => substr($p['date'], 0, 7) === $k), 'montant');
            $dep = self::sum(array_filter(Store::readTable('Depenses'), fn($d) => substr($d['date'], 0, 7) === $k), 'montant') + self::sum(array_filter(Store::readTable('PayeProfs'), fn($r) => substr($r['date_paiement'], 0, 7) === $k), 'montant');
            $serie[] = ['mois' => $k, 'encaisse' => Format::n($enc), 'sorties' => Format::n($dep)];
        }
        $encM = self::sum($inMonth, 'montant'); $depM = self::sum($deps, 'montant'); $ppM = self::sum($payeProfsMois, 'montant');
        return ['mois' => $mois, 'encaisse' => Format::n($encM), 'nb_paiements' => count($inMonth), 'par_mode' => self::obj($parMode), 'a_encaisser' => Format::n(self::sum($exigible, 'reste')), 'en_retard' => Format::n(self::sum($retards, 'reste')), 'nb_retards' => count($retards),
            'par_groupe' => array_values(array_map(fn($k, $x) => ['groupe_id' => (string)$k, 'groupe' => $x['groupe'], 'du' => Format::n($x['du']), 'paye' => Format::n($x['paye'])], array_keys($parGroupe), $parGroupe)), 'depenses' => Format::n($depM), 'depenses_par_categorie' => self::obj($parCat),
            'paie_profs' => $paie, 'paie_profs_due' => Format::n(self::sum($paie, 'montant')), 'paie_profs_payee' => Format::n($ppM), 'benefice' => Format::n($encM - $depM - $ppM), 'serie' => $serie];
    }
    // ----- Journal de caisse du jour, état d'une période, santé financière -----
    private static function nameMap(): array { $m = []; foreach (Users::list() as $u) $m[$u['id']] = $u['nom']; return $m; }
    private static function personnes(array $rows, array $nm, string $field = 'montant'): array {
        $by = [];
        foreach ($rows as $r) {
            $k = ($r['par'] ?? '') ?: '?'; if (!isset($by[$k])) $by[$k] = ['id' => (string)$k, 'nom' => $nm[$k] ?? '—', 'nb' => 0, 'total' => 0.0, 'par_mode' => []];
            $by[$k]['nb']++; $by[$k]['total'] += (float)($r[$field] ?? 0); if (!empty($r['mode'])) $by[$k]['par_mode'][$r['mode']] = ($by[$k]['par_mode'][$r['mode']] ?? 0) + (float)$r['montant'];
        }
        $l = array_values($by); usort($l, fn($a, $b) => $b['total'] <=> $a['total']);
        return array_map(function ($x) { $x['total'] = Format::n($x['total']); $x['par_mode'] = self::obj($x['par_mode']); return $x; }, $l);
    }
    public static function journal(array $user, $date = null): array {
        Users::require_($user, 'compta'); $date = Dates::isDate($date) ? $date : Dates::today(); $nm = self::nameMap(); $el = []; foreach (Students::list() as $e) $el[$e['id']] = Students::full($e);
        $pays = array_values(array_filter(Store::readTable('Paiements'), fn($p) => $p['date'] === $date));
        $ops = array_map(fn($p) => ['id' => $p['id'], 'recu' => $p['recu'], 'eleve' => $el[$p['eleve_id']] ?? '?', 'montant' => Format::n($p['montant']), 'mode' => $p['mode'], 'par' => $p['par'], 'par_nom' => $nm[$p['par']] ?? '—', 'annule' => $p['annule'] === '1', 'note' => $p['note'] ?: ''], $pays);
        $valides = array_values(array_filter($pays, fn($p) => $p['annule'] !== '1')); $annules = array_values(array_filter($pays, fn($p) => $p['annule'] === '1'));
        $deps = array_values(array_map(fn($d) => ['id' => $d['id'], 'categorie' => $d['categorie'], 'libelle' => $d['libelle'], 'montant' => Format::n($d['montant']), 'par' => $d['par'], 'par_nom' => $nm[$d['par']] ?? '—'], array_filter(Store::readTable('Depenses'), fn($d) => $d['date'] === $date)));
        $paies = array_values(array_map(fn($r) => ['id' => $r['id'], 'prof' => $nm[$r['prof_id']] ?? '?', 'montant' => Format::n($r['montant']), 'par' => $r['par'], 'par_nom' => $nm[$r['par']] ?? '—'], array_filter(Store::readTable('PayeProfs'), fn($r) => $r['date_paiement'] === $date)));
        $parMode = self::mapOf($valides, fn($p) => $p['mode'], fn($p) => (float)$p['montant']); $enc = self::sum($valides, 'montant'); $dep = self::sum($deps, 'montant'); $paie = self::sum($paies, 'montant');
        $sorties = array_merge(array_map(fn($d) => ['par' => $d['par'], 'montant' => $d['montant']], $deps), array_map(fn($d) => ['par' => $d['par'], 'montant' => $d['montant']], $paies));
        return ['date' => $date, 'operations' => $ops, 'depenses' => $deps, 'paies_profs' => $paies, 'par_encaisseur' => self::personnes($valides, $nm), 'par_depenseur' => self::personnes($sorties, $nm), 'par_mode' => self::obj($parMode), 'encaisse' => Format::n($enc), 'nb_encaisse' => count($valides), 'annules' => count($annules), 'montant_annules' => Format::n(self::sum($annules, 'montant')),
            'depenses_total' => Format::n($dep), 'paie_profs_total' => Format::n($paie), 'sorties' => Format::n($dep + $paie), 'solde' => Format::n($enc - $dep - $paie), 'especes' => Format::n($parMode['especes'] ?? 0), 'solde_especes' => Format::n(($parMode['especes'] ?? 0) - $dep - $paie)];
    }
    public static function etat(array $user, $du, $au): array {
        Users::require_($user, 'compta'); $today = Dates::today(); if (!Dates::isDate($au)) $au = $today; if (!Dates::isDate($du)) $du = substr($au, 0, 8) . '01';
        if ($du > $au) { $t = $du; $du = $au; $au = $t; } if (Dates::diffDays($du, $au) > 366) throw httpErr('Période trop longue');
        $nm = self::nameMap(); $inP = fn($d) => $d >= $du && $d <= $au;
        $pays = array_values(array_filter(Store::readTable('Paiements'), fn($p) => $p['annule'] !== '1' && $inP($p['date']))); $deps = array_values(array_filter(Store::readTable('Depenses'), fn($d) => $inP($d['date']))); $paies = array_values(array_filter(Store::readTable('PayeProfs'), fn($r) => $inP($r['date_paiement'])));
        $parMode = self::mapOf($pays, fn($p) => $p['mode'], fn($p) => (float)$p['montant']); $parCat = self::mapOf($deps, fn($d) => $d['categorie'], fn($d) => (float)$d['montant']); $jours = [];
        foreach ($pays as $p) { $x = $jours[$p['date']] ?? ['date' => $p['date'], 'encaisse' => 0.0, 'sorties' => 0.0]; $x['encaisse'] += (float)$p['montant']; $jours[$p['date']] = $x; }
        foreach ($deps as $d) { $x = $jours[$d['date']] ?? ['date' => $d['date'], 'encaisse' => 0.0, 'sorties' => 0.0]; $x['sorties'] += (float)$d['montant']; $jours[$d['date']] = $x; }
        foreach ($paies as $r) { $x = $jours[$r['date_paiement']] ?? ['date' => $r['date_paiement'], 'encaisse' => 0.0, 'sorties' => 0.0]; $x['sorties'] += (float)$r['montant']; $jours[$r['date_paiement']] = $x; }
        $enc = self::sum($pays, 'montant'); $dep = self::sum($deps, 'montant'); $paie = self::sum($paies, 'montant'); ksort($jours);
        $sorties = array_merge(array_map(fn($d) => ['par' => $d['par'], 'montant' => $d['montant']], $deps), array_map(fn($d) => ['par' => $d['par'], 'montant' => $d['montant']], $paies));
        $cats = []; foreach ($parCat as $k => $v) $cats[] = ['categorie' => (string)$k, 'montant' => Format::n($v)]; usort($cats, fn($a, $b) => $b['montant'] <=> $a['montant']);
        return ['du' => $du, 'au' => $au, 'encaisse' => Format::n($enc), 'nb_paiements' => count($pays), 'depenses' => Format::n($dep), 'paie_profs' => Format::n($paie), 'resultat' => Format::n($enc - $dep - $paie), 'par_mode' => self::obj($parMode), 'par_encaisseur' => self::personnes($pays, $nm), 'par_depenseur' => self::personnes($sorties, $nm), 'depenses_par_categorie' => $cats,
            'jours' => array_values(array_map(fn($x) => ['date' => $x['date'], 'encaisse' => Format::n($x['encaisse']), 'sorties' => Format::n($x['sorties'])], $jours))];
    }
    /** Santé financière du mois en cours (aperçu du tableau de bord de la direction). */
    public static function sante(array $user): array {
        Users::require_($user, 'compta'); $today = Dates::today(); $mois = substr($today, 0, 7); $prev = Dates::addMonths($mois, -1);
        $pays = array_values(array_filter(Store::readTable('Paiements'), fn($p) => $p['annule'] !== '1')); $deps = Store::readTable('Depenses'); $paies = Store::readTable('PayeProfs');
        $enc = fn($m) => self::sum(array_filter($pays, fn($p) => substr($p['date'], 0, 7) === $m), 'montant');
        $sor = fn($m) => self::sum(array_filter($deps, fn($d) => substr($d['date'], 0, 7) === $m), 'montant') + self::sum(array_filter($paies, fn($r) => substr($r['date_paiement'], 0, 7) === $m), 'montant');
        $o = self::overview($user, $mois); $du = self::sum($o['par_groupe'], 'du'); $paye = self::sum($o['par_groupe'], 'paye');
        $e = $enc($mois); $s = $sor($mois); $ep = $enc($prev); $jour = self::journal($user, $today);
        $recouvrement = $du > 0 ? Format::rnd($paye / $du * 100) : null; $evolution = $ep > 0 ? Format::rnd(($e - $ep) / $ep * 100) : null; $resultat = $e - $s; $alertes = [];
        if ($resultat < 0) $alertes[] = 'resultat_negatif'; if ($recouvrement !== null && $recouvrement < 70) $alertes[] = 'recouvrement_faible'; if ($o['en_retard'] > 0 && $du > 0 && $o['en_retard'] > $du * 0.3) $alertes[] = 'retards_eleves';
        if ($evolution !== null && $evolution <= -20) $alertes[] = 'baisse'; if ($e > 0 && $s > $e * 0.9 && $resultat >= 0) $alertes[] = 'depenses_elevees'; if ($o['paie_profs_due'] - $o['paie_profs_payee'] > 0 && (int)substr($today, 8) > 25) $alertes[] = 'paie_profs_a_payer';
        $jours = []; foreach ($pays as $p) if (substr($p['date'], 0, 7) === $mois) $jours[$p['date']] = ($jours[$p['date']] ?? 0) + (float)$p['montant'];
        $nbj = (int)substr($today, 8); $parJour = []; for ($dj = 1; $dj <= $nbj; $dj++) { $kj = $mois . '-' . substr('0' . $dj, -2); $parJour[] = ['d' => $kj, 'e' => Format::n($jours[$kj] ?? 0)]; }
        $niveau = $resultat < 0 ? 'critique' : ($alertes ? 'attention' : 'bon');
        return ['mois' => $mois, 'niveau' => $niveau, 'alertes' => $alertes, 'encaisse' => Format::n($e), 'sorties' => Format::n($s), 'resultat' => Format::n($resultat), 'recouvrement' => $recouvrement, 'evolution' => $evolution, 'en_retard' => $o['en_retard'], 'nb_retards' => $o['nb_retards'], 'a_encaisser' => $o['a_encaisser'], 'serie' => $o['serie'], 'par_jour' => $parJour, 'par_mode' => $o['par_mode'], 'par_groupe' => $o['par_groupe'], 'depenses_par_categorie' => $o['depenses_par_categorie'],
            'jour' => ['encaisse' => $jour['encaisse'], 'nb' => $jour['nb_encaisse'], 'depenses' => $jour['sorties'], 'par_encaisseur' => array_slice($jour['par_encaisseur'], 0, 4), 'par_depenseur' => array_slice($jour['par_depenseur'], 0, 4)]];
    }
}
